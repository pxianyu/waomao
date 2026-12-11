<?php

declare(strict_types=1);

namespace app\merchant\service\crm;

use app\service\ExcelService;
use DOMDocument;
use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\model\BaseModel;
use app\merchant\model\Customer;
use app\merchant\repository\crm\CustomerRepository;
use app\merchant\repository\support\TenantScopeFilter;
use Webman\Http\UploadFile;
use Webman\Http\Response;

final class CustomerMoreActionImportExportService
{
    /** 导入文件可识别的表头和字段对应关系。 */
    private const array IMPORT_HEADERS = [
        '客户编号', '客户名称', '联系人', '国家编码', '客户类型ID', '客户来源编码', '邮箱', '电话',
        '跟进进度编码', 'WhatsApp', '地址', '备注', '客户网站地址', '客户专属文件夹地址',
    ];

    /** 一次导入允许处理的最大记录数。 */
    private const int MAX_IMPORT_ROWS = 200;

    public static function importTemplate(string $mode): array
    {
        $updateOnly = $mode === 'update_only';
        $title = $updateOnly ? '客户导入更新模板' : '客户导入模板';
        $header = '<tr>' . implode('', array_map(
            static fn (string $value): string => '<th>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</th>',
            self::IMPORT_HEADERS
        )) . '</tr>';
        $note = $updateOnly
            ? '客户编号、邮箱或客户名称用于匹配；不更新的内容请留空。'
            : '客户名称必填；客户编号留空时系统自动生成。';
        $content = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8">'
            . '<style>table,th,td{border:1px solid #666;border-collapse:collapse;padding:6px}th{background:#eaf4ff}</style>'
            . '</head><body><p>' . $note . '</p><table>' . $header . '</table></body></html>';

        return ['file_name' => $title . '.xls', 'content' => $content];
    }

    public static function importCustomers(UploadFile $file, int $userId, string $mode, string $idsRaw): array
    {
        if (!in_array($mode, ['upsert', 'update_only'], true)) {
            throw new BusinessException('不支持的导入模式');
        }
        $path = self::storeImportFile($file);
        try {
            $ids = CustomerMoreActionIds::parseOptional($idsRaw);
            $rows = self::readImportRows($path, strtolower((string)$file->getUploadExtension()));
            $columns = array_map([self::class, 'normalizeHeader'], array_shift($rows) ?: []);
            if (count($rows) > self::MAX_IMPORT_ROWS) {
                throw new BusinessException('一次最多导入 200 条数据');
            }

            $inserted = 0;
            $updated = 0;
            foreach ($rows as $row) {
                $payload = self::buildImportPayload($columns, $row, $userId);
                $existingId = self::findExistingCustomerId($payload, $ids);
                if ($existingId > 0) {
                    Customer::queryNotDeleted()->where('id', $existingId)->update(
                        $mode === 'update_only' ? self::updateOnlyPayload($payload) : $payload
                    );
                    $updated++;
                    continue;
                }

                if ($mode === 'update_only' || $ids !== [] || ($payload['name_zh'] ?? '') === '') {
                    continue;
                }

                if (self::hasExistingCustomerNo((string)($payload['customer_no'] ?? ''))) {
                    throw new BusinessException('客户编号已存在，请更换编号');
                }

                $payload['customer_no'] = $payload['customer_no'] !== '' ? $payload['customer_no'] : self::buildCustomerNo();
                Customer::query()->create(TenantScopeFilter::fill($payload));
                $inserted++;
            }

            return ['inserted' => $inserted, 'updated' => $updated];
        } finally {
            @unlink($path);
        }
    }

    private static function updateOnlyPayload(array $payload): array
    {
        return array_filter(
            $payload,
            static fn (mixed $value, string $key): bool => in_array($key, ['updated_by', 'updated_at'], true)
                || trim((string)$value) !== '',
            ARRAY_FILTER_USE_BOTH
        );
    }

    public static function exportCurrent(PaginationDTO $pageQuery, array $filters, ?array $allowedUserIds): array
    {
        return self::exportRows('customer_current', (new CustomerRepository())->exportRows($filters, $pageQuery, $allowedUserIds));
    }

