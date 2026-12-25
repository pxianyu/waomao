<?php

declare(strict_types=1);

namespace Tests\Http;

use support\Db;
use Tests\Support\HttpTestCase;
use Tests\Support\TestEnvironment;

final class CustomerCareVolumeHttpTest extends HttpTestCase
{
    public function testTenThousandCustomersKeepStablePages(): void
    {
        TestEnvironment::bootWebman();
        [, $login] = $this->json('POST', '/api/auth/login', ['username' => 'admin', 'password' => '111111']);
        self::assertSame(0, $login['code']);
        $tenantId = $login['data']['user']['tenantId'];
        $ownerId = Db::table('users')->where(['tenant_id' => $tenantId, 'username' => 'admin'])->value('id');
        $marker = 'volume-' . bin2hex(random_bytes(8)) . '-';
        try {
            for ($offset = 0; $offset < 10000; $offset += 500) {
                $batch = [];
                for ($i = 0; $i < 500; $i++) {
                    $name = $marker . ($offset + $i);
                    $batch[] = ['tenant_id' => $tenantId, 'owner_user_id' => $ownerId, 'customer_no' => $name, 'name_zh' => $name];
                }
                Db::table('customers')->insert($batch);
            }
            $seen = [];
            foreach ([1, 2, 500, 501] as $page) {
                $path = '/api/customers/care?' . http_build_query(['keyword' => $marker, 'page' => $page]);
                [, $result] = $this->json('GET', $path, null, $login['data']['accessToken']);
                self::assertSame(0, $result['code'], $result['msg']);
                self::assertSame(10000, $result['data']['total']);
                $ids = array_column($result['data']['items'], 'id');
                self::assertCount($page === 501 ? 0 : 20, $ids);
                self::assertSame([], array_intersect($seen, $ids));
                $seen = array_merge($seen, $ids);
            }
        } finally {
            Db::table('customers')->where('tenant_id', $tenantId)->where('customer_no', 'like', $marker . '%')->delete();
        }
    }
}
