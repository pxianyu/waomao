<?php

declare(strict_types=1);

namespace Tests\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class DictionaryLifecycleHttpTest extends HttpTestCase
{
    #[DataProvider('dictionaryScenes')]
    public function testEveryDictionarySceneCreatesUpdatesReadsAndDeletes(
        string $path,
        string $scene,
        string $title,
        bool $hasMeta,
        bool $withAudit,
        array $fields
    ): void {
        [$token, $tenantId] = $this->merchantIdentity();
        $marker = 'HTTP Dict ' . bin2hex(random_bytes(6));
        $itemId = 0;
        $createdValues = [
            'beizhu' => 'created',
            'ename' => 'Created EN',
            'tel' => '86',
            'time' => '+8',
            'sort' => 101,
            'color' => '#123456',
        ];
        $updatedValues = [
            'beizhu' => 'updated',
            'ename' => 'Updated EN',
            'tel' => '0086',
            'time' => '+8.5',
            'sort' => 102,
            'color' => '#654321',
        ];

        try {
            if ($hasMeta) {
                [$status, $meta] = $this->json('GET', $path . '/meta', null, $token);
                self::assertSame(200, $status);
                self::assertSame(0, $meta['code'] ?? null, json_encode($meta, JSON_UNESCAPED_UNICODE));
                self::assertSame($scene, $meta['data']['scene'] ?? null);
                self::assertSame($title, $meta['data']['title'] ?? null);
                self::assertNotEmpty($meta['data']['formFields'] ?? []);
            }

            [$status, $created] = $this->json('POST', $path . '/save', [
                'name' => $marker,
                'beizhu' => $createdValues['beizhu'],
                'ename' => $createdValues['ename'],
                'tel' => $createdValues['tel'],
                'time' => $createdValues['time'],
                'sort' => $createdValues['sort'],
                'sortnumber' => $createdValues['sort'],
                'color' => $createdValues['color'],
            ], $token);
            self::assertSame(200, $status);
            self::assertSame(0, $created['code'] ?? null, json_encode($created, JSON_UNESCAPED_UNICODE));
            self::assertSame($title . '已保存', $created['msg'] ?? null);

            [$status, $listed] = $this->json(
                'GET',
                $path . '?name=' . rawurlencode($marker) . '&limit=100',
                null,
                $token
            );
            self::assertSame(200, $status);
            self::assertSame(0, $listed['code'] ?? null, json_encode($listed, JSON_UNESCAPED_UNICODE));
            $record = $this->recordByName($listed, $marker);
            $itemId = (int)($record['id'] ?? 0);
            self::assertGreaterThan(0, $itemId, json_encode($listed, JSON_UNESCAPED_UNICODE));
            foreach ($fields as $field) {
                self::assertSame($createdValues[$field], $record[$field] ?? null, $field);
            }
            if ($withAudit) {
                self::assertNotSame('', trim((string)($record['create_user'] ?? '')));
                self::assertNotSame('', trim((string)($record['update_user'] ?? '')));
            }

            [$status, $updated] = $this->json('POST', $path . '/save', [
                'id' => $itemId,
                'name' => $marker . ' Updated',
                'beizhu' => $updatedValues['beizhu'],
                'ename' => $updatedValues['ename'],
                'tel' => $updatedValues['tel'],
                'time' => $updatedValues['time'],
                'sort' => $updatedValues['sort'],
                'sortnumber' => $updatedValues['sort'],
                'color' => $updatedValues['color'],
            ], $token);
            self::assertSame(200, $status);
            self::assertSame(0, $updated['code'] ?? null, json_encode($updated, JSON_UNESCAPED_UNICODE));

            [, $readBack] = $this->json(
                'GET',
                $path . '?name=' . rawurlencode($marker . ' Updated') . '&limit=100',
                null,
                $token
            );
            $record = $this->recordByName($readBack, $marker . ' Updated');
            self::assertSame($itemId, (int)($record['id'] ?? 0), json_encode($readBack, JSON_UNESCAPED_UNICODE));
            foreach ($fields as $field) {
                self::assertSame($updatedValues[$field], $record[$field] ?? null, $field);
            }

            [, $blankName] = $this->json('POST', $path . '/save', ['name' => ' '], $token);
            self::assertSame(1, $blankName['code'] ?? null);
            self::assertSame($title . '不能为空', $blankName['msg'] ?? null);

            [, $blankIds] = $this->json('POST', $path . '/delete', ['ids' => ' '], $token);
            self::assertSame(1, $blankIds['code'] ?? null);
            self::assertSame('请选择要删除的' . $title, $blankIds['msg'] ?? null);

            [$status, $deleted] = $this->json('POST', $path . '/delete', ['ids' => (string)$itemId], $token);
            self::assertSame(200, $status);
            self::assertSame(0, $deleted['code'] ?? null, json_encode($deleted, JSON_UNESCAPED_UNICODE));
            self::assertSame($title . '已删除', $deleted['msg'] ?? null);

            [, $afterDelete] = $this->json(
                'GET',
                $path . '?name=' . rawurlencode($marker . ' Updated') . '&limit=100',
                null,
                $token
            );
            self::assertSame([], $this->recordByName($afterDelete, $marker . ' Updated'));

            [, $deletedAgain] = $this->json('POST', $path . '/delete', ['ids' => (string)$itemId], $token);
            self::assertSame(0, $deletedAgain['code'] ?? null);
        } finally {
            if ($tenantId > 0) {
                Db::table('dict_items')
                    ->where('tenant_id', $tenantId)
                    ->where('item_label', 'like', $marker . '%')
                    ->delete();
            }
        }
    }

