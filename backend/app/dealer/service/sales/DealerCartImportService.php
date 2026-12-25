<?php

declare(strict_types=1);

namespace app\dealer\service\sales;

use app\dealer\service\crm\DealerPricingService;
use app\exception\BusinessException;
use app\merchant\model\Product;
use app\service\Money;
use stdClass;
use support\Db;
use Vtiful\Kernel\Excel;
use Webman\Http\UploadFile;
use ZipArchive;

/** 将快速订货明细核对后合并到当前账号和渠道的订货车。 */
final class DealerCartImportService
{
    /** 文件和粘贴内容最多 5 MiB。 */
    public const int MAX_BYTES = 5 * 1024 * 1024;
    /** 来源行数上限。订货车仍按现有合同限制为 100 种商品。 */
    public const int MAX_ROWS = 1000;

    /** 解析 CSV、TSV、TXT 或工作簿第一张表，保留原始行号及编码前导零。 */
    public function read(string $text, ?UploadFile $file): array
    {
        if ($file !== null && (!$file->isValid() || $file->getSize() > self::MAX_BYTES)) {
            throw new BusinessException('请选择不超过 5 MB 的有效文件');
        }
        $extension = $file === null ? '' : strtolower($file->getUploadExtension());
        if ($extension === 'xlsx') {
            return $this->workbook((string)$file->getRealPath());
        }
        if ($file !== null) {
            if (!in_array($extension, ['csv', 'txt', 'tsv'], true)) {
                throw new BusinessException('请选择 CSV、TXT、TSV 或 XLSX 文件');
            }
            $text = (string)file_get_contents($file->getRealPath());
        }
        if (strlen($text) > self::MAX_BYTES || !mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            throw new BusinessException('请输入不超过 5 MB 的 UTF-8 文本');
        }
        $rows = [];
        $text = str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
        $lines = preg_split('/\r\n|\n|\r/', rtrim($text, "\r\n"), self::MAX_ROWS + 2);
        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $delimiter = str_contains($line, "\t") ? "\t" : (str_contains($line, '|') ? '|' : ',');
            $rows[$index + 1] = str_getcsv($line, $delimiter, escape: '');
        }
        return $rows;
    }

    /** 读取受限工作簿，避免展开大压缩包或将公式当作订货数据。 */
    public function workbook(string $path): array
    {
        $archive = new ZipArchive();
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            throw new BusinessException('无法读取 XLSX 文件');
        }
        try {
            if ($archive->locateName('xl/workbook.xml') === false) {
                throw new BusinessException('请选择有效的 XLSX 工作簿');
            }
            $size = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->statIndex($index);
                $size += $entry['size'];
                if ($size > 32 * 1024 * 1024 || $entry['name'] === 'xl/vbaProject.bin') {
                    throw new BusinessException('工作簿内容过大或包含宏');
                }
            }
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $name = $archive->getNameIndex($index);
                if (preg_match('~^xl/worksheets/[^/]+\.xml$~D', $name)
                    && preg_match('/<(?:[\w.-]+:)?f(?=[\s\/>])/', (string)$archive->getFromIndex($index))) {
                    throw new BusinessException('工作簿包含公式，请粘贴为值后重新导入');
                }
            }
        } finally {
            $archive->close();
        }
        $excel = new Excel(['path' => dirname($path) . DIRECTORY_SEPARATOR]);
        try {
            $excel->openFile(basename($path))->openSheet();
            $rows = [];
            for ($line = 1; $line <= self::MAX_ROWS + 2; $line++) {
                $row = $excel->nextRow(array_fill(0, 4, Excel::TYPE_STRING));
                if ($row === null) {
                    break;
                }
                $rows[$line] = $row;
            }
            return $rows;
        } catch (\Exception) {
            throw new BusinessException('无法读取工作簿第一张表');
        }
    }

    /** 解析编码、校验单位并归并同一商品的原始行。 */
    public function preview(stdClass $account, array $channel, array $rows, bool $planning = false, bool $useCart = true): array
    {
        if (count($rows) > self::MAX_ROWS + 1 || ($rows !== [] && max(array_keys($rows)) > self::MAX_ROWS + 1)) {
            throw new BusinessException('每次最多导入 1000 行商品');
        }
        $entries = $errors = [];
        $first = true;
        $quantityBeforeUnit = false;
        foreach ($rows as $line => $cells) {
            $cells = array_map(static fn ($value): string => trim((string)$value), $cells);
            while ($cells !== [] && end($cells) === '') {
                array_pop($cells);
            }
            if ($cells === []) {
                continue;
            }
            $source = implode(' | ', $cells);
            $quantityLabels = ['qty', 'quantity', '数量', '订货数量'];
            if ($first && in_array(mb_strtolower($cells[0]), ['sku', '商品编码', '商品编号', '货号', '条码'], true)
                && (in_array(mb_strtolower((string)end($cells)), $quantityLabels, true)
                    || (count($cells) === 3 && in_array(mb_strtolower($cells[1]), $quantityLabels, true)
                        && in_array(mb_strtolower($cells[2]), ['unit', '单位'], true)))) {
                $quantityBeforeUnit = count($cells) === 3 && in_array(mb_strtolower($cells[1]), $quantityLabels, true);
                $first = false;
                continue;
            }
            $first = false;
            $sku = $cells[0];
            $quantity = $quantityBeforeUnit ? ($cells[1] ?? '') : (string)end($cells);
            if (!in_array(count($cells), [2, 3], true) || $sku === '' || mb_strlen($sku) > 100
                || !preg_match('/^\d{1,6}$/D', $quantity) || (int)$quantity === 0) {
                $errors[] = ['line' => $line, 'source' => mb_substr($source, 0, 200), 'message' => '填写商品编码及 1–999999 的整数数量，单位可选'];
                continue;
            }
            $entries[] = ['line' => $line, 'source' => mb_substr($source, 0, 200), 'sku' => $sku,
                'unit' => count($cells) === 3 ? $cells[$quantityBeforeUnit ? 2 : 1] : '', 'quantity' => (int)$quantity];
        }
        if ($entries === [] && $errors === []) {
            throw new BusinessException('请至少填写一行商品');
        }
        if (count($entries) + count($errors) > self::MAX_ROWS) {
            throw new BusinessException('每次最多导入 1000 行商品');
        }
        $codes = array_values(array_unique(array_column($entries, 'sku')));
        $ids = array_values(array_filter($codes, static fn (string $code): bool => preg_match('/^[1-9]\d{0,17}$/D', $code) === 1));
        $products = $codes === [] ? collect() : (new DealerPricingService())->pricedProducts($account->tenant_id, $account->customer_id, $channel)
            ->where(static function ($query) use ($codes, $ids): void {
                $query->whereIn('p.product_no', $codes)->orWhereIn('p.sku_no', $codes)
                    ->orWhereIn('p.dealer_barcode', $codes)->orWhereIn('p.id', $ids);
                foreach ($codes as $code) {
                    $query->orWhereRaw('JSON_CONTAINS(p.dealer_barcodes, JSON_QUOTE(?))', [$code])
                        ->orWhereRaw("JSON_SEARCH(p.dealer_order_units, 'one', ?, NULL, '$[*].barcode') IS NOT NULL", [$code]);
                }
            })->get();
        $lookup = $units = $baseUnits = [];
        foreach ($products as $product) {
            foreach ([$product->unit_code, ...array_column($product->dealer_order_units ?? [], 'unit_code')] as $unit) {
                $units[$product->id][mb_strtolower((string)$unit)] = $unit;
            }
            foreach ([$product->sku_no, $product->product_no, $product->dealer_barcode, (string)$product->id, ...($product->dealer_barcodes ?? [])] as $code) {
                if ($code !== null && $code !== '') {
                    $lookup[mb_strtolower((string)$code)][$product->id] = $product->unit_code;
                }
            }
            $productId = $product->getKey();
            $baseUnits[$productId] = $product->getAttribute('unit_code');
            foreach ($product->dealer_order_units ?? [] as $orderUnit) {
                $unitBarcode = trim((string)($orderUnit['barcode'] ?? ''));
                if ($unitBarcode !== '' && isset($orderUnit['unit_code'])) {
                    $lookup[mb_strtolower($unitBarcode)][$productId] = (string)$orderUnit['unit_code'];
                }
            }
        }
        $counts = $sources = [];
        foreach ($entries as $entry) {
            $matched = $lookup[mb_strtolower($entry['sku'])] ?? [];
            $id = array_key_first($matched);
            $unit = $entry['unit'] === '' ? ($matched[$id] ?? null) : ($units[$id][mb_strtolower($entry['unit'])] ?? null);
            $error = match (true) {
                $matched === [] => '编码不存在或当前渠道不可订购',
                count($matched) > 1 => '编码对应多个商品，请使用唯一货号',
                $entry['unit'] !== '' && $unit === null => '单位与该商品的订货单位不符',
                default => '',
            };
            if ($error !== '') {
                $errors[] = ['line' => $entry['line'], 'source' => $entry['source'], 'message' => $error];
                continue;
            }
            $key = $unit === $baseUnits[$id] ? $id : $id . ':' . $unit;
            $sources[$key] = $entry;
            $counts[$key] = ($counts[$key] ?? 0) + $entry['quantity'];
        }
        $result = $this->quote($account, $channel, $counts, $planning || !$useCart ? [] : $this->cart($account, $channel['id'], false), $planning);
        foreach ($result['errors'] as $id => $error) {
            $errors[] = ['line' => $sources[$id]['line'] ?? 0, 'source' => $sources[$id]['source'] ?? '', 'message' => $error];
        }
        usort($errors, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);
        return ['items' => $result['items'], 'errors' => $errors,
            'preview_key' => !$planning && $useCart && $errors === [] ? $result['preview_key'] : null];
    }

    public function replace(stdClass $account, array $channel, array $items, ?array $expected): void
    {
        Db::transaction(function () use ($account, $channel, $items, $expected): void {
            $previous = $this->cart($account, $channel['id'], true);
            if ($expected !== null && $previous != $expected && $previous != $items) {
                throw new BusinessException('订货车已在其他页面更新，请核对后再修改', 409);
            }
            $changed = array_diff_assoc($items, $previous);
            if ($changed !== []) {
                $review = $this->quote($account, $channel, $changed, array_diff_key($items, $changed));
                if ($review['errors'] !== []) {
                    throw new BusinessException(reset($review['errors']), 409);
                }
            }
            $this->saveCart($account, $channel['id'], $items);
        });
    }

    /** 加购时重验数量、可售范围和价格，拒绝使用已过时的预览。 */
    public function add(stdClass $account, array $channel, array $counts, string $previewKey): void
    {
        Db::transaction(function () use ($account, $channel, $counts, $previewKey): void {
            $cart = $this->cart($account, $channel['id'], true);
            $result = $this->quote($account, $channel, $counts, $cart);
            if ($counts === [] || $result['errors'] !== [] || !hash_equals($result['preview_key'], $previewKey)) {
                throw new BusinessException('订货车、商品数量规则或价格已变化，请重新核对导入结果', 409);
            }
            $this->saveCart($account, $channel['id'], $result['cart']);
        });
    }

    protected function saveCart(stdClass $account, int $storeId, array $items): void
    {
        $key = ['tenant_id' => $account->tenant_id, 'dealer_user_id' => $account->id, 'store_id' => $storeId];
        Db::table('dealer_carts')->upsert([$key + ['items' => json_encode((object)$items, JSON_THROW_ON_ERROR)]],
            array_keys($key), ['items']);
    }

    /** 按合并后数量匹配阶梯单价，并生成核对凭据。 */
    public function quote(stdClass $account, array $channel, array $counts, array $cart, bool $planning = false): array
    {
        ksort($counts);
        ksort($cart);
        $merged = $cart;
        $items = $errors = [];
        $pricing = new DealerPricingService();
        $orders = new DealerOrderService();
        $lines = $orders->orderLines($counts);
        $required = $sourceKeys = [];
        $products = $counts === [] ? collect() : $pricing->pricedProducts($account->tenant_id, $account->customer_id, $channel)
            ->whereIn('p.id', array_column($lines, 'product_id'))->get()->keyBy('id');
        foreach ($lines as $line) {
            $id = $line['product_id'];
            $unit = $line['unit_code'] ?? null;
            $key = $unit === null ? $id : $id . ':' . $unit;
            $count = $line['quantity'];
            $product = $products->get($id);
            $quantity = ($cart[$key] ?? 0) + $count;
            try {
                if ($product === null) {
                    throw new BusinessException('商品当前不可订购');
                }
                if ($unit !== null && $unit === $product->unit_code) {
                    throw new BusinessException('基本单位请直接按商品数量订货');
                }
                $priced = Product::dealerPriceForQuantity($pricing->priceProduct($product, $unit), $quantity, true);
                $factor = $priced['unit_factor'] ?? 1;
                if ($quantity * $factor > 999999) {
                    throw new BusinessException('合并后基础数量不能超过 999999');
                }
                if (!$planning) {
                    Product::assertDealerQuantity($product->getAttributes(), $quantity * $factor);
                }
                $items[] = [
                    'product_id' => $id, 'name' => $product->name_zh, 'sku' => $product->sku_no ?: $product->product_no,
                    'unit' => $unit ?? $product->unit_code, 'base_unit' => $product->unit_code, 'unit_factor' => $factor,
                    'quantity' => $count, 'cart_quantity' => $cart[$key] ?? 0,
                    'merged_quantity' => $quantity, 'unit_price' => $priced['price'], 'amount' => Money::mul($priced['price'], $quantity),
                ] + array_intersect_key($line, ['unit_code' => true]) + $product->only(['dealer_min_quantity', 'dealer_order_multiple', 'dealer_max_quantity']);
                $merged[$key] = $quantity;
                $required[$id] = $quantity * $factor;
                $sourceKeys[$id] = $key;
            } catch (BusinessException $exception) {
                $errors[$key] = $exception->getMessage();
            }
        }
        if (!$planning) {
            $groups = [];
            foreach ($orders->orderLines($merged) as $line) {
                $groups[$line['product_id']][] = $line;
            }
            foreach ($sourceKeys as $id => $key) {
                if (count($groups[$id]) === 1) {
                    continue;
                }
                try {
                    $required[$id] = $orders->priceLines($products, $groups[$id])['quantities'][$id];
                } catch (BusinessException $exception) {
                    $errors[$key] = $exception->getMessage();
                    unset($required[$id]);
                }
            }
        }
        if (count($merged) > 100) {
            $errors[0] = '每次最多处理 100 种商品';
        }
        $key = $orders->previewKey($account->tenant_id, $account->customer_id, $channel,
            [$account->id, $cart, $items]);
        return ['items' => $items, 'errors' => $errors, 'cart' => $merged, 'required' => $required, 'preview_key' => $key];
    }

    /** 现有购物车存储以账号和渠道为唯一键。 */
    public function cart(stdClass $account, int $storeId, bool $lock): array
    {
        $query = Db::table('dealer_carts')->where(['tenant_id' => $account->tenant_id, 'dealer_user_id' => $account->id, 'store_id' => $storeId]);
        if ($lock) {
            // 首次加购时还没有购物车行，先锁定所属账号。
            Db::table('dealer_users')->where(['tenant_id' => $account->tenant_id, 'id' => $account->id])->lockForUpdate()->value('id');
            $query->lockForUpdate();
        }
        $saved = $query->value('items');
        return $saved === null ? [] : json_decode($saved, true, flags: JSON_THROW_ON_ERROR);
    }
}
