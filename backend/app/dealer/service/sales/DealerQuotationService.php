<?php

declare(strict_types=1);

namespace app\dealer\service\sales;

use app\exception\BusinessException;
use app\service\Money;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\model\Customer;
use app\merchant\model\Quotation;
use app\merchant\model\SalesStore;
use app\merchant\service\auth\CurrentUserContext;
use app\dealer\service\crm\DealerPricingService;
use app\merchant\service\crm\SalesStoreService;
use app\merchant\service\crm\TradeDocumentOwnedService;
use app\merchant\support\PublicImageUrl;
use support\Db;

/** 维护报价范围、价格快照、有效期与展示数据。 */
final class DealerQuotationService
{
    /** 商户订货报价的页面和动作授权标识。 */
    public const string PAGE = 'waimao.page.dealer_quotes';

    /** 按当前租户及客户归属约束报价读取范围。 */
    public function merchantQuotes(): Builder
    {
        $stores = SalesStore::accessible()->select('sales_stores.id');
        $direct = CurrentUserContext::canAny([self::PAGE . '.direct']);
        return Quotation::query()->where('tenant_id', CurrentUserContext::tenantId())
            ->whereNull('deleted_at')->whereNotNull('dealer_store_id')
            ->where(function (Builder $query) use ($stores, $direct): void {
                $query->whereIn('dealer_store_id', $stores);
                if ($direct) {
                    $query->orWhere(static function (Builder $query): void {
                        $query->where('dealer_store_id', 0)
                            ->whereIn('customer_id', (new SalesStoreService())->dealerCustomers()->select('customers.id'));
                    });
                }
            });
    }

    /** 列出当前员工在指定业务页面中可用的接单渠道。 */
    public function merchantChannels(string $page = self::PAGE): array
    {
        $stores = SalesStore::accessible()->where('enabled', 1)->orderBy('name')->get(['id', 'name', 'mode'])->toArray();
        if (CurrentUserContext::canAny([$page . '.direct'])) {
            array_unshift($stores, ['id' => 0, 'name' => '厂家直营', 'mode' => SalesStore::SHARED]);
        }
        return $stores;
    }

    /** 约束可供当前经销商查看的已发布报价。 */
    public function publishedQuotes(int $storeId, int $customerId, int $employeeId, array $bounds): Builder
    {
        return $this->merchantQuotes()
            ->when($storeId >= 0, static fn (Builder $q) => $q->where('quotations.dealer_store_id', $storeId))
            ->when($customerId > 0, static fn (Builder $q) => $q->where('quotations.customer_id', $customerId))
            ->when($employeeId > 0, static fn (Builder $q) => $q->where('quotations.owner_user_id', $employeeId))
            ->whereBetween('quotations.dealer_quote_snapshot->published_at', $bounds);
    }

