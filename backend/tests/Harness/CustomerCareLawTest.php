<?php

declare(strict_types=1);

namespace Tests\Harness;

use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class CustomerCareLawTest extends HttpTestCase
{
    public function testCustomerCareSchedulesOneReminderAndPreventsStaleWrites(): void
    {
        TestEnvironment::bootWebman();
        $path = '/api/customers/care';
        [, $login] = $this->json('POST', '/api/auth/login', ['username' => 'admin', 'password' => '111111']);
        $token = $login['data']['accessToken'];
        $tenant = Db::table('waimao_tenants')->where('code', 'admin')->value('id');
        $marker = 'care-' . bin2hex(random_bytes(8));
        $owner = Db::table('users')->where(['tenant_id' => $tenant, 'username' => 'admin'])->value('id');
        $scope = ['tenant_id' => $tenant, 'owner_user_id' => $owner];
        $warehouse = Db::table('warehouses')->where(['tenant_id' => $tenant, 'warehouse_no' => 'WH'])->value('id');
        $ids = [];
        foreach ([[[31,100],[1,80],[0,70]], [[36,100]], [[100,100],[1,50]], [[100,100]]] as $index => $history) {
            $customer = Db::table('customers')->insertGetId($scope + ['name_zh' => $marker . $index, 'customer_no' => $marker . $index]);
            $ids[] = $customer;
            foreach ($history as [$days, $amount]) {
                $time = date('Y-m-d', strtotime("-$days days"));
                $order = Db::table('sales_orders')->insertGetId($scope + [
                    'customer_id' => $customer, 'sales_no' => bin2hex(random_bytes(16)), 'order_date' => $time,
                    'dealer_store_id' => 0, 'currency_code' => 'CNY', 'sales_status_code' => 'DEALER_COMPLETED',
                ]);
                foreach ([$amount / 2, $amount / 2] as $part) {
                    Db::table('dealer_shipments')->insert([
                        'tenant_id' => $tenant, 'order_id' => $order, 'accounting_store_id' => 0,
                        'warehouse_id' => $warehouse, 'operator_id' => $owner, 'request_id' => bin2hex(random_bytes(12)),
                        'items' => '[]', 'carrier' => '', 'tracking_no' => '', 'amount' => $part, 'created_at' => $time . ' 00:00:00',
                    ]);
                }
            }
        }
        $query = $path . '?keyword=' . $marker;
        [, $data] = $this->json('GET', $query, null, $token);
        self::assertSame(0, $data['code'], $data['msg']);
        $metrics = $data['data']['metrics'];
        self::assertSame([0, 2], $metrics['churn']);
        self::assertNull($metrics['maintenance_return']);
        self::assertSame([1, 2], $metrics['retention']);
        self::assertSame([1, 2], $metrics['repeat']);
        self::assertSame([1, 2], $metrics['activation']);
        self::assertEquals(0, $metrics['growth']);
        [, $other] = $this->json('POST', '/api/auth/login', ['username' => 'harness_foreign', 'password' => 'HarnessTenant123']);
        $foreign = $other['data']['accessToken'];
        [, $foreignData] = $this->json('GET', $query, null, $foreign);
        self::assertSame(0, $foreignData['data']['total']);
        $item = array_column($data['data']['items'], null, 'id')[$ids[0]];
        $id = $item['id'];
        $plan = ['customer_id' => $id, 'version' => $item['version'], 'tier' => '核心客户', 'cycle' => 30, 'lead' => 5,
            'interval' => 7, 'purpose' => '首次交付', 'method' => '电话', 'situation' => '交付完成', 'need' => '补货',
            'solution' => '按周补货', 'result' => '同意', 'next_date' => date('Y-m-d', strtotime('+7 days')), 'next_action' => '确认库存',
            'minutes' => 30, 'cost' => '15.20', 'share' => '35', 'profit' => '1000', 'source' => '客户确认', 'risk' => '交期变化'];
        foreach ([['attributed_profit' => '40'], ['share' => 101], ['source' => ''], ['lead' => 30], ['next_date' => '2026-02-31'], ['result' => '']] as $invalid) {
            [, $error] = $this->json('POST', $path, $invalid + $plan, $token);
            self::assertSame(422, $error['code'], $error['msg']);
        }
        [, $denied] = $this->json('POST', $path, $plan, $foreign);
        self::assertSame(403, $denied['code']);
        self::assertSame(401, $this->json('GET', $path)[0]);
        [, $platform] = $this->json('POST', '/api/auth/login', ['username' => 'platform_admin', 'password' => 'Platform@123456']);
        self::assertSame(403, $this->json('GET', $path, null, $platform['data']['accessToken'])[0]);
        [, $role] = $this->json('POST', '/api/system/roles/save', [
            'roleName' => $marker, 'roleCode' => str_replace('-', '_', $marker), 'dataScope' => 'SELF', 'enabled' => true,
        ], $token);
        self::assertSame(0, $role['code'], $role['msg']);
        $roleId = $role['data']['roleId'];
        [, $grants] = $this->json('POST', '/api/system/roles/permissions/save', [
            'roleId' => $roleId, 'permissions' => ['waimao.page.custom_list.view', 'waimao.page.custom_list.update'],
        ], $token);
        self::assertSame(0, $grants['code'], $grants['msg']);
        [, $rolePreview] = $this->json('GET', '/api/system/roles/permissions?roleId=' . $roleId, null, $token);
        $pages = array_merge(...array_column($rolePreview['data']['preview'], 'children'));
        self::assertContains('DmsDealers', array_column($pages, 'name'));
        self::assertNotContains('DmsOrders', array_column($pages, 'name'));
        $credentials = ['username' => 'care_' . bin2hex(random_bytes(6)), 'password' => 'Test@' . bin2hex(random_bytes(6))];
        [, $staff] = $this->json('POST', '/api/system/users/save', $credentials + [
            'name' => '维护测试', 'juese_id' => $roleId, 'enabled' => true,
        ], $token);
        self::assertSame(0, $staff['code'], $staff['msg']);
        $agent = $staff['data']['id'];
        Db::table('customers')->where(['tenant_id' => $tenant, 'id' => $ids[3]])->update(['owner_user_id' => $agent]);
        [, $login] = $this->json('POST', '/api/auth/login', $credentials);
        $self = $login['data']['accessToken'];
        [, $mine] = $this->json('GET', $query, null, $self);
        self::assertSame(0, $mine['code'], $mine['msg']);
        self::assertSame([$ids[3]], array_column($mine['data']['items'], 'id'));
        self::assertNull($mine['data']['items'][0]['amount']);
        self::assertArrayNotHasKey('repeat', $mine['data']['metrics']);
        [, $forbidden] = $this->json('POST', $path, $plan, $self);
        self::assertSame(403, $forbidden['code']);
        [, $permitted] = $this->json('POST', $path, ['customer_id' => $ids[3]] + $plan, $self);
        self::assertSame(0, $permitted['code'], $permitted['msg']);
        $plan['attributed_profit'] = '60.80';
        $plan['attribution_source'] = '复购单核算记录';
        [, $saved] = $this->json('POST', $path, $plan, $token);
        self::assertSame(0, $saved['code'], $saved['msg']);
        [, $stale] = $this->json('POST', $path, $plan, $token);
        self::assertSame(409, $stale['code']);
        [, $data] = $this->json('GET', $query . '&focus=risk', null, $token);
        self::assertSame(0, $data['code'], $data['msg']);
        $row = array_column($data['data']['items'], null, 'id')[$id];
        self::assertSame(['profit' => '60.80', 'ratio' => '2.0000'], $data['data']['metrics']['maintenance_return']);
        self::assertSame([2, 4], $data['data']['metrics']['coverage']);
        self::assertSame([0, 2], $data['data']['metrics']['handling']);
        self::assertSame('35', $row['plan']['share']);
        self::assertContains('交期变化', $row['signals']);
        self::assertSame('984.80', $row['ltv']);
        $plan['version'] = $row['version'];
        [, $again] = $this->json('POST', $path, ['risk' => '', 'next_action' => '确认交付'] + $plan, $token);
        self::assertSame(0, $again['code'], $again['msg']);
        $pending = Db::table('customer_reminders')->where(['customer_id' => $id, 'tenant_id' => $tenant, 'status' => 0]);
        self::assertSame(['确认交付'], $pending->pluck('content')->all());
        $latest = Db::table('customer_follow_logs')->where(['tenant_id' => $tenant, 'customer_id' => $id])->max('id');
        [, $deleted] = $this->json('POST', '/api/customers/follow-records/delete', ['ids' => [$latest]], $token);
        self::assertSame(0, $deleted['code'], $deleted['msg']);
        self::assertSame(['确认库存'], $pending->pluck('content')->all());
        $defer = ['previous_action' => '延期', 'next_date' => date('Y-m-d', strtotime('+10 days')),
            'next_action' => '延后确认库存'] + $plan;
        self::assertSame(0, $this->json('POST', $path, $defer, $token)[1]['code']);
        self::assertSame(['延后确认库存'], $pending->pluck('content')->all());
        self::assertSame(409, $this->json('POST', $path, $defer, $token)[1]['code']);
        $deferred = Db::table('customer_follow_logs')->where(['tenant_id' => $tenant, 'customer_id' => $id])->max('id');
        self::assertSame(0, $this->json('POST', '/api/customers/follow-records/delete', ['ids' => [$deferred]], $token)[1]['code']);
        self::assertSame(['确认库存'], $pending->pluck('content')->all());
        $pause = ['previous_action' => '取消', 'tier' => '按需维护', 'next_date' => '', 'next_action' => '',
            'interval' => 0, 'quick' => true, 'need' => '', 'solution' => '', 'risk_state' => '已恢复'] + $plan;
        self::assertSame(422, $this->json('POST', $path, ['previous_action' => '延期'] + $pause, $token)[1]['code']);
        [, $pausedResult] = $this->json('POST', $path, $pause, $token);
        self::assertSame(0, $pausedResult['code']);
        self::assertSame('已记录跟进', $pausedResult['msg']);
        self::assertSame(0, $pending->count());
        self::assertSame(409, $this->json('POST', $path, $pause, $token)[1]['code']);
        $pausedReport = $this->json('GET', $query, null, $token)[1]['data'];
        self::assertSame([1, 2], $pausedReport['metrics']['recovery']);
        $paused = array_column($pausedReport['items'], null, 'id')[$id];
        self::assertNotContains('交期变化', $paused['signals']);
        self::assertNotContains('', $paused['tasks']);
        self::assertSame('', $paused['plan']['next_date']);
        self::assertSame(0, $this->json('POST', '/api/customers/follow-records/delete', ['ids' => [$paused['version']]], $token)[1]['code']);
        self::assertSame(['确认库存'], $pending->pluck('content')->all());

        $orderScope = ['tenant_id' => $tenant, 'customer_id' => $ids[3]];
        $pendingOrder = Db::table('sales_orders')->insertGetId($orderScope + [
            'owner_user_id' => $agent, 'sales_no' => bin2hex(random_bytes(16)), 'order_date' => date('Y-m-d'),
            'dealer_store_id' => 0, 'currency_code' => 'CNY', 'sales_status_code' => 'DEALER_PENDING',
        ]);
        $transfer = ['ids' => (string)$ids[3], 'owner_user_id' => $owner, 'previous_owner_id' => $agent,
            'follow_orders' => true, 'reason' => '人员交接'];
        $route = '/api/customers/batch/owner';
        self::assertSame(403, $this->json('POST', $route, $transfer, $self)[1]['code']);
        [, $moved] = $this->json('POST', $route, $transfer, $token);
        self::assertSame(0, $moved['code'], $moved['msg']);
        self::assertSame(409, $this->json('POST', $route, $transfer, $token)[1]['code']);
        self::assertSame($agent, Db::table('sales_orders')->where($orderScope)->where('id', $pendingOrder)->value('owner_user_id'));
        $tasks = Db::table('work_tasks')->where(['tenant_id' => $tenant, 'assign_user_id' => $owner])
            ->where('content', 'like', '客户 #' . $ids[3] . ' %');
        self::assertSame(1, $tasks->count());
        self::assertSame('TODO', $tasks->value('status'));
        [, $unfinished] = $this->json('GET', '/api/workbench/tasks?sfwc=open&assign_user_id=' . $owner
            . '&rwnr=' . urlencode('客户 #' . $ids[3] . ' '), null, $token);
        self::assertSame(0, $unfinished['code']);
        self::assertNotEmpty($unfinished['data']['records']);
        self::assertSame($owner, $unfinished['data']['records'][0]['assign_user_id']);
        $staffForm = ['id' => $agent, 'username' => $credentials['username'], 'name' => '维护测试', 'juese_id' => $roleId];
        $sessions = Db::table('waimao_user_tokens')->where(['tenant_id' => $tenant, 'user_id' => $agent]);
        self::assertSame(0, $this->json('POST', '/api/auth/login', $credentials)[1]['code']);
        self::assertGreaterThanOrEqual(2, (clone $sessions)->whereNull('revoked_at')->count());
        foreach ([false, true] as $enabled) {
            self::assertSame(0, $this->json('POST', '/api/system/users/save', $staffForm + ['enabled' => $enabled], $token)[1]['code']);
            self::assertFalse((clone $sessions)->whereNull('revoked_at')->exists());
        }
        self::assertSame(0, $this->json('POST', '/api/auth/login', $credentials)[1]['code']);
        self::assertSame(1, (clone $sessions)->whereNull('revoked_at')->count());
        self::assertSame(0, $this->json('POST', '/api/system/users/delete', ['ids' => [$agent]], $token)[1]['code']);
        self::assertFalse((clone $sessions)->whereNull('revoked_at')->exists());
        self::assertGreaterThanOrEqual(3, $sessions->count());

        $boundary = Db::table('dealer_shipments')->where('tenant_id', $tenant)->whereIn('order_id',
            Db::table('sales_orders')->where(['tenant_id' => $tenant, 'customer_id' => $ids[1]])->select('id'));
        foreach ([59 => 0, 60 => 1] as $age => $expected) {
            $boundary->update(['created_at' => date('Y-m-d', strtotime("-$age days"))]);
            $period = $this->json('GET', $query, null, $token)[1]['data']['metrics'];
            self::assertSame([$expected, 2], $period['churn']);
        }
        $logs = Db::table('customer_follow_logs')->where(['tenant_id' => $tenant, 'customer_id' => $ids[3]]);
        $original = $logs->max('id');
        $logs->update(['care_plan->next_date' => date('Y-m-d')]);
        $complete = ['customer_id' => $ids[3], 'version' => $original, 'previous_action' => '完成'] + $pause;
        self::assertSame(0, $this->json('POST', $path, $complete, $token)[1]['code']);
        $completed = $logs->max('id');
        $metrics = $this->json('GET', $query, null, $token)[1]['data']['metrics'];
        self::assertSame([1, 1], $metrics['completion']);
        self::assertSame([1, 1], $metrics['timely']);
        $logs->where('id', $completed)->update(['care_plan' => Db::raw("JSON_REMOVE(care_plan, '$.previous_id')")]);
        self::assertSame([1, 1], $this->json('GET', $query, null, $token)[1]['data']['metrics']['completion']);
        self::assertSame(0, $this->json('POST', '/api/customers/follow-records/delete', ['ids' => [$original]], $token)[1]['code']);
        $metrics = $this->json('GET', $query, null, $token)[1]['data']['metrics'];
        self::assertSame([0, 0], $metrics['completion']);
        self::assertSame([0, 0], $metrics['timely']);
    }
}
