<?php

declare(strict_types=1);

namespace app\platform\service;

use app\platform\model\PlatformOperationLog;
use app\platform\support\PlatformCurrentContext;
use Webman\Http\Request;

/** 统一写入平台管理动作和登录审计。 */
final class OperationLogService
{
    /** 从已认证的请求取得管理员与访问来源，登记平台操作审计。 */
    public function record(string $action, string $targetType = '', int $targetId = 0, array $payload = [], ?Request $request = null, ?int $tenantId = null): void
    {
        $this->create(
            PlatformCurrentContext::adminId(),
            $tenantId ?? 0,
            $action,
            $targetType,
            $targetId,
            $payload,
            $request?->getRealIp(false) ?? '',
            (string)($request?->header('user-agent', '') ?? '')
        );
    }

    /** 在认证上下文建立前记录已经核实的管理员操作。 */
    public function recordForAdmin(
        int $adminId,
        string $action,
        string $targetType = '',
        int $targetId = 0,
        array $payload = [],
        string $ip = '',
        string $userAgent = '',
        ?int $tenantId = null
    ): void {
        $this->create($adminId, $tenantId ?? 0, $action, $targetType, $targetId, $payload, $ip, $userAgent);
    }

    /** 将平台操作目标和请求来源保存为审计记录。 */
    private function create(
        int $adminId,
        int $tenantId,
        string $action,
        string $targetType,
        int $targetId,
        array $payload,
        string $ip,
        string $userAgent
    ): void {
        PlatformOperationLog::query()->create([
            'admin_id' => $adminId,
            'tenant_id' => $tenantId,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'ip' => $ip,
            'user_agent' => mb_substr($userAgent, 0, 500),
            'created_at' => PlatformOperationLog::nowString(),
        ]);
    }
}
