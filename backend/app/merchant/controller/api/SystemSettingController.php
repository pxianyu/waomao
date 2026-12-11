<?php

declare(strict_types=1);

namespace app\merchant\controller\api;

use app\exception\BusinessException;
use app\service\Money;
use app\merchant\model\SettlementAccount;
use app\merchant\model\SystemSetting;
use app\merchant\model\Warehouse;
use app\merchant\repository\system\SystemSettingRepository;
use app\merchant\service\auth\CurrentUserContext;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\Http\UploadFile;
use Throwable;

final class SystemSettingController extends BaseController
{
    /** 系统设置允许保存的基础配置字段。 */
    private const array BASIC_FIELDS = [
        'company_name',
        'system_name',
        'fuzerenname',
        'bumentel',
        'ename',
        'lianxiren',
        'tel',
        'fax',
        'email',
        'address',
        'eaddress',
        'website',
        'beizhu',
        'logo',
    ];

    /** 各单据生成编号时使用的默认前缀。 */
    private const array NUMBER_PREFIXES = [
        'custom',
        'product',
        'gongyingshang',
        'baojiadan',
        'yangpindan',
        'xiaoshoudingdan',
        'caigoudingdan',
        'chuyundan',
        'pandiandan',
        'chukudan',
        'rukudan',
    ];

    /** 单据编号支持的格式选项。 */
    private const array NUMBER_MODES = ['年月日+ID', '年月+ID', '年+ID'];

    /** 获取系统基本设置。 */
    public function detail(Request $request): Response
    {
        if ($request->get('kind') === 'dealer_warehouses') {
            return $this->success(['items' => Warehouse::enabledOptions()]);
        }
        if ($request->get('kind') === 'dealer_receipt_accounts') {
            return $this->success(['items' => SettlementAccount::dealerReceiptAccounts(CurrentUserContext::tenantId())->orderBy('id')
                ->get(['id', 'account_name', 'bank_name', 'account_no'])]);
        }
        return $this->success((new SystemSettingRepository())->load());
    }

