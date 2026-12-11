<?php

declare(strict_types=1);

namespace app\merchant\service\product;

use app\database\tables\ProductCatalogTemplatesDataBase;
use app\exception\BusinessException;
use app\merchant\service\auth\CurrentUserContext;
use Illuminate\Database\Query\Builder;
use support\Db;

/** 维护目录模板和可冻结到目录的版式。 */
final class ProductCatalogTemplateService
{
    /** 记录本商户默认目录模板编号。 */
    public const string DEFAULT_SETTING = 'product_catalog_default_template_id';

    /** 读取当前商户可访问的自定义模板。 */
    public function templates(): Builder
    {
        return Db::table(ProductCatalogTemplatesDataBase::TABLE)->where('tenant_id', CurrentUserContext::tenantId());
    }

    /** 内置模板可直接使用，也可复制成自定义模板。 */
    public function builtIns(): array
    {
        $company = (new ProductCatalogService())->companyProfile()['company_name'];
        $standard = [
            'company' => $company, 'show_image' => true, 'enabled' => true, 'version' => 1, 'system' => true,
            'subject' => '{{company}} · {{catalog}}', 'body' => "您好，附件为{{catalog}}，请查收。\n{{company}}",
        ];
        return [
            0 => ['id' => 0, 'name' => '标准采购目录', 'layout' => 'CARD'] + $standard,
            -1 => ['id' => -1, 'name' => '精简价格目录', 'layout' => 'LIST'] + $standard,
            -2 => ['id' => -2, 'name' => '产品图册', 'layout' => 'ALBUM'] + $standard,
        ];
    }

    /** 返回首选模板编号，未配置时使用标准采购目录。 */
    public function defaultId(): int
    {
        return (int)Db::table('system_settings')->where([
            'tenant_id' => CurrentUserContext::tenantId(), 'setting_key' => self::DEFAULT_SETTING,
        ])->value('setting_value');
    }

    /** 按模板名称或抬头查询，返回默认和内置标记。 */
    public function list(string $keyword): array
    {
        $default = $this->defaultId();
        $templates = array_values($this->builtIns());
        foreach ($this->templates()->orderByDesc('id')->get(['id', 'name', 'company', 'layout', 'show_image',
            'enabled', 'subject', 'body', 'version']) as $template) {
            $templates[] = (array)$template + ['system' => false];
        }
        $items = [];
        foreach ($templates as $template) {
            if ($keyword === '' || mb_stripos($template['name'] . ' ' . $template['company'], $keyword) !== false) {
                $template['show_image'] = (bool)$template['show_image'];
                $template['enabled'] = (bool)$template['enabled'];
                $items[] = $template + ['is_default' => $template['id'] === $default];
            }
        }
        return $items;
    }

    /** 构建启用版本快照。既有目录未切换模板时保留原版。 */
    public function select(?int $id, ?array $previous = null): array
    {
        if ($id !== null && $previous !== null && $previous['id'] === $id) {
            return $previous;
        }
        $id ??= $this->defaultId();
        if ($id <= 0) {
            $template = $this->builtIns()[$id] ?? null;
        } else {
            $row = $this->templates()->where(['id' => $id, 'enabled' => true])
                ->first(['id', 'name', 'company', 'layout', 'show_image', 'enabled', 'subject', 'body', 'version']);
            $template = $row === null ? null : (array)$row;
        }
        if ($template === null) {
            throw new BusinessException('请选择已启用的商品目录模板', 422);
        }
        return $template;
    }

    /** 新增或编辑自定义版式。默认模板需先更换后才能停用。 */
    public function save(array $form): int
    {
        $id = (int)($form['id'] ?? 0);
        $name = trim($form['name']);
        if ($this->templates()->where('name', $name)->where('id', '<>', $id)->exists()) {
            throw new BusinessException('商品目录模板名称已存在', 422);
        }
        preg_match_all('/\{\{\s*(\w+)\s*\}\}/u', $form['subject'] . "\n" . $form['body'], $variables);
        if (array_diff($variables[1], ['company', 'catalog', 'customer', 'valid']) !== [] || preg_match('/[\r\n]/', $form['subject'])) {
            throw new BusinessException('主题须为单行，模板变量可用 company、catalog、customer 和 valid', 422);
        }
        $fields = [
            'name' => $name, 'company' => trim($form['company']), 'layout' => $form['layout'],
            'show_image' => (bool)$form['show_image'], 'enabled' => (bool)$form['enabled'],
            'subject' => trim($form['subject']), 'body' => trim($form['body']),
        ];
        if ($id === 0) {
            return (int)$this->templates()->insertGetId($fields + ['tenant_id' => CurrentUserContext::tenantId()]);
        }
        Db::transaction(function () use ($id, $fields): void {
            $template = $this->templates()->where('id', $id);
            $current = $template->lockForUpdate()->first(['version']);
            if ($current === null) {
                throw new BusinessException('商品目录模板不存在', 404);
            }
            if (!$fields['enabled'] && $id === $this->defaultId()) {
                throw new BusinessException('请先设置其他默认模板', 409);
            }
            $template->update($fields + ['version' => $current->version + 1]);
        });
        return $id;
    }

    /** 默认设置检查目标模板启用状态。 */
    public function makeDefault(int $id): void
    {
        Db::transaction(function () use ($id): void {
            if ($id > 0) {
                $this->templates()->where('id', $id)->lockForUpdate()->first(['id']);
            }
            $this->select($id);
            $now = date('Y-m-d H:i:s');
            Db::table('system_settings')->upsert([
                'tenant_id' => CurrentUserContext::tenantId(), 'setting_key' => self::DEFAULT_SETTING,
                'setting_value' => (string)$id, 'setting_group' => 'system', 'created_at' => $now, 'updated_at' => $now,
            ], ['tenant_id', 'setting_key'], ['setting_value', 'updated_at']);
        });
    }

    /** 删除自定义版式。已保存目录继续使用其版式快照。 */
    public function delete(int $id): void
    {
        Db::transaction(function () use ($id): void {
            $template = $this->templates()->where('id', $id);
            if ($template->lockForUpdate()->first(['id']) === null) {
                throw new BusinessException('商品目录模板不存在', 404);
            }
            if ($id === $this->defaultId()) {
                throw new BusinessException('请先设置其他默认模板', 409);
            }
            $template->delete();
        });
    }
}
