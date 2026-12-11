<?php

declare(strict_types=1);

namespace app\merchant\service\sales;

use app\exception\BusinessException;
use app\service\Money;
use Carbon\Carbon;
use app\merchant\model\PayablePayment;
use app\merchant\model\PurchaseOrder;
use app\merchant\model\ReceivablePayment;
use app\merchant\model\SalesOrder;
use app\merchant\model\SalesOrderItem;
use app\merchant\model\DocTemplate;
use app\merchant\model\InventoryOutOrder;
use app\merchant\model\SalesOrderFollowLog;
use app\merchant\model\ShippingOrder;
use app\merchant\model\ShippingOrderItem;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\support\TenantScope;

class SalesOrderDetailService
{
    public function detailPage(int $salesOrderId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $products = $this->salesProductDetailRows($salesOrderId, (string)$order->sales_no);
        $createdByName = SalesOrder::displayName(
            (string)($order->ownerUser?->nickname ?? ''),
            (string)($order->ownerUser?->username ?? ''),
            '管理员'
        );
        $updatedByName = $createdByName;
        $currentStage = SalesOrder::orderStageText(
            (string)($order->sales_status_code ?? ''),
            (string)($order->shipping_status ?? ''),
            (string)($order->payment_status ?? ''),
            (int)$order->purchaseOrders()->count(),
            (int)$order->shippingOrder()->count()
        );

        return [
            'title' => '销售订单详情',
            'layout' => 'sales_order_detail_legacy',
            'page_title' => '销售订单 ' . (string)$order->sales_no,
            'stage_tabs' => $this->detailStageTabs($currentStage),
            'meta_rows' => $this->detailMetaRows($order, $createdByName, $updatedByName, $currentStage),
            'product_summary' => $this->salesOrderDetailProductSummary($products),
            'product_headers' => [
                '编号',
                '产品编号',
                '产品货号',
                '产品名称(英文)',
                '产品图片',
                '单位',
                '规格描述(英文)',
                '海关编码',
                '销售指导价(USD)',
                '单价',
                '数量',
                '总价',
                '包装单位',
                '内装数量',
                '体积(m3)',
                '毛重(kg)',
                '净重(kg)',
                '件数(箱数)',
                '总净重(kg)',
                '总毛重(kg)',
                '总体积(m3)',
                '备注',
            ],
            'product_rows' => $this->salesOrderDetailProductRows($products),
            'detail_tabs' => $this->detailTabs($salesOrderId),
        ];
    }

    public function followLogs(int $salesOrderId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $tenantId = TenantScope::currentTenantId();
        $rows = SalesOrderFollowLog::queryBySalesOrderId($salesOrderId)
            ->leftJoin('users as u', function ($join) use ($tenantId): void {
                $join->on('u.id', '=', 'sales_order_follow_logs.created_by');
                if ($tenantId > 0) {
                    $join->where('u.tenant_id', '=', $tenantId);
                }
            })
            ->limit(200)
            ->get([
                'sales_order_follow_logs.id',
                'sales_order_follow_logs.follow_at',
                'sales_order_follow_logs.content',
                'sales_order_follow_logs.created_at',
                'u.nickname as created_nickname',
                'u.username as created_username',
            ])
            ->toArray();

        return [
            'sales_order' => [
                'id' => (int)$order->id,
                'sales_no' => (string)$order->sales_no,
                'customer_name' => (string)($order->customer?->name_zh ?? ''),
            ],
            'items' => array_map(function (array $row): array {
                return [
                    'id' => (int)($row['id'] ?? 0),
                    'follow_at' => (string)($row['follow_at'] ?? ''),
                    'content' => $this->plainFollowContent((string)($row['content'] ?? '')),
                    'created_by_name' => SalesOrder::displayName(
                        (string)($row['created_nickname'] ?? ''),
                        (string)($row['created_username'] ?? ''),
                        '管理员'
                    ),
                    'created_at' => (string)($row['created_at'] ?? ''),
                ];
            }, $rows),
        ];
    }

