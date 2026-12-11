<?php

declare(strict_types=1);

namespace Tests\Security;

use app\exception\BusinessException;
use ArrayObject;
use app\merchant\model\User;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\support\ContextKeys;
use app\merchant\support\TenantScope;
use support\Context;
use Tests\Support\TestCase;

final class TenantScopeFailClosedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Context::reset(new ArrayObject([], ArrayObject::ARRAY_AS_PROPS));
    }

    protected function tearDown(): void
    {
        Context::reset(new ArrayObject([], ArrayObject::ARRAY_AS_PROPS));
        parent::tearDown();
    }

    public function testQueryAndImplicitWritesFailWithoutTenantContext(): void
    {
        $this->assertMissingTenant(static fn () => TenantScopeFilter::apply(new TenantQuerySpy()));
        $this->assertMissingTenant(static fn () => TenantScopeFilter::fill(['name' => 'missing-tenant']));
        $this->assertMissingTenant(static function (): void {
            $user = new User();
            $user->setRawAttributes(['id' => 1, 'username' => 'missing-tenant'], true);
            TenantScope::fillTenant($user);
        });
    }

    public function testExplicitTenantIsPreservedWithoutContext(): void
    {
        self::assertSame(31, TenantScopeFilter::fill(['tenant_id' => 31])['tenant_id']);

        $user = new User();
        $user->setRawAttributes(['id' => 2, 'username' => 'explicit-tenant', 'tenant_id' => 32], true);
        TenantScope::fillTenant($user);

        self::assertSame(32, (int)$user->getAttribute('tenant_id'));
    }

    public function testCurrentTenantIsAppliedToQueriesAndWrites(): void
    {
        Context::reset(new ArrayObject([ContextKeys::CURRENT_TENANT_ID => 21], ArrayObject::ARRAY_AS_PROPS));

        $query = new TenantQuerySpy();
        TenantScopeFilter::apply($query, 'orders.tenant_id');
        self::assertSame([['orders.tenant_id', 21]], $query->wheres);
        self::assertSame(21, TenantScopeFilter::fill(['name' => 'scoped'])['tenant_id']);
        self::assertSame(21, TenantScopeFilter::fill(['tenant_id' => 999])['tenant_id']);
        self::assertSame(
            [21, 21],
            array_column(TenantScopeFilter::fillRows([['tenant_id' => 998], []]), 'tenant_id')
        );

        $user = new User();
        $user->setRawAttributes(['id' => 3, 'username' => 'scoped-user', 'tenant_id' => 997], true);
        TenantScope::fillTenant($user);
        self::assertSame(21, (int)$user->getAttribute('tenant_id'));
    }

    private function assertMissingTenant(callable $callback): void
    {
        try {
            $callback();
            self::fail('Missing tenant context must fail closed.');
        } catch (BusinessException $exception) {
            self::assertSame('租户上下文缺失', $exception->getMessage());
        }
    }
}

final class TenantQuerySpy
{
    public array $wheres = [];

    public function where(string $column, mixed $value): self
    {
        $this->wheres[] = [$column, $value];
        return $this;
    }
}