    /** 验证报价有效期和商品后保存新的快照版本。 */
    public function save(array $input): array
    {
        $id = (int)($input['id'] ?? 0);
        $storeId = (int)($input['store_id'] ?? -1);
        $customerId = (int)($input['customer_id'] ?? 0);
        $validUntil = (string)($input['valid_until'] ?? '');
        $templateId = $input['template_id'] ?? null;
        if ($templateId !== null && filter_var($templateId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
            throw new BusinessException('请选择有效的报价模板', 422);
        }
        $templateId = $templateId === null ? null : (int)$templateId;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $validUntil);
        $terms = trim((string)($input['terms'] ?? ''));
        $fees = (string)($input['fees'] ?? '0');
        $discount = (string)($input['discount'] ?? '0');
        $inputLines = $input['items'] ?? null;
        if ($date === false || $date->format('Y-m-d') !== $validUntil || $validUntil < date('Y-m-d')
            || mb_strlen($terms) > 3000 || !preg_match('/^\d{1,10}(?:\.\d{1,4})?$/D', $fees)
            || !preg_match('/^\d{1,10}(?:\.\d{1,4})?$/D', $discount)
            || !is_array($inputLines) || $inputLines === [] || count($inputLines) > 100) {
            throw new BusinessException('请填写有效的报价明细、有效期、费用和折扣');
        }
        $orders = new DealerOrderService();
        $selected = $orders->orderLines($orders->quantities($inputLines, true, true));
        return Db::transaction(function () use ($id, $storeId, $customerId, $validUntil, $terms, $fees, $discount, $orders, $selected, $templateId): array {
            $actor = CurrentUserContext::userId();
            $tenantId = CurrentUserContext::tenantId();
            $store = $storeId !== 0 ? SalesStore::requireAccessible($storeId) : null;
            if (!$store && !CurrentUserContext::canAny([self::PAGE . '.direct'])) {
                throw new BusinessException('无权创建直营报价', 403);
            }
            $customer = (new SalesStoreService())->dealerCustomers($storeId)->whereKey($customerId)
                ->first(['name_zh', 'owner_user_id', 'created_by']);
            if (!$customer instanceof Customer) {
                throw new BusinessException('经销商未启用或未获渠道授权', 403);
            }
            $quotation = null;
            if ($id > 0) {
                $quotation = $this->merchantQuotes()->whereKey($id)->lockForUpdate()->first();
                if (!$quotation || !in_array($quotation->status, ['DRAFT', 'PENDING'], true)
                    || (int)$quotation->owner_user_id !== $actor || (int)$quotation->dealer_store_id !== $storeId
                    || (int)$quotation->customer_id !== $customerId) {
                    throw new BusinessException('只能编辑本人尚未发布的报价', 403);
                }
            }
            $channel = ['id' => $storeId, 'mode' => $store?->mode ?? SalesStore::SHARED];
            $productIds = array_unique(array_column($selected, 'product_id'));
            $goods = (new DealerPricingService())->pricedProducts($tenantId, $customerId, $channel)
                ->whereIn('p.id', $productIds)->addSelect('p.pic')->get()->keyBy('id');
            if ($goods->count() !== count($productIds)) {
                throw new BusinessException('有商品未授权、已下架或未定价');
            }
            $items = [];
            ['items' => $lines, 'subtotal' => $subtotal] = $orders->priceLines($goods, $selected);
            foreach ($lines as $productId => &$line) {
                $line['image_url'] = PublicImageUrl::normalize((string)$goods[$productId]->pic);
            }
            unset($line);
            foreach (self::displayLines(array_values($lines)) as $line) {
                $items[] = ['product_id' => $line['id'], 'quantity' => $line['quantity'], 'unit_price' => $line['price'],
                    'unit_code' => $line['unit_code']];
            }
            $tax = DealerOrderService::calculateTax(DealerOrderService::taxPolicy($tenantId), $subtotal, $fees, $discount);
            $total = Money::sub(Money::add($subtotal, $fees), $discount);
            if (($tax['mode'] ?? null) === 'EXCLUSIVE') {
                $total = Money::add($total, $tax['amount']);
            }
            if (!Money::gt($total, '0') || Money::gt($discount, $subtotal)
                || Money::cmp($subtotal, '100000000000000') >= 0 || Money::cmp($total, '100000000000000') >= 0) {
                throw new BusinessException('报价总额超出允许范围');
            }
            $manufacturer = Db::table('waimao_tenants')->where('id', $tenantId)->value('name');
            $template = (new DealerQuotationTemplateService())->select($templateId, $manufacturer, $quotation?->dealer_quote_snapshot['template'] ?? null);
            $snapshot = [
                'version' => (int)($quotation?->dealer_quote_snapshot['version'] ?? 0) + 1,
                'customer' => $customer->name_zh,
                'customer_owner_id' => $customer->owner_user_id,
                'customer_developer_id' => $customer->created_by,
                'manufacturer' => $manufacturer,
                'template' => $template,
                'channel' => $store?->name ?? '厂家直营',
                'mode' => $channel['mode'],
                'accounting_store_id' => $store?->accountingStoreId() ?? 0,
                'created_by' => $actor,
                'lines' => array_values($lines),
                'tax' => $tax,
                'history' => $quotation?->dealer_quote_snapshot['history'] ?? [],
            ];
            $payload = [
                'id' => $id, 'customer_id' => $customerId, 'quote_date' => date('Y-m-d'), 'valid_until' => $validUntil,
                'currency_code' => 'CNY', 'exchange_rate' => '1', 'other_fee_amount' => $fees,
                'discount_amount' => $discount, 'remark' => $terms, 'items' => $items, 'dealer_store_id' => $storeId,
                'dealer_quote_status' => Money::gt($discount, '0') ? 'PENDING' : 'DRAFT',
                'dealer_quote_snapshot' => $snapshot,
            ];
            $documents = new TradeDocumentOwnedService();
            return $quotation === null ? $documents->createQuotation($payload, $actor, $total)
                : $documents->updateQuotation($payload, $actor, $quotation, $total);
        });
    }

    /** 正式报价及打印按成交单位逐行展示，履约快照仍按基本单位汇总。 */
    public static function displayLines(array $lines): array
    {
        $display = [];
        foreach ($lines as $line) {
            if (!isset($line['order_unit']) && !isset($line['order_lines'])) {
                $display[] = $line;
                continue;
            }
            $parts = $line['order_lines'] ?? [[
                'unit_code' => $line['order_unit'], 'order_quantity' => $line['order_quantity'], 'order_price' => $line['order_price'],
                'unit_factor' => $line['unit_factor'], 'suggested_retail_price' => $line['suggested_retail_price'], 'amount' => $line['amount'],
            ]];
            $clean = array_diff_key($line, array_flip(['order_lines', 'order_unit', 'order_quantity', 'order_price', 'unit_factor']));
            foreach ($parts as $part) {
                $display[] = array_replace($clean, [
                    'base_unit' => $line['unit_code'], 'unit_code' => $part['unit_code'], 'unit_factor' => $part['unit_factor'],
                    'quantity' => $part['order_quantity'], 'price' => $part['order_price'], 'amount' => $part['amount'],
                    'suggested_retail_price' => $part['suggested_retail_price'] ?? null,
                ]);
            }
        }
        return $display;
    }

    /** 从报价快照返回对外展示的单据和商品数据。 */
    public function view(Quotation $quote): array
    {
        $snapshot = $quote->dealer_quote_snapshot;
        $status = $quote->status;
        if ($status === 'ACCEPTED' && $quote->dealer_order_id) {
            $status = 'CONVERTED';
        } elseif ($status === 'PUBLISHED' && $quote->valid_until < date('Y-m-d')) {
            $status = 'EXPIRED';
        }
        return ['status' => $status]
            + $quote->only(['id', 'dealer_store_id', 'quotation_no', 'quote_date', 'valid_until',
                'currency_code', 'total_amount', 'discount_amount', 'other_fee_amount', 'final_amount', 'remark'])
            + array_intersect_key($snapshot, array_flip(['version', 'customer', 'manufacturer', 'channel', 'tax']))
            + ['format' => [
                'id' => $snapshot['template']['id'] ?? 0,
                'company' => $snapshot['template']['company'] ?? $snapshot['manufacturer'],
                'title' => $snapshot['template']['title'] ?? '报价单',
            ]]
            + ['items' => array_map(static fn (array $line): array => array_diff_key(
                $line, array_flip(['price_source', 'price_rule_version', 'price_starts_on', 'price_ends_on'])
            ), self::displayLines($snapshot['lines']))];
    }
}
