<?php

declare(strict_types=1);

namespace app\dealer\service\sales;

use app\exception\BusinessException;
use app\merchant\model\DocTemplate;
use app\merchant\service\auth\CurrentUserContext;
use Illuminate\Database\Eloquent\Builder;
use support\Db;

/** 管理商户报价版式及可冻结到报价单的文案。 */
final class DealerQuotationTemplateService
{
    /** 报价邮件可引用的业务字段。 */
    public const array VARIABLES = ['company', 'customer', 'contact', 'quote_no', 'total', 'valid', 'seller'];

    /** 标准模板名称固定，商户可维护抬头、主题及其他内容。 */
    public const string STANDARD_NAME = '标准商务报价';

    /** 标准模板版式存入租户业务配置。 */
    public const string STANDARD_SETTING = 'dealer_quote_standard_format';

    /** 约束当前商户维护或选用的报价模板。 */
    public function templates(): Builder
    {
        return DocTemplate::query()->where('tenant_id', CurrentUserContext::tenantId())
            ->where('template_type', DocTemplate::DEALER_QUOTE)->whereNull('deleted_at');
    }

    /** 商户开通后可直接签发标准报价，企业抬头使用该商户名称。 */
    public function standard(string $company, bool $useTenantFormat = false): array
    {
        $savedFormat = $useTenantFormat ? Db::table('system_settings')->where([
            'tenant_id' => CurrentUserContext::tenantId(), 'setting_key' => self::STANDARD_SETTING,
        ])->value('setting_value') : null;
        return [
            'id' => 0, 'name' => self::STANDARD_NAME,
        ] + ($savedFormat !== null ? json_decode($savedFormat, true, flags: JSON_THROW_ON_ERROR) : [
            'company' => $company, 'title' => '商品报价单',
            'subject' => '【{{company}}】{{customer}} · 报价单 {{quote_no}}',
            'body' => "{{contact}}，您好！\n\n请查收本次商品报价。\n报价编号：{{quote_no}}\n价税合计：{{total}}\n有效期至：{{valid}}\n\n如有疑问，请联系 {{seller}}。\n\n{{company}}",
            'pdf' => true, 'xlsx' => false, 'enabled' => true,
        ]);
    }

    /** 输出模板表单及默认标识。 */
    public function view(DocTemplate $template): array
    {
        return ['id' => $template->id, 'name' => $template->template_name, 'is_default' => (bool)$template->dealer_quote_default]
            + $template->dealer_quote_format;
    }

    /** 保存前核验邮件变量，停用时同时取消默认标识。 */
    public function save(array $form): int
    {
        foreach (['name', 'company', 'title', 'subject', 'body'] as $field) {
            $form[$field] = trim($form[$field]);
            if ($form[$field] === '') {
                throw new BusinessException('请填写完整的报价模板资料', 422);
            }
        }
        preg_match_all('/\{\{\s*(\w+)\s*\}\}/u', $form['subject'] . "\n" . $form['body'], $tokens);
        $unknown = array_diff($tokens[1], self::VARIABLES);
        if ($unknown !== []) {
            throw new BusinessException('未知报价变量：' . reset($unknown), 422);
        }
        if (preg_match('/[\r\n]/', $form['subject']) || (!$form['pdf'] && !$form['xlsx'])) {
            throw new BusinessException('邮件主题须为单行，并选择至少一种报价附件', 422);
        }
        $standard = (bool)($form['standard'] ?? false);
        if ($standard && ((int)$form['id'] !== 0 || $form['name'] !== self::STANDARD_NAME || !$form['enabled'])) {
            throw new BusinessException('标准模板必须保持启用及原名称', 422);
        }
        foreach (['pdf', 'xlsx', 'enabled'] as $field) {
            $form[$field] = (bool)$form[$field];
        }
        $format = array_diff_key($form, ['id' => true, 'name' => true, 'standard' => true]);
        if ($standard) {
            $now = DocTemplate::nowString();
            Db::table('system_settings')->upsert([
                'tenant_id' => CurrentUserContext::tenantId(), 'setting_key' => self::STANDARD_SETTING,
                'setting_value' => json_encode($format, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'setting_group' => 'system', 'created_at' => $now, 'updated_at' => $now,
            ], ['tenant_id', 'setting_key'], ['setting_value', 'updated_at']);
            return 0;
        }
        return Db::transaction(function () use ($form, $format): int {
            $templates = $this->templates();
            $template = (int)$form['id'] > 0 ? (clone $templates)->whereKey((int)$form['id'])->lockForUpdate()->first() : new DocTemplate([
                'tenant_id' => CurrentUserContext::tenantId(), 'template_type' => DocTemplate::DEALER_QUOTE,
                'storage_path' => '', 'uploaded_by' => CurrentUserContext::userId(),
            ]);
            if (!$template) {
                throw new BusinessException('报价模板不存在', 404);
            }
            if ($form['name'] === self::STANDARD_NAME || (clone $templates)->where('id', '<>', (int)$form['id'])
                ->where('template_name', $form['name'])->exists()) {
                throw new BusinessException('模板名称已存在', 409);
            }
            $template->template_name = $form['name'];
            $template->dealer_quote_format = $format;
            if (!$form['enabled']) {
                $template->dealer_quote_default = null;
            }
            $template->save();
            return (int)$template->id;
        });
    }

    /** 默认模板由数据库唯一约束保证，锁定当前默认和目标模板。 */
    public function change(int $id, string $action): void
    {
        Db::transaction(function () use ($id, $action): void {
            $templates = $this->templates();
            if ($action === 'default') {
                (clone $templates)->where('dealer_quote_default', true)->update(['dealer_quote_default' => null]);
                if ($id === 0) {
                    return;
                }
            }
            $template = (clone $templates)->whereKey($id)->lockForUpdate()->first();
            if (!$template) {
                throw new BusinessException('报价模板不存在', 404);
            }
            if ($action === 'delete') {
                $template->deleted_at = DocTemplate::nowString();
                $template->dealer_quote_default = null;
            } else {
                if (!$template->dealer_quote_format['enabled']) {
                    throw new BusinessException('请先启用此模板', 422);
                }
                $template->dealer_quote_default = true;
            }
            $template->save();
        }, 3);
    }

    /** 根据报价录入时的选择冻结版式，重新编辑时可延用已冻结的模板。 */
    public function select(?int $id, string $company, ?array $saved = null): array
    {
        if ($saved !== null && ($id === null || $id === $saved['id'])) {
            return $saved;
        }
        if ($id === 0) {
            return $this->standard($company, true);
        }
        $templates = $this->templates()->where('dealer_quote_format->enabled', true);
        $template = $id === null ? $templates->where('dealer_quote_default', true)->first() : $templates->find($id);
        if ($template === null) {
            if ($id !== null) {
                throw new BusinessException('报价模板不存在或已停用', 422);
            }
            return $this->standard($company, true);
        }
        return array_diff_key($this->view($template), ['is_default' => true]);
    }
}