    public static function exportSelected(string $idsRaw, ?array $allowedUserIds): array
    {
        $ids = CustomerMoreActionIds::parseRequired($idsRaw, '请先选择后导出 !');
        return self::exportRows('customer_selected', (new CustomerRepository())->byIds($ids, $allowedUserIds));
    }

    public static function exportAll(array $filters, ?array $allowedUserIds): array
    {
        return self::exportRows('customer_all', (new CustomerRepository())->exportRows($filters, null, $allowedUserIds));
    }

    /** 按经销商列表的筛选与账款授权导出经营信息。 */
    public static function downloadDealers(array $rows, array $access): Response
    {
        $columns = [
            'customer_no' => '经销商编号',
            'name_zh' => '经销商名称',
            'contact_name' => '联系人',
            'phone' => '电话',
            'dealer_price_level_name' => '等级',
            'source_name' => '客户来源',
            'owner_name' => '业务员',
        ];
        if ($access['orders']) {
            $columns['dealer_month_amount'] = '本月订货';
            $columns['dealer_last_order_date'] = '最近订货';
        }
        if ($access['balances']) {
            $columns['dealer_unpaid_amount'] = '当前未清';
        }
        $columns['latest_follow_at'] = '最近跟进';
        $columns['dealer_status'] = '经销商状态';
        $statuses = ['NONE' => '待开通', 'PENDING' => '待审核', 'ACTIVE' => '已启用', 'DISABLED' => '已停用'];
        return ExcelService::download('经销商列表.xlsx', array_values($columns), array_map(
            static function (array $row) use ($columns, $statuses): array {
                $row['dealer_status'] = $statuses[$row['dealer_status']];
                $row['dealer_price_level_name'] = $row['dealer_price_level_name'] ?: '标准价';
                return array_map(static fn (string $key) => $row[$key], array_keys($columns));
            },
            $rows
        ));
    }

    private static function exportRows(string $prefix, array $rows): array
    {
        $tenantId = TenantScopeFilter::currentTenantId();
        if ($tenantId <= 0) {
            throw new BusinessException('导出任务租户上下文缺失');
        }

        $dir = public_path('exports/customer_more/tenant_' . $tenantId);
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new BusinessException('导出目录创建失败');
        }