    /** 保存系统基本设置。 */
    public function save(Request $request): Response
    {
        $payload = [];
        $fields = self::BASIC_FIELDS;
        foreach (self::NUMBER_PREFIXES as $prefix) {
            $fields[] = $prefix . '_wenben';
            $fields[] = $prefix . '_wenben1';
            $fields[] = $prefix . '_width';
        }

        if ($request->post('dealer_auto_confirm_limit') !== null) {
            $limit = trim((string)$request->post('dealer_auto_confirm_limit'));
            $warehouse = trim((string)$request->post('dealer_auto_confirm_warehouse'));
            if ($limit !== '' && !preg_match('/^\d{1,10}(?:\.\d{1,4})?$/D', $limit)) {
                throw new BusinessException('订货免审上限须为有效金额');
            }
            if ($warehouse !== '' && (!ctype_digit($warehouse) || !Warehouse::queryEnabled()->whereKey((int)$warehouse)->exists())) {
                throw new BusinessException('请选择有效的厂家免审出库仓库');
            }
            $payload['dealer_auto_confirm_limit'] = $limit;
            $payload['dealer_auto_confirm_warehouse'] = $warehouse;
        }
        $announcement = $request->post('dealer_announcement');
        if ($announcement !== null) {
            if (!is_string($announcement) || mb_strlen(trim($announcement)) > 300) {
                throw new BusinessException('经销商公告须为 300 字以内的文本');
            }
            $payload['dealer_announcement'] = trim($announcement);
        }
        $receiptAccount = $request->post('dealer_receipt_account_id');
        if ($receiptAccount !== null) {
            if ($receiptAccount !== '' && (!is_string($receiptAccount) || !ctype_digit($receiptAccount)
                || !SettlementAccount::dealerReceiptAccounts(CurrentUserContext::tenantId())->whereKey((int)$receiptAccount)->exists())) {
                throw new BusinessException('请选择启用的人民币银行结算账户');
            }
            $payload['dealer_receipt_account_id'] = $receiptAccount;
        }
        $validDays = $request->post('dealer_quote_valid_days');
        if ($validDays !== null) {
            if ($validDays !== '' && (!is_scalar($validDays) || !preg_match('/^[1-9]\d{0,2}$/D', (string)$validDays)
                || (int)$validDays > 365)) {
                throw new BusinessException('报价默认有效期须为 1 至 365 天');
            }
            $payload['dealer_quote_valid_days'] = (string)$validDays;
        }
        $tax = $request->post('dealer_tax');
        if ($tax !== null) {
            if ($tax !== '') {
                $config = is_string($tax) ? json_decode($tax, true) : null;
                if (!is_array($config) || !in_array($config['mode'] ?? null, ['INCLUSIVE', 'EXCLUSIVE'], true)
                    || !is_string($config['rate'] ?? null) || !preg_match('/^\d{1,3}(?:\.\d{1,4})?$/D', $config['rate'])
                    || Money::gt($config['rate'], '100') || !is_bool($config['tax_fees'] ?? null)
                    || !in_array($config['scale'] ?? null, [2, 4], true)) {
                    throw new BusinessException('请填写有效的计税方式、0 至 100 的税率和舍入精度');
                }
                $tax = json_encode(['mode' => $config['mode'], 'rate' => Money::format($config['rate']),
                    'tax_fees' => $config['tax_fees'], 'scale' => $config['scale']], JSON_THROW_ON_ERROR);
            }
            $payload['dealer_tax'] = $tax;
        }

        foreach ($fields as $field) {
            $value = $request->post($field, '');
            $payload[$field] = is_scalar($value) || $value === null ? trim((string)$value) : '';
        }

        foreach (self::NUMBER_PREFIXES as $prefix) {
            $mode = $payload[$prefix . '_wenben1'];
            if (!in_array($mode, self::NUMBER_MODES, true)) {
                throw new BusinessException('日期规则无效');
            }

            $width = $payload[$prefix . '_width'];
            if ($width !== '' && (!ctype_digit($width) || (int)$width < 1)) {
                throw new BusinessException('编号宽度必须为正整数');
            }
        }

        $repository = new SystemSettingRepository();
        $oldLogo = trim((string)($repository->load()['logo'] ?? ''));
        $newLogo = '';
        $logoFile = $request->file('logo_file');
        if ($logoFile !== null) {
            $newLogo = $this->storeLogo($logoFile);
            $payload['logo'] = $newLogo;
        }

        try {
            $repository->save($payload);
        } catch (Throwable $throwable) {
            $this->removeManagedLogo($newLogo);
            throw $throwable;
        }

        if ($oldLogo !== $payload['logo']) {
            $this->removeManagedLogo($oldLogo);
        }

        return $this->success([], '系统设置已保存');
    }

    /** 售后政策独立保存，避免覆盖其他管理员正在修改的系统参数。 */
    public function saveAfterSales(Request $request): Response
    {
        $enabled = $request->post(SystemSetting::DEALER_AFTER_SALES);
        if (!in_array($enabled, ['0', '1'], true)) {
            throw new BusinessException('请选择有效的售后服务开关', 422);
        }
        (new SystemSettingRepository())->saveAfterSales($enabled, $request->getRealIp(false));
        return $this->success([], '售后设置已保存');
    }

    private function storeLogo(mixed $file): string
    {
        if (!$file instanceof UploadFile || !$file->isValid()) {
            throw new BusinessException('请选择有效图片');
        }
        if ((int)$file->getSize() > 5 * 1024 * 1024) {
            throw new BusinessException('公司 LOGO 不能超过 5 MB');
        }

        $extension = strtolower((string)$file->getUploadExtension());
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            throw new BusinessException('仅支持 jpg/jpeg/png/gif/webp');
        }

        $relativePath = 'data/imgs/' . date('Ymd') . '/company_logo_' . bin2hex(random_bytes(16)) . '.' . $extension;
        $fullPath = public_path() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $directory = dirname($fullPath);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new BusinessException('创建图片目录失败');
        }
        if ($file->move($fullPath) === false) {
            throw new BusinessException('保存图片失败');
        }

        return '/' . $relativePath;
    }

    private function removeManagedLogo(string $path): void
    {
        if (!preg_match('#^/data/imgs/\d{8}/company_logo_[a-f0-9]{32}\.(?:jpg|jpeg|png|gif|webp)$#', $path)) {
            return;
        }

        $fullPath = public_path() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($path, '/'));
        if (is_file($fullPath)) {
            unlink($fullPath);
        }
    }
}
