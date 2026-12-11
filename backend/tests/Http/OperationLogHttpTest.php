<?php

declare(strict_types=1);

namespace Tests\Http;

use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class OperationLogHttpTest extends HttpTestCase
{
    public function testMerchantOperationLogsStayWithinActorTenant(): void
    {
        TestEnvironment::bootWebman();
        $tenantId = 1;
        $packageId = (int)Db::table('waimao_tenants')->where('id', $tenantId)->value('package_id');
        $temporaryGrants = [];
        foreach ([
            'waimao.menu.DmsOperationLogs' => 'menu',
            'waimao.page.operation_logs' => 'page',
            'waimao.page.operation_logs.view' => 'action',
        ] as $permissionKey => $permissionType) {
            $grant = ['package_id' => $packageId, 'permission_key' => $permissionKey];
            if (!Db::table('waimao_package_permissions')->where($grant)->exists()) {
                $temporaryGrants[] = $grant;
                Db::table('waimao_package_permissions')->insert($grant + ['permission_type' => $permissionType]);
            }
        }

        $marker = 'operation-log-' . bin2hex(random_bytes(6));
        $foreignUserId = 0;
        $logIds = [];
        try {
            $user = Db::table('users')->where(['tenant_id' => $tenantId, 'username' => 'admin'])->first(['id', 'username']);
            self::assertNotNull($user);
            $tokenResponse = $this->json('POST', '/api/auth/login', [
                'username' => 'admin', 'password' => getenv('TEST_DEALER_ADMIN_PASSWORD') ?: '111111',
            ]);
            self::assertSame(200, $tokenResponse[0]);
            $token = (string)$tokenResponse[1]['data']['accessToken'];

            $foreignUsername = $marker . '-other';
            $foreignUserId = (int)Db::table('users')->insertGetId([
                'tenant_id' => $tenantId + 99999, 'username' => $foreignUsername,
                'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
            ]);
            $logIds[] = (int)Db::table('operation_logs')->insertGetId([
                'user_id' => $user->id, 'username' => $user->username,
                'module' => 'test', 'action_code' => $marker, 'target_type' => 'test_record', 'target_id' => 17,
                'result' => 'SUCCESS', 'created_at' => date('Y-m-d H:i:s'),
            ]);
            $logIds[] = (int)Db::table('operation_logs')->insertGetId([
                'user_id' => $foreignUserId, 'username' => $foreignUsername,
                'module' => 'test', 'action_code' => $marker, 'target_type' => 'test_record', 'target_id' => 18,
                'result' => 'SUCCESS', 'created_at' => date('Y-m-d H:i:s'),
            ]);

            [$status, $response] = $this->json(
                'GET', '/api/system/operation-logs?page=1&limit=20&keyword=' . rawurlencode($marker), null, $token
            );
            self::assertSame(200, $status, json_encode($response, JSON_UNESCAPED_UNICODE));
            self::assertSame(0, $response['code']);
            self::assertSame(1, $response['data']['total']);
            self::assertSame('test / ' . $marker, $response['data']['records'][0]['action']);
            self::assertSame('test_record #17', $response['data']['records'][0]['content']);
            self::assertArrayNotHasKey('request_payload', $response['data']['records'][0]);
        } finally {
            if ($logIds !== []) {
                Db::table('operation_logs')->whereIn('id', $logIds)->delete();
            }
            if ($foreignUserId > 0) {
                Db::table('users')->where(['id' => $foreignUserId, 'tenant_id' => $tenantId + 99999])->delete();
            }
            foreach ($temporaryGrants as $grant) {
                Db::table('waimao_package_permissions')->where($grant)->delete();
            }
        }
    }
}
