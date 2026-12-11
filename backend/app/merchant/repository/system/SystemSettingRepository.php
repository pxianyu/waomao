<?php

declare(strict_types=1);

namespace app\merchant\repository\system;

use app\database\tables\OperationLogsDataBase;
use app\merchant\model\SystemSetting;
use app\merchant\repository\support\TenantScopeFilter;
use app\merchant\service\auth\CurrentUserContext;
use support\Db;

class SystemSettingRepository
{
    /** 系统配置键与对应存储字段的映射。 */
    private const array ALIASES = [
        'system_name' => 'system.name',
        'ename' => 'system.company_name',
        'lianxiren' => 'system.contact_name',
        'tel' => 'system.tel',
        'fax' => 'system.fax',
        'email' => 'system.email',
        'address' => 'system.address',
        'eaddress' => 'system.eaddress',
        'website' => 'system.website',
    ];

    public function load(): array
    {
        $query = SystemSetting::query();
        TenantScopeFilter::apply($query);
        $rows = $query->orderBy('id')->get(['setting_key', 'setting_value'])->toArray();
        $items = [];
        foreach ($rows as $row) {
            $items[(string)$row['setting_key']] = (string)($row['setting_value'] ?? '');
        }

        foreach (self::ALIASES as $legacyKey => $modernKey) {
            $legacyValue = trim((string)($items[$legacyKey] ?? ''));
            $modernValue = trim((string)($items[$modernKey] ?? ''));
            if ($legacyValue === '' && $modernValue !== '') {
                $items[$legacyKey] = $modernValue;
            }
            if ($modernValue === '' && $legacyValue !== '') {
                $items[$modernKey] = $legacyValue;
            }
        }

        return $items + [SystemSetting::DEALER_AFTER_SALES => '1'];
    }

    public function save(array $payload): void
    {
        $now = SystemSetting::nowString();
        foreach ($payload as $key => $value) {
            $settingKey = trim((string)$key);
            if ($settingKey === '' || in_array($settingKey, ['id', 'file'], true)) {
                continue;
            }

            foreach ($this->persistKeys($settingKey) as $persistKey) {
                $this->upsert($persistKey, (string)$value, $now);
            }
        }
    }

    /** 同一租户的开关和审计在一个事务内提交，锁定范围仅为该配置键。 */
    public function saveAfterSales(string $value, string $ip): void
    {
        $tenantId = CurrentUserContext::tenantId();
        $key = SystemSetting::DEALER_AFTER_SALES;
        $now = SystemSetting::nowString();
        Db::transaction(static function () use ($tenantId, $key, $value, $ip, $now): void {
            // 旧商户首次写入时，以实际生效的开启状态作为审计起点。
            Db::table('system_settings')->upsert([
                'tenant_id' => $tenantId,
                'setting_key' => $key,
                'setting_value' => '1',
                'setting_group' => 'system',
                'created_at' => $now,
                'updated_at' => $now,
            ], ['tenant_id', 'setting_key'], ['setting_key']);
            $setting = Db::table('system_settings')->where(['tenant_id' => $tenantId, 'setting_key' => $key]);
            $previous = $setting->lockForUpdate()->value('setting_value');
            if ($previous === $value) {
                return;
            }
            $setting->update(['setting_value' => $value, 'updated_at' => $now]);
            Db::table(OperationLogsDataBase::TABLE)->insert([
                'user_id' => CurrentUserContext::userId(),
                'username' => CurrentUserContext::user()->username,
                'module' => 'system_settings',
                'action_code' => $key,
                'target_type' => 'tenant',
                'target_id' => $tenantId,
                'request_ip' => $ip,
                'request_payload' => json_encode(['previous' => $previous, 'value' => $value,
                    'platform_admin_id' => CurrentUserContext::platformAdminId()], JSON_THROW_ON_ERROR),
                'result' => 'SUCCESS',
                'created_at' => $now,
            ]);
        });
    }

    private function persistKeys(string $settingKey): array
    {
        $keys = [$settingKey];
        $legacyKey = array_search($settingKey, self::ALIASES, true);
        if (is_string($legacyKey) && $legacyKey !== '') {
            $keys[] = $legacyKey;
        }
        if (isset(self::ALIASES[$settingKey])) {
            $keys[] = self::ALIASES[$settingKey];
        }
        return array_values(array_unique($keys));
    }

    private function upsert(string $settingKey, string $value, string $now): void
    {
        $query = SystemSetting::query()->where('setting_key', $settingKey);
        TenantScopeFilter::apply($query);
        $model = $query->first();
        if ($model === null) {
            SystemSetting::query()->create(TenantScopeFilter::fill([
                'setting_key' => $settingKey,
                'setting_value' => $value,
                'setting_group' => 'system',
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            return;
        }

        $model->setting_value = $value;
        $model->updated_at = $now;
        $model->save();
    }
}