    #[DataProvider('customerValidationCases')]
    public function testCustomerDictionarySpecificValidation(string $path, array $body, string $message): void
    {
        [$token] = $this->merchantIdentity();
        [$status, $response] = $this->json('POST', $path . '/save', $body, $token);

        self::assertSame(200, $status);
        self::assertSame(1, $response['code'] ?? null);
        self::assertSame($message, $response['msg'] ?? null);
    }

    public function testDictionaryUpdatesCannotReuseAnotherTenantItemId(): void
    {
        [$token, $tenantId] = $this->merchantIdentity();
        $otherTenantId = (int)Db::table('waimao_tenants')
            ->where('id', '<>', $tenantId)
            ->where('status', 1)
            ->orderBy('id')
            ->value('id');
        self::assertGreaterThan(0, $otherTenantId);

        $createdTypeIds = [];
        $foreignItemIds = [];
        $marker = 'HTTP Foreign Dict ' . bin2hex(random_bytes(5));
        $cases = [
            ['/api/customer/dicts/source', 'CUSTOMER_SOURCE', '客户来源'],
            ['/api/masterdata/dicts/loading-port', 'LOADING_PORT', '装运港口'],
        ];

        try {
            foreach ($cases as $index => [$path, $dictCode, $dictName]) {
                $typeId = (int)Db::table('dict_types')
                    ->where('tenant_id', $otherTenantId)
                    ->where('dict_code', $dictCode)
                    ->value('id');
                if ($typeId <= 0) {
                    $typeId = (int)Db::table('dict_types')->insertGetId([
                        'tenant_id' => $otherTenantId,
                        'dict_code' => $dictCode,
                        'dict_name' => $dictName,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                    $createdTypeIds[] = $typeId;
                }

                $foreignLabel = $marker . ' ' . $index;
                $foreignItemId = (int)Db::table('dict_items')->insertGetId([
                    'tenant_id' => $otherTenantId,
                    'dict_type_id' => $typeId,
                    'item_label' => $foreignLabel,
                    'item_value' => 'FOREIGN_' . bin2hex(random_bytes(4)),
                    'item_color' => '',
                    'sort' => 100,
                    'status' => 1,
                    'ext' => '{}',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $foreignItemIds[] = $foreignItemId;

                [$status, $response] = $this->json('POST', $path . '/save', [
                    'id' => $foreignItemId,
                    'name' => $foreignLabel . ' Attempted',
                    'ename' => 'Attempted EN',
                    'beizhu' => 'attempted',
                ], $token);
                self::assertSame(200, $status);
                self::assertSame(1, $response['code'] ?? null, json_encode($response, JSON_UNESCAPED_UNICODE));
                self::assertSame('字典项不存在或无权限', $response['msg'] ?? null);
                self::assertSame(
                    $foreignLabel,
                    Db::table('dict_items')->where('id', $foreignItemId)->value('item_label')
                );
                self::assertFalse(Db::table('dict_items')
                    ->where('tenant_id', $tenantId)
                    ->where('item_label', $foreignLabel . ' Attempted')
                    ->exists());

                [, $deleteResponse] = $this->json(
                    'POST',
                    $path . '/delete',
                    ['ids' => (string)$foreignItemId],
                    $token
                );
                self::assertArrayHasKey('code', $deleteResponse);
                self::assertSame(1, (int)Db::table('dict_items')->where('id', $foreignItemId)->value('status'));
            }
        } finally {
            Db::table('dict_items')->whereIn('id', $foreignItemIds)->delete();
            Db::table('dict_items')
                ->where('tenant_id', $tenantId)
                ->where('item_label', 'like', $marker . '%')
                ->delete();
            if ($createdTypeIds !== []) {
                Db::table('dict_types')->whereIn('id', $createdTypeIds)->delete();
            }
        }
    }

    public function testAllCustomerDictionaryReferencesBlockDeletion(): void
    {
        [$token, $tenantId] = $this->merchantIdentity();
        $marker = 'CR' . bin2hex(random_bytes(4));
        $items = [];
        $customerId = 0;
        $followLogId = 0;

        try {
            foreach ([
                'source' => ['/api/customer/dicts/source', 'SRC'],
                'progress' => ['/api/customer/dicts/progress', 'PRO'],
                'follow-method' => ['/api/customer/dicts/follow-method', 'FOL'],
                'country' => ['/api/customer/dicts/country', 'COU'],
            ] as $key => [$path, $suffix]) {
                $items[$key] = $this->createDictionaryItem($token, $tenantId, $path, $marker . $suffix);
            }

            $customerId = (int)Db::table('customers')->insertGetId([
                'tenant_id' => $tenantId,
                'customer_no' => 'REF-' . bin2hex(random_bytes(4)),
                'name_zh' => $marker,
                'source_code' => $items['source']['value'],
                'follow_status_code' => $items['progress']['value'],
                'country_code' => $items['country']['value'],
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $followLogId = (int)Db::table('customer_follow_logs')->insertGetId([
                'tenant_id' => $tenantId,
                'customer_id' => $customerId,
                'follow_method_code' => $items['follow-method']['value'],
                'content' => $marker,
                'follow_at' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            foreach ([
                'source' => '客户来源已被客户引用，不能删除',
                'progress' => '跟进进度已被客户引用，不能删除',
                'follow-method' => '跟踪方式已被跟进记录引用，不能删除',
                'country' => '国家已被客户引用，不能删除',
            ] as $key => $message) {
                [, $blocked] = $this->json(
                    'POST',
                    '/api/customer/dicts/' . $key . '/delete',
                    ['ids' => (string)$items[$key]['id']],
                    $token
                );
                self::assertSame(1, $blocked['code'] ?? null);
                self::assertSame($message, $blocked['msg'] ?? null);
                self::assertSame(
                    1,
                    (int)Db::table('dict_items')->where('id', $items[$key]['id'])->value('status')
                );
            }

            Db::table('customer_follow_logs')->where('id', $followLogId)->delete();
            $followLogId = 0;
            Db::table('customers')->where('id', $customerId)->delete();
            $customerId = 0;

            foreach ($items as $key => $item) {
                [, $deleted] = $this->json(
                    'POST',
                    '/api/customer/dicts/' . $key . '/delete',
                    ['ids' => (string)$item['id']],
                    $token
                );
                self::assertSame(0, $deleted['code'] ?? null, json_encode($deleted, JSON_UNESCAPED_UNICODE));
            }
        } finally {
            if ($followLogId > 0) {
                Db::table('customer_follow_logs')->where('id', $followLogId)->delete();
            }
            if ($customerId > 0) {
                Db::table('customers')->where('id', $customerId)->delete();
            }
            if ($items !== []) {
                Db::table('dict_items')->whereIn('id', array_column($items, 'id'))->delete();
            }
        }
    }

    public function testAllMasterDataReferencesBlockDeletion(): void
    {
        [$token, $tenantId] = $this->merchantIdentity();
        $marker = 'MR' . bin2hex(random_bytes(4));
        $items = [];
        $fixtures = [];

        try {
            foreach ([
                'loading-port' => 'LP',
                'destination-port' => 'DP',
                'receipt-method' => 'RM',
                'trade-term' => 'TT',
                'currency' => 'CUR',
                'payment-type' => 'PAY',
                'receipt-type' => 'REC',
                'transport-mode' => 'TRN',
            ] as $key => $suffix) {
                $items[$key] = $this->createDictionaryItem(
                    $token,
                    $tenantId,
                    '/api/masterdata/dicts/' . $key,
                    $marker . $suffix
                );
            }

            $fixtures['customers'] = (int)Db::table('customers')->insertGetId([
                'tenant_id' => $tenantId,
                'customer_no' => 'MREF-' . bin2hex(random_bytes(4)),
                'name_zh' => $marker,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $fixtures['quotations'] = (int)Db::table('quotations')->insertGetId([
                'tenant_id' => $tenantId,
                'quotation_no' => 'QREF-' . bin2hex(random_bytes(4)),
                'customer_id' => $fixtures['customers'],
                'quote_date' => date('Y-m-d'),
                'currency_code' => $items['currency']['value'],
                'trade_term_code' => $items['trade-term']['value'],
                'receipt_method_code' => $items['receipt-method']['value'],
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $fixtures['sales_orders'] = (int)Db::table('sales_orders')->insertGetId([
                'tenant_id' => $tenantId,
                'sales_no' => 'SREF-' . bin2hex(random_bytes(4)),
                'customer_id' => $fixtures['customers'],
                'order_date' => date('Y-m-d'),
                'currency_code' => 'UNRELATED',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $fixtures['shipping_orders'] = (int)Db::table('shipping_orders')->insertGetId([
                'tenant_id' => $tenantId,
                'shipping_no' => 'SHREF-' . bin2hex(random_bytes(4)),
                'sales_order_id' => $fixtures['sales_orders'],
                'loading_port_code' => $items['loading-port']['value'],
                'destination_port_code' => $items['destination-port']['value'],
                'transport_mode_code' => $items['transport-mode']['value'],
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $fixtures['payables'] = (int)Db::table('payables')->insertGetId([
                'tenant_id' => $tenantId,
                'payable_no' => 'PREF-' . bin2hex(random_bytes(4)),
                'source_type' => 'test',
                'source_id' => 0,
                'currency_code' => 'UNRELATED',
                'total_amount' => '1.0000',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $fixtures['payable_payments'] = (int)Db::table('payable_payments')->insertGetId([
                'tenant_id' => $tenantId,
                'payable_id' => $fixtures['payables'],
                'payment_type_code' => $items['payment-type']['value'],
                'amount' => '1.0000',
                'payment_date' => date('Y-m-d'),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $fixtures['receivables'] = (int)Db::table('receivables')->insertGetId([
                'tenant_id' => $tenantId,
                'receivable_no' => 'RREF-' . bin2hex(random_bytes(4)),
                'source_type' => 'test',
                'source_id' => 0,
                'customer_id' => $fixtures['customers'],
                'currency_code' => 'UNRELATED',
                'total_amount' => '1.0000',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $fixtures['receivable_payments'] = (int)Db::table('receivable_payments')->insertGetId([
                'tenant_id' => $tenantId,
                'receivable_id' => $fixtures['receivables'],
                'receipt_type_code' => $items['receipt-type']['value'],
                'amount' => '1.0000',
                'payment_date' => date('Y-m-d'),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            foreach ([
                'currency' => '币种已被结算账户、报价单或销售订单引用，不能删除',
                'loading-port' => '装运港口已被报价单、销售订单或出运单引用，不能删除',
                'destination-port' => '目的港口已被报价单、销售订单或出运单引用，不能删除',
                'receipt-method' => '收汇方式已被报价单或销售订单引用，不能删除',
                'trade-term' => '价格条款已被报价单或销售订单引用，不能删除',
                'payment-type' => '付款类型已被销售付款记录引用，不能删除',
                'receipt-type' => '收款类型已被销售收款记录引用，不能删除',
                'transport-mode' => '运输方式已被销售订单或出运单引用，不能删除',
            ] as $key => $message) {
                [, $blocked] = $this->json(
                    'POST',
                    '/api/masterdata/dicts/' . $key . '/delete',
                    ['ids' => (string)$items[$key]['id']],
                    $token
                );
                self::assertSame(1, $blocked['code'] ?? null);
                self::assertSame($message, $blocked['msg'] ?? null);
                self::assertSame(
                    1,
                    (int)Db::table('dict_items')->where('id', $items[$key]['id'])->value('status')
                );
            }

            foreach ([
                'receivable_payments',
                'receivables',
                'payable_payments',
                'payables',
                'shipping_orders',
                'sales_orders',
                'quotations',
                'customers',
            ] as $table) {
                Db::table($table)->where('id', $fixtures[$table])->delete();
                unset($fixtures[$table]);
            }

            foreach ($items as $key => $item) {
                [, $deleted] = $this->json(
                    'POST',
                    '/api/masterdata/dicts/' . $key . '/delete',
                    ['ids' => (string)$item['id']],
                    $token
                );
                self::assertSame(0, $deleted['code'] ?? null, json_encode($deleted, JSON_UNESCAPED_UNICODE));
            }
        } finally {
            foreach ([
                'receivable_payments',
                'receivables',
                'payable_payments',
                'payables',
                'shipping_orders',
                'sales_orders',
                'quotations',
                'customers',
            ] as $table) {
                if (isset($fixtures[$table])) {
                    Db::table($table)->where('id', $fixtures[$table])->delete();
                }
            }
            if ($items !== []) {
                Db::table('dict_items')->whereIn('id', array_column($items, 'id'))->delete();
            }
        }
    }

    public function merchantIdentity(): array
    {
        [, $login] = $this->json('POST', '/api/auth/login', [
            'username' => 'admin',
            'password' => '111111',
        ]);
        $token = (string)($login['data']['accessToken'] ?? '');
        $tenantId = (int)($login['data']['user']['tenantId'] ?? 0);
        self::assertSame(0, $login['code'] ?? null, json_encode($login, JSON_UNESCAPED_UNICODE));
        self::assertNotSame('', $token);
        self::assertGreaterThan(0, $tenantId);
        TestEnvironment::bootWebman();

        return [$token, $tenantId];
    }

    public function recordByName(array $payload, string $name): array
    {
        foreach ((array)($payload['data']['records'] ?? []) as $record) {
            if (($record['name'] ?? null) === $name) {
                return $record;
            }
        }
        return [];
    }

    public function createDictionaryItem(string $token, int $tenantId, string $path, string $name): array
    {
        [, $created] = $this->json('POST', $path . '/save', [
            'name' => $name,
            'beizhu' => 'reference test',
            'ename' => 'Reference EN',
            'tel' => '86',
            'time' => '+8',
            'sort' => 200,
            'sortnumber' => 200,
            'color' => '#123456',
        ], $token);
        self::assertSame(0, $created['code'] ?? null, json_encode($created, JSON_UNESCAPED_UNICODE));

        $row = Db::table('dict_items')
            ->where('tenant_id', $tenantId)
            ->where('item_label', $name)
            ->orderByDesc('id')
            ->first(['id', 'item_value']);
        self::assertNotNull($row);

        return ['id' => (int)$row->id, 'value' => (string)$row->item_value];
    }

    public static function customerValidationCases(): iterable
    {
        yield 'progress sort too small' => [
            '/api/customer/dicts/progress',
            ['name' => 'Invalid progress', 'sort' => 0, 'color' => '#123456'],
            '顺序必须是 1-999 的整数',
        ];
        yield 'progress color malformed' => [
            '/api/customer/dicts/progress',
            ['name' => 'Invalid progress', 'sort' => 1, 'color' => 'red'],
            '颜色标识必须是 #RRGGBB 格式',
        ];
        yield 'country missing english name' => [
            '/api/customer/dicts/country',
            ['name' => 'Invalid country', 'tel' => '86', 'time' => '+8'],
            '英文名称不能为空',
        ];
        yield 'country phone code malformed' => [
            '/api/customer/dicts/country',
            ['name' => 'Invalid country', 'ename' => 'Invalid', 'tel' => '+86', 'time' => '+8'],
            '区号需要输入正确的数字',
        ];
        yield 'country timezone malformed' => [
            '/api/customer/dicts/country',
            ['name' => 'Invalid country', 'ename' => 'Invalid', 'tel' => '86', 'time' => 'UTC+8'],
            '时差需要输入正确的数字',
        ];
    }

    public static function dictionaryScenes(): iterable
    {
        yield 'customer source' => [
            '/api/customer/dicts/source',
            'custom_laiyuan',
            '客户来源',
            false,
            true,
            ['beizhu'],
        ];
        yield 'customer progress' => [
            '/api/customer/dicts/progress',
            'custom_jindu',
            '跟进进度',
            false,
            true,
            ['beizhu', 'sort', 'color'],
        ];
        yield 'customer follow method' => [
            '/api/customer/dicts/follow-method',
            'custom_genzongfangshi',
            '跟踪方式',
            false,
            true,
            ['beizhu'],
        ];
        yield 'customer country' => [
            '/api/customer/dicts/country',
            'country',
            '国家设置',
            false,
            false,
            ['beizhu', 'ename', 'tel', 'time'],
        ];

        foreach ([
            'loading-port' => ['yw_zbase_zhuangyungangkou', '装运港口', ['beizhu', 'ename']],
            'destination-port' => ['yw_zbase_mudigangkou', '目的港口', ['beizhu', 'ename']],
            'receipt-method' => ['yw_zbase_shouhuifangshi', '收汇方式', ['beizhu']],
            'trade-term' => ['yw_zbase_jiagetiaokuan', '价格条款', ['beizhu']],
            'currency' => ['yw_zbase_bizhong', '币种', ['beizhu', 'ename']],
            'sales-status' => ['yw_xiaoshoudingdan_flg', '销售订单状态', ['beizhu', 'sort', 'color']],
            'purchase-status' => ['yw_caigoudingdan_flg', '采购订单状态', ['beizhu', 'sort', 'color']],
            'outbound-status' => ['kc_chuku_flg', '出库单状态', ['beizhu', 'sort', 'color']],
            'inventory-audit-status' => ['kc_pandian_flg', '盘点单状态', ['beizhu', 'sort', 'color']],
            'payment-type' => ['yw_zbase_fukuan_type', '付款类型', ['beizhu']],
            'receipt-type' => ['yw_zbase_shoukuan_type', '收款类型', ['beizhu']],
            'transport-mode' => ['yw_zbase_yunshufangshi', '运输方式', ['beizhu']],
        ] as $path => [$scene, $title, $fields]) {
            yield 'master ' . $path => [
                '/api/masterdata/dicts/' . $path,
                $scene,
                $title,
                true,
                true,
                $fields,
            ];
        }
    }
}