        $filename = $prefix . '_' . date('YmdHis') . '_' . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT) . '.csv';
        $path = $dir . DIRECTORY_SEPARATOR . $filename;
        $headers = ['客户编号', '客户名称', '联系人', '国家', '客户来源', '客户类型', '跟进进度', '邮箱', '电话', 'WhatsApp', '所属人员', '最新跟踪时间', '最新跟踪内容', '备注', '客户网站地址', '客户专属文件夹地址', '创建时间', '更新人', '更新时间'];
        $keys = ['customer_no', 'name_zh', 'contact_name', 'country_name', 'source_name', 'category_name', 'follow_status_name', 'email', 'phone', 'whatsapp', 'owner_name', 'latest_follow_at', 'latest_follow_content', 'remark', 'website', 'folder_path', 'created_at', 'updated_by_name', 'updated_at'];
        ExcelService::csv($headers, array_map(
            static fn (array $row): array => array_map(static fn (string $key): string => (string)($row[$key] ?? ''), $keys),
            $rows
        ), $path);
        return ['file_name' => $filename, 'download_url' => '/exports/customer_more/tenant_' . $tenantId . '/' . $filename];
    }

    private static function buildImportPayload(array $columns, array $row, int $userId): array
    {
        $data = [];
        foreach ($columns as $index => $column) {
            if ($column !== '') {
                $data[$column] = trim((string)($row[$index] ?? ''));
            }
        }

        $now = BaseModel::nowString();
        $phone = trim((string)($data['phone'] ?? ''));
        return [
            'customer_no' => trim((string)($data['customer_no'] ?? '')),
            'name_zh' => trim((string)($data['name_zh'] ?? '')),
            'contact_name' => trim((string)($data['contact_name'] ?? '')),
            'country_code' => trim((string)($data['country_code'] ?? '')),
            'category_id' => (int)($data['category_id'] ?? 0) ?: null,
            'source_code' => trim((string)($data['source_code'] ?? '')),
            'email' => trim((string)($data['email'] ?? '')),
            'phone' => $phone,
            'mobile' => $phone,
            'follow_status_code' => trim((string)($data['follow_status_code'] ?? '')),
            'whatsapp' => trim((string)($data['whatsapp'] ?? '')),
            'address' => trim((string)($data['address'] ?? '')),
            'remark' => trim((string)($data['remark'] ?? '')),
            'website' => trim((string)($data['website'] ?? '')),
            'folder_path' => trim((string)($data['folder_path'] ?? '')),
            'updated_by' => $userId > 0 ? $userId : null,
            'updated_at' => $now,
        ];
    }

    private static function normalizeHeader(string $header): string
    {
        $key = ltrim(trim($header), "\xEF\xBB\xBF");
        return [
            '客户编号' => 'customer_no',
            '客户名称' => 'name_zh',
            '联系人' => 'contact_name',
            '国家编码' => 'country_code',
            '客户类型ID' => 'category_id',
            '客户来源编码' => 'source_code',
            '邮箱' => 'email',
            '电话' => 'phone',
            '跟进进度编码' => 'follow_status_code',
            'WhatsApp' => 'whatsapp',
            '地址' => 'address',
            '备注' => 'remark',
            '客户网站地址' => 'website',
            '客户专属文件夹地址' => 'folder_path',
        ][$key] ?? '';
    }

    private static function findExistingCustomerId(array $payload, array $ids): int
    {
        $query = Customer::queryNotDeleted();
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        $customerNo = trim((string)($payload['customer_no'] ?? ''));
        if ($customerNo !== '') {
            return (int)((clone $query)->where('customer_no', $customerNo)->value('id') ?? 0);
        }

        $email = trim((string)($payload['email'] ?? ''));
        if ($email !== '') {
            return (int)((clone $query)->where('email', $email)->value('id') ?? 0);
        }

        $name = trim((string)($payload['name_zh'] ?? ''));
        return $name === '' ? 0 : (int)($query->where('name_zh', $name)->value('id') ?? 0);
    }

    private static function hasExistingCustomerNo(string $customerNo): bool
    {
        $customerNo = trim($customerNo);
        if ($customerNo === '') {
            return false;
        }

        return Customer::query()->where('customer_no', $customerNo)->exists();
    }

    private static function readImportRows(string $path, string $extension): array
    {
        if ($extension === 'csv') {
            $reader = fopen($path, 'rb');
            if ($reader === false) {
                throw new BusinessException('读取导入文件失败');
            }
            $rows = [];
            while (($row = fgetcsv($reader)) !== false) {
                $rows[] = array_map([self::class, 'normalizeCell'], $row);
            }
            fclose($reader);
            return $rows;
        }

        $content = file_get_contents($path);
        if ($content === false) {
            throw new BusinessException('读取导入文件失败');
        }
        $encoding = mb_detect_encoding($content, ['UTF-8', 'GBK', 'GB2312', 'BIG5'], true);
        $html = $encoding === false ? $content : mb_convert_encoding($content, 'UTF-8', $encoding);
        if (stripos($html, '<table') === false) {
            throw new BusinessException('xls 文件格式不正确，请使用下载的模板');
        }

        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        if ($loaded === false) {
            throw new BusinessException('读取 xls 文件失败');
        }
        $rows = [];
        foreach ($dom->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if (in_array($cell->nodeName, ['td', 'th'], true)) {
                    $cells[] = self::normalizeCell((string)$cell->textContent);
                }
            }
            if ($cells !== []) {
                $rows[] = $cells;
            }
        }
        return $rows;
    }

    private static function normalizeCell(mixed $value): string
    {
        return trim(str_replace("\xc2\xa0", ' ', (string)$value));
    }

    private static function storeImportFile(UploadFile $file): string
    {
        $extension = strtolower((string)$file->getUploadExtension());
        if (!$file->isValid() || !in_array($extension, ['xls', 'csv'], true)) {
            throw new BusinessException('请上传有效的 xls/csv 文件');
        }

        $dir = runtime_path('imports/customer_more');
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new BusinessException('导入目录创建失败');
        }

        $path = $dir . DIRECTORY_SEPARATOR . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
        $file->move($path);
        return $path;
    }

    private static function buildCustomerNo(): string
    {
        return 'CUS' . date('ymdHis') . random_int(10, 99);
    }

}