    public function createFollowLog(int $salesOrderId, string $followAt, string $content, int $currentUserId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $normalizedContent = $this->normalizeFollowContent($content);
        if ($this->plainFollowContent($normalizedContent) === '') {
            throw new BusinessException('跟踪详情不能为空');
        }

        try {
            $time = trim($followAt) !== '' ? Carbon::parse($followAt) : Carbon::now();
        } catch (\Throwable) {
            throw new BusinessException('跟踪日期格式不正确');
        }

        $now = SalesOrderFollowLog::nowString();
        $log = SalesOrderFollowLog::query()->create(TenantScopeFilter::fill([
            'sales_order_id' => (int)$order->id,
            'follow_at' => $time->toDateString(),
            'follow_method' => '系统记录',
            'content' => $normalizedContent,
            'created_by' => $currentUserId > 0 ? $currentUserId : null,
            'updated_by' => $currentUserId > 0 ? $currentUserId : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]));

        return ['id' => (int)$log->id];
    }

    private function normalizeFollowContent(string $content): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $content));
    }

    private function plainFollowContent(string $content): string
    {
        $plain = strip_tags($content);
        $plain = html_entity_decode($plain, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $plain = str_replace("\xc2\xa0", ' ', $plain);
        return trim(preg_replace('/\s+/u', ' ', $plain) ?? '');
    }

    public function outboundPage(int $salesOrderId): array
    {
        $order = $this->salesOrder($salesOrderId);
        $orderRows = InventoryOutOrder::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();
        $productRows = InventoryOutOrder::queryLegacyItemsBySalesOrderId($salesOrderId)->get()->toArray();

        return [
            'title' => '出库信息',
            'subject' => (string)$order->sales_no,
            'stats' => [
                ['label' => '出库记录', 'value' => (string)count($orderRows) . ' 次'],
                ['label' => '出库状态', 'value' => SalesOrder::shippingStatusText((string)($order->shipping_status ?? ''))],
                ['label' => '销售订单', 'value' => (string)$order->sales_no],
            ],
            'sections' => [
                [
                    'title' => '出库记录',
                    'headers' => ['编号', '出库仓库', '日期', '单据编号', '单据类型'],
                    'rows' => $this->outboundOrderRows($orderRows),
                ],
                [
                    'title' => '产品信息',
                    'headers' => ['产品编号', '货号', '产品名称', '规格', '单位', '本次出库数量'],
                    'rows' => $this->outboundProductRows($productRows),
                ],
            ],
        ];
    }

    public function exportTemplatePage(int $salesOrderId, string $flag): array
    {
        $order = $this->salesOrder($salesOrderId);
        $rows = DocTemplate::queryLegacyExportTemplates()->get()->map(
            function (DocTemplate $template) use ($order, $flag): array {
                $label = trim((string)($template->template_label ?? ''));
                $name = trim((string)($template->template_name ?? ''));
                $exportName = trim((string)($template->template_type ?? ''));
                $type = DocTemplate::legacyTemplateCode($label, $name, $exportName);
                if (!in_array($type, ['QUOTATION', 'PI', 'PACKING'], true)) {
                    return [];
                }
                $typeText = match ($type) {
                    'QUOTATION' => '报价单',
                    'PI' => 'PI',
                    'PACKING' => '装箱单',
                    default => $type,
                };
                $userName = SalesOrder::displayName(
                    (string)($template->uploaded_by_name ?? ''),
                    (string)($template->uploaded_by_username ?? '')
                );
                return [
                    $typeText,
                    $name,
                    $order->sales_no . '_' . strtolower($flag !== '' ? $flag : $type) . '.docx',
                    $userName,
                    '一键导出',
                ];
            }
        )->filter(static fn (array $row): bool => $row !== [])->values()->toArray();

        return [
            'title' => '导出单据信息',
            'subject' => (string)$order->sales_no,
            'sections' => [
                [
                    'title' => '模板列表',
                    'headers' => ['类型', '模板名称', '导出文件命名', '创建人', '操作'],
                    'rows' => $rows,
                ],
            ],
        ];
    }

    private function salesOrder(int $salesOrderId): SalesOrder
    {
        $order = SalesOrder::queryNotDeleted()->find($salesOrderId);
        if ($order === null) {
            throw new BusinessException('销售订单不存在');
        }
        return $order;
    }

    private function rows(array $items, array $keys): array
    {
        if ($items === []) {
            $row = array_fill(0, max(1, count($keys)), '');
            $row[(int)floor(count($row) / 2)] = '暂无数据';
            return [$row];
        }

        return array_map(function (array $item) use ($keys): array {
            $row = [];
            foreach ($keys as $key) {
                $row[] = (string)($item[$key] ?? '');
            }
            return $row;
        }, $items);
    }

    private function detailStageTabs(string $currentStage): array
    {
        $stages = ['已下单', '付预付款', '已排货', '已付尾款', '运输中', '已收货', '已结束'];

        return array_map(static fn (string $label): array => [
            'label' => $label,
            'active' => $label === $currentStage,
        ], $stages);
    }

    private function detailMetaRows(SalesOrder $order, string $createdByName, string $updatedByName, string $currentStage): array
    {
        $finalAmount = SalesOrder::formatMoney($order->final_amount ?? '0');
        $exchangeRate = Money::format($order->exchange_rate ?? '0', 6);
        $exchangeRateText = rtrim(rtrim($exchangeRate, '0'), '.') ?: '0';
        $rmbAmount = SalesOrder::formatMoney(Money::mul($order->final_amount ?? '0', $exchangeRate));

        return [
            ['客户名称', (string)($order->customer?->name_zh ?? ''), '订单状态', $currentStage],
            ['出运状态', SalesOrder::shippingStatusText((string)($order->shipping_status ?? '')), '收款状态', SalesOrder::receiptStatusText((string)($order->receipt_status ?? ''))],
            ['价格条款', (string)($order->trade_term_code ?? ''), '单据日期', $this->formatLegacyDateTime($order->order_date, true)],
            ['交货日期', $this->formatLegacyDateTime($order->delivery_date, true), '币种', SalesOrder::currencyText((string)($order->currency_code ?? ''))],
            ['收汇方式', (string)($order->receipt_method_code ?? ''), '装运港口', (string)($order->loading_port_code ?? '')],
            ['目的港口', (string)($order->destination_port_code ?? ''), '运输方式', (string)($order->transport_method_code ?? '')],
            ['其他费用', SalesOrder::formatMoney($order->other_fee_amount ?? '0'), '优惠金额', SalesOrder::formatMoney($order->discount_amount ?? '0')],
            ['明细总金额', SalesOrder::formatMoney($order->total_amount ?? '0'), '总金额', $finalAmount],
            ['汇率', $exchangeRateText, '总金额(兑人民币)', $rmbAmount],
            ['唛头', (string)($order->maitou ?? ''), '备注', (string)($order->remark ?? '')],
            ['创建人', $createdByName, '更新人', $updatedByName],
            ['更新时间', $this->formatLegacyDateTime($order->updated_at), '', ''],
        ];
    }

    private function salesOrderDetailProductRows(array $rows): array
    {
        $result = [];
        $displayRows = array_reverse(array_values($rows));

        foreach ($displayRows as $index => $row) {
            $result[] = [
                (string)($index + 1),
                (string)($row['product_no'] ?? ''),
                (string)($row['sku_no'] ?? ''),
                (string)($row['name_en'] ?? $row['name_zh'] ?? ''),
                $this->imageCell((string)($row['pic'] ?? ''), (string)($row['product_no'] ?? '')),
                (string)($row['display_unit'] ?? $row['unit_code'] ?? $row['unit_name'] ?? ''),
                (string)($row['spec_en'] ?? $row['spec_zh'] ?? ''),
                (string)($row['hs_code'] ?? ''),
                SalesOrder::formatMoney($row['sales_price'] ?? '0'),
                SalesOrder::formatMoney($row['unit_price'] ?? '0'),
                SalesOrder::formatNumber((float)($row['quantity'] ?? 0)),
                SalesOrder::formatMoney($row['amount'] ?? '0'),
                (string)($row['package_unit_code'] ?? $row['package_unit'] ?? ''),
                $this->fixedDecimal((float)($row['inner_qty'] ?? 0)),
                $this->fixedScale((float)($row['volume_m3'] ?? 0), 6),
                $this->fixedDecimal((float)($row['gross_weight'] ?? 0)),
                $this->fixedDecimal((float)($row['net_weight'] ?? 0)),
                $this->fixedDecimal((float)($row['box_count'] ?? 0)),
                $this->fixedDecimal((float)($row['total_net_weight'] ?? 0)),
                $this->fixedDecimal((float)($row['total_gross_weight'] ?? 0)),
                $this->fixedScale((float)($row['total_volume_m3'] ?? 0), 6),
                (string)($row['remark'] ?? ''),
            ];
        }

        return $result;
    }

    private function salesOrderDetailProductSummary(array $rows): string
    {
        return '【产品合计】总数量：' . number_format($this->sumColumn($rows, 'quantity'), 2, '.', '')
            . ' 总件数(箱数)：' . number_format($this->sumColumn($rows, 'box_count'), 2, '.', '')
            . ' 总体积：' . number_format($this->sumColumn($rows, 'total_volume_m3'), 6, '.', '')
            . ' 总毛重：' . number_format($this->sumColumn($rows, 'total_gross_weight'), 2, '.', '')
            . ' 总净重：' . number_format($this->sumColumn($rows, 'total_net_weight'), 2, '.', '');
    }

    private function detailTabs(int $salesOrderId): array
    {
        return [
            [
                'label' => '跟踪信息',
                'headers' => ['编号', '实际跟踪日期', '跟踪详情', '更新时间', '跟踪人'],
                'rows' => $this->followTabRows($salesOrderId),
                'show_empty_row' => false,
            ],
            [
                'label' => '出库信息',
                'headers' => ['编号', '出库仓库', '日期', '单据编号', '单据类型'],
                'rows' => $this->outboundTabRows($salesOrderId),
                'show_empty_row' => false,
                'hide_when_empty' => true,
            ],
            [
                'label' => '出运信息',
                'blocks' => $this->shippingTabBlocks($salesOrderId),
            ],
            [
                'label' => '采购信息',
                'headers' => ['序号', '采购订单编号', '供应商', '订单状态', '单据日期', '预计交货日期', '备注', '更新人', '更新时间', '操作'],
                'rows' => $this->purchaseTabRows($salesOrderId),
                'show_empty_row' => false,
            ],
            [
                'label' => '财务信息',
                'blocks' => $this->financeTabBlocks($salesOrderId),
            ],
        ];
    }

    private function followTabRows(int $salesOrderId): array
    {
        $rows = SalesOrderFollowLog::queryBySalesOrderId($salesOrderId)
            ->leftJoin('users as u', 'u.id', '=', 'sales_order_follow_logs.created_by')
            ->orderByDesc('sales_order_follow_logs.follow_at')
            ->orderByDesc('sales_order_follow_logs.id')
            ->limit(200)
            ->get([
                'sales_order_follow_logs.follow_at',
                'sales_order_follow_logs.content',
                'sales_order_follow_logs.created_at',
                'u.nickname as created_nickname',
                'u.username as created_username',
            ])
            ->toArray();

        return array_map(function (array $row, int $index): array {
            return [
                (string)($index + 1),
                (string)($row['follow_at'] ?? ''),
                $this->plainFollowContent((string)($row['content'] ?? '')),
                (string)($row['created_at'] ?? ''),
                SalesOrder::displayName((string)($row['created_nickname'] ?? ''), (string)($row['created_username'] ?? ''), '管理员'),
            ];
        }, array_values($rows), array_keys(array_values($rows)));
    }

    private function outboundTabRows(int $salesOrderId): array
    {
        $rows = InventoryOutOrder::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();

        return array_map(function (array $row, int $index): array {
            return [
                (string)($index + 1),
                (string)($row['warehouse_name'] ?? ''),
                (string)($row['out_date'] ?? ''),
                (string)($row['out_no'] ?? ''),
                '销售出库单',
            ];
        }, array_values($rows), array_keys(array_values($rows)));
    }

    private function shippingTabBlocks(int $salesOrderId): array
    {
        $orderRows = ShippingOrder::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();
        $itemRows = ShippingOrder::queryLegacyItemsBySalesOrderId($salesOrderId)->get()->toArray();

        if ($orderRows === []) {
            return [[
                'title' => '出运记录',
                'headers' => ['出运编号', '操作人', '制单时间', '出运状态'],
                'rows' => [],
                'show_empty_row' => false,
                'hide_when_empty' => true,
            ]];
        }

        $latestRow = $orderRows[0];

        return [
            [
                'title' => '出运记录',
                'headers' => ['出运编号', '操作人', '制单时间', '出运状态'],
                'rows' => array_map(function (array $row): array {
                    return [
                        (string)($row['shipping_no'] ?? ''),
                        SalesOrder::displayName(
                            (string)($row['owner_nickname'] ?? ''),
                            (string)($row['owner_username'] ?? ''),
                            '管理员'
                        ),
                        $this->formatLegacyDateTime((string)($row['updated_at'] ?? $row['created_at'] ?? '')),
                        ShippingOrder::shippingOrderStatusText((string)($row['status'] ?? '')),
                    ];
                }, $orderRows),
            ],
            [
                'title' => '产品信息',
                'headers' => ['产品编号', '货号', '产品名称', '单位', '出运数量', '备注'],
                'rows' => array_map(function (array $row): array {
                    return [
                        (string)($row['product_no'] ?? ''),
                        (string)($row['sku_no'] ?? ''),
                        (string)($row['name_zh'] ?? ''),
                        (string)($row['unit_code'] ?? ''),
                        $this->fixedDecimal((float)($row['quantity'] ?? 0)),
                        (string)($row['remark'] ?? ''),
                    ];
                }, $itemRows),
            ],
            [
                'title' => '服务商(货代)信息',
                'headers' => ['服务商名称', '服务商编号', '服务商联系人', '服务商电话', '服务商地址'],
                'rows' => [[
                    (string)($latestRow['service_provider_name'] ?? ''),
                    (string)($latestRow['service_provider_no'] ?? ''),
                    (string)($latestRow['service_provider_contact'] ?? ''),
                    (string)($latestRow['service_provider_phone'] ?? ''),
                    (string)($latestRow['service_provider_address'] ?? ''),
                ]],
            ],
            [
                'title' => '出口公司信息',
                'headers' => ['出口公司名称', '出口公司联系人', '出口公司电话', '出口公司邮箱', '出口公司地址'],
                'rows' => [[
                    (string)($latestRow['export_company'] ?? ''),
                    (string)($latestRow['export_company_contact'] ?? ''),
                    (string)($latestRow['export_company_phone'] ?? ''),
                    (string)($latestRow['export_company_email'] ?? ''),
                    (string)($latestRow['export_company_address'] ?? ''),
                ]],
            ],
            [
                'title' => '收货公司信息',
                'headers' => ['收货公司名称', '收货公司联系人', '收货公司电话', '收货公司邮箱', '收货公司地址'],
                'rows' => [[
                    (string)($latestRow['consignee_company'] ?? ''),
                    (string)($latestRow['consignee_contact'] ?? ''),
                    (string)($latestRow['consignee_phone'] ?? ''),
                    (string)($latestRow['consignee_email'] ?? ''),
                    (string)($latestRow['consignee_address'] ?? ''),
                ]],
            ],
            [
                'title' => '运输基本信息',
                'headers' => ['船名', '航次', '集装箱号', '铅封号', '报关单号', '提单号', '商检日期', '托运日期', '装柜完成日期', '实际装船日期', '运输信息备注'],
                'rows' => [[
                    (string)($latestRow['ship_name'] ?? ''),
                    (string)($latestRow['voyage_no'] ?? ''),
                    (string)($latestRow['container_no'] ?? ''),
                    (string)($latestRow['seal_no'] ?? ''),
                    (string)($latestRow['customs_declaration_no'] ?? ''),
                    (string)($latestRow['bill_of_lading_no'] ?? ''),
                    (string)($latestRow['inspection_date'] ?? ''),
                    (string)($latestRow['consignment_date'] ?? ''),
                    (string)($latestRow['container_loaded_at'] ?? ''),
                    (string)($latestRow['actual_departure_date'] ?? ''),
                    (string)($latestRow['remark'] ?? ''),
                ]],
            ],
        ];
    }

    private function purchaseTabRows(int $salesOrderId): array
    {
        $rows = PurchaseOrder::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();

        return array_map(function (array $row, int $index): array {
            return [
                (string)($index + 1),
                (string)($row['purchase_no'] ?? ''),
                (string)($row['supplier_name'] ?? ''),
                $this->purchaseStatusText((string)($row['purchase_status_code'] ?? '')),
                (string)($row['order_date'] ?? ''),
                (string)($row['expected_delivery_date'] ?? ''),
                (string)($row['remark'] ?? ''),
                SalesOrder::displayName((string)($row['owner_nickname'] ?? ''), (string)($row['owner_username'] ?? ''), '管理员'),
                (string)($row['updated_at'] ?? $row['created_at'] ?? ''),
                [
                    'type' => 'purchase_order',
                    'purchase_order_id' => (int)($row['id'] ?? 0),
                    'label' => '查看',
                ],
            ];
        }, array_values($rows), array_keys(array_values($rows)));
    }

    private function financeTabBlocks(int $salesOrderId): array
    {
        $receipts = ReceivablePayment::queryLegacyBySalesOrderId($salesOrderId)->get()->toArray();
        $payments = PayablePayment::queryLegacySalesBySalesOrderId($salesOrderId)->get()->toArray();
        $purchasePayments = PayablePayment::queryLegacyPurchaseBySalesOrderId($salesOrderId)->get()->toArray();

        $paidRows = array_values(array_filter($payments, static fn (array $row): bool => (int)($row['is_paid'] ?? 0) === 1));
        $unpaidRows = array_values(array_filter($payments, static fn (array $row): bool => (int)($row['is_paid'] ?? 0) !== 1));

        $sumMoneyColumn = static function (array $rows, string $column): string {
            $sum = '0';
            foreach ($rows as $row) {
                $sum = Money::add($sum, $row[$column] ?? '0');
            }
            return $sum;
        };

        $receiptAmount = $sumMoneyColumn($receipts, 'amount');
        $receiptRmbAmount = $this->sumRmbAmount($receipts);
        $paidAmount = $sumMoneyColumn($paidRows, 'amount');
        $purchaseCostAmount = $sumMoneyColumn($purchasePayments, 'amount');
        $unpaidAmount = $sumMoneyColumn($unpaidRows, 'amount');
        $profitAmount = Money::sub(Money::sub($receiptRmbAmount, $paidAmount), $purchaseCostAmount);

        return [
            [
                'title' => '收款信息(已收)',
                'headers' => ['编号', '结算账户', '收款类型', '收款日期', '收款金额', '汇率', '兑人民币金额', '备注', '更新人', '更新时间'],
                'rows' => $this->receiptFinanceRows($receipts),
                'summary' => '合计: ' . $this->legacyFinanceAmount($receiptAmount) . ' ' . $this->legacyFinanceAmount($receiptRmbAmount),
                'show_empty_row' => false,
            ],
            [
                'title' => '付款信息(已付)',
                'headers' => ['编号', '收款方', '账户名', '开户行', '银行账户', '已付', '结算账户', '付款日期', '付款金额', '付款类型', '备注', '更新人', '更新时间'],
                'rows' => $this->paymentFinanceRows($paidRows, true),
                'summary' => '合计: ' . $this->legacyFinanceAmount($paidAmount),
                'show_empty_row' => false,
            ],
            [
                'title' => '付款信息(未付)',
                'headers' => ['编号', '收款方', '账户名', '开户行', '银行账户', '未付', '结算账户', '付款日期', '付款金额', '付款类型', '备注', '更新人', '更新时间'],
                'rows' => $this->paymentFinanceRows($unpaidRows, false),
                'summary' => '合计: ' . $this->legacyFinanceAmount($unpaidAmount),
                'show_empty_row' => false,
            ],
            [
                'type' => 'metric',
                'title' => '采购成本金额',
                'value' => $this->legacyFinanceAmount($purchaseCostAmount),
            ],
            [
                'type' => 'profit',
                'title' => '订单利润(实时)【收款信息(已收) - 付款信息(已付) - 采购成本金额】',
                'value' => '￥' . $this->legacyFinanceAmount($profitAmount),
                'note_label' => '关于订单利润的说明',
            ],
        ];
    }

    private function legacyFinanceAmount(mixed $value): string
    {
        return Money::cmp($value, '0', 2) === 0 ? '0' : SalesOrder::formatMoney($value);
    }

    private function receiptFinanceRows(array $rows): array
    {
        return array_map(function (array $row, int $index): array {
            $exchangeRate = Money::format($row['exchange_rate'] ?? '0', 6);
            $exchangeRateText = rtrim(rtrim($exchangeRate, '0'), '.') ?: '0';
            $amount = $row['amount'] ?? '0';
            $rmbAmount = Money::mul($amount, $exchangeRate, 2);
            $updatedBy = SalesOrder::displayName(
                (string)($row['updated_nickname'] ?? ''),
                (string)($row['updated_username'] ?? ''),
                SalesOrder::displayName((string)($row['created_nickname'] ?? ''), (string)($row['created_username'] ?? ''), '管理员')
            );

            return [
                (string)($index + 1),
                $this->settlementAccountName((string)($row['settlement_ext'] ?? ''), (string)($row['settlement_account_name'] ?? '')),
                $this->receiptTypeText((string)($row['receipt_type_code'] ?? '')),
                (string)($row['payment_date'] ?? ''),
                SalesOrder::formatMoney($amount),
                $exchangeRateText,
                SalesOrder::formatMoney($rmbAmount),
                (string)($row['remark'] ?? ''),
                $updatedBy,
                $this->formatLegacyDateTime((string)($row['updated_at'] ?? $row['created_at'] ?? '')),
            ];
        }, array_values($rows), array_keys(array_values($rows)));
    }

    private function paymentFinanceRows(array $rows, bool $paid): array
    {
        return array_map(function (array $row, int $index) use ($paid): array {
            $updatedBy = SalesOrder::displayName(
                (string)($row['updated_nickname'] ?? ''),
                (string)($row['updated_username'] ?? ''),
                SalesOrder::displayName((string)($row['created_nickname'] ?? ''), (string)($row['created_username'] ?? ''), '管理员')
            );

            return [
                (string)($index + 1),
                trim((string)($row['payee_name'] ?? '')) ?: trim((string)($row['settlement_account_fallback'] ?? '')),
                (string)($row['payee_account_name'] ?? ''),
                (string)($row['payee_bank_name'] ?? ''),
                (string)($row['payee_account_no'] ?? ''),
                $paid ? '是' : '否',
                $this->settlementAccountName((string)($row['settlement_ext'] ?? ''), (string)($row['settlement_account_name'] ?? '')),
                (string)($row['payment_date'] ?? ''),
                SalesOrder::formatMoney($row['amount'] ?? '0'),
                $this->paymentTypeText((string)($row['payment_type_code'] ?? '')),
                (string)($row['remark'] ?? ''),
                $updatedBy,
                $this->formatLegacyDateTime((string)($row['updated_at'] ?? $row['created_at'] ?? '')),
            ];
        }, array_values($rows), array_keys(array_values($rows)));
    }

    private function sumRmbAmount(array $rows): string
    {
        $sum = '0';
        foreach ($rows as $row) {
            $exchangeRate = Money::format($row['exchange_rate'] ?? '0', 6);
            $sum = Money::add($sum, Money::mul($row['amount'] ?? '0', $exchangeRate, 2));
        }

        return $sum;
    }

    private function settlementAccountName(string $ext, string $fallback): string
    {
        $payload = json_decode($ext, true);
        if (!is_array($payload)) {
            return trim($fallback);
        }

        $name = trim((string)($payload['settlement_account_name'] ?? ''));
        return $name !== '' ? $name : trim($fallback);
    }

    private function salesProductDetailRows(int $salesOrderId, string $salesNo = ''): array
    {
        $rows = SalesOrderItem::queryLegacyProductsBySalesOrderId($salesOrderId)->get()->toArray();
        if ($rows === []) {
            return [];
        }

        $salesItemIds = array_values(array_filter(array_map(
            static fn (array $row): int => (int)($row['sales_order_item_id'] ?? 0),
            $rows
        )));
        $shippedMap = ShippingOrderItem::shippedQtyMapBySalesItemIds($salesItemIds);
        $purchasedMap = $this->purchasedQtyMap($salesOrderId);

        foreach ($rows as &$row) {
            $orderQty = (float)($row['quantity'] ?? 0);
            $innerQty = (float)($row['inner_qty'] ?? 0);
            $boxCount = (float)($row['box_count'] ?? 0);
            if ($boxCount <= 0 && $innerQty > 0) {
                $boxCount = round($orderQty / $innerQty, 4);
            }

            $row['box_count'] = $boxCount;
            $row['total_net_weight'] = $this->resolvedMetric((float)($row['total_net_weight'] ?? 0), $boxCount * (float)($row['net_weight'] ?? 0), 4);
            $row['total_gross_weight'] = $this->resolvedMetric((float)($row['total_gross_weight'] ?? 0), $boxCount * (float)($row['gross_weight'] ?? 0), 4);
            $row['total_volume_m3'] = $this->resolvedMetric((float)($row['total_volume_m3'] ?? 0), $boxCount * (float)($row['volume_m3'] ?? 0), 6);
            $row['purchased_qty'] = $this->allocatedPurchasedQty($row, $purchasedMap);
            $row['actual_shipped_qty'] = (float)($shippedMap[(int)($row['sales_order_item_id'] ?? 0)] ?? $row['shipped_qty'] ?? 0);
            $row['display_unit'] = $this->resolvedDisplayUnit($row);
        }
        unset($row);

        return $rows;
    }

    private function imageCell(string $src, string $alt): array
    {
        return [
            'type' => 'image',
            'src' => $src,
            'alt' => $alt !== '' ? $alt : 'product',
        ];
    }

    private function resolvedDisplayUnit(array $row): string
    {
        $unitCode = trim((string)($row['unit_code'] ?? ''));
        if ($unitCode !== '') {
            return $unitCode;
        }

        return trim((string)($row['unit_name'] ?? ''));
    }

    private function outboundOrderRows(array $rows): array
    {
        return array_map(fn (array $row): array => [
            (string)($row['out_no'] ?? ''),
            (string)($row['warehouse_name'] ?? ''),
            (string)($row['out_date'] ?? ''),
            (string)($row['out_no'] ?? ''),
            '销售出库单',
        ], $rows);
    }

    private function outboundProductRows(array $rows): array
    {
        return array_map(fn (array $row): array => [
            (string)($row['product_no'] ?? ''),
            (string)($row['sku_no'] ?? ''),
            (string)($row['name_zh'] ?? ''),
            (string)($row['spec_zh'] ?? ''),
            (string)($row['unit_code'] ?? ''),
            SalesOrder::formatNumber((float)($row['quantity'] ?? 0)),
        ], $rows);
    }

    private function purchasedQtyMap(int $salesOrderId): array
    {
        $rows = PurchaseOrder::queryNotDeleted('po')
            ->join('purchase_order_items as poi', 'poi.purchase_order_id', '=', 'po.id')
            ->where('po.sales_order_id', $salesOrderId)
            ->whereRaw(
                "UPPER(TRIM(COALESCE(po.purchase_status_code, ''))) NOT IN (?, ?) AND TRIM(COALESCE(po.purchase_status_code, '')) <> ?",
                ['FINISHED', 'CLOSED', '已结束']
            )
            ->groupBy('poi.product_id')
            ->selectRaw('poi.product_id, COALESCE(SUM(poi.quantity), 0) as purchased_qty')
            ->get()
            ->toArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int)($row['product_id'] ?? 0)] = (float)($row['purchased_qty'] ?? 0);
        }

        return $map;
    }

    private function allocatedPurchasedQty(array $row, array &$purchasedMap): float
    {
        $productId = (int)($row['product_id'] ?? 0);
        $orderQty = (float)($row['quantity'] ?? 0);
        $purchasedQty = (float)($purchasedMap[$productId] ?? 0);
        $consumedQty = min($orderQty, $purchasedQty);
        $purchasedMap[$productId] = max(0, $purchasedQty - $consumedQty);
        return $consumedQty;
    }

    private function sumColumn(array $rows, string $column): float
    {
        $sum = 0.0;
        foreach ($rows as $row) {
            $sum += (float)($row[$column] ?? 0);
        }
        return $sum;
    }

    private function resolvedMetric(float $currentValue, float $fallbackValue, int $scale): float
    {
        if ($currentValue > 0) {
            return $currentValue;
        }

        return round($fallbackValue, $scale);
    }

    private function fixedDecimal(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private function fixedScale(float $value, int $scale): string
    {
        return number_format($value, $scale, '.', '');
    }

    private function formatLegacyDateTime(mixed $value, bool $appendMidnightForDate = false): string
    {
        $text = trim((string)$value);
        if ($text === '') {
            return '';
        }

        try {
            $date = Carbon::parse($text);
            if ($appendMidnightForDate && !str_contains($text, ':')) {
                $date = $date->startOfDay();
            }
            return $date->format('Y/n/j G:i:s');
        } catch (\Throwable) {
            return $text;
        }
    }

    private function purchaseStatusText(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'ORDERED' => '已下单',
            'DONE', '已结束' => '已结束',
            default => trim($status),
        };
    }

    private function paymentTypeText(string $code): string
    {
        return match (strtoupper(trim($code))) {
            'GOODS' => '货款',
            'PURCHASE' => '采购付款',
            default => trim($code),
        };
    }

    private function receiptTypeText(string $code): string
    {
        return match (strtoupper(trim($code))) {
            'ADVANCE', 'PREPAYMENT' => '预付款',
            'PARTIAL' => '部分收款',
            'BALANCE' => '尾款',
            'REBATE', 'REFUND_TAX' => '退税款',
            'GOODS' => '货款',
            default => trim($code),
        };
    }

}
