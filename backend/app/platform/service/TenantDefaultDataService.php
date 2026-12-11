<?php

declare(strict_types=1);

namespace app\platform\service;

use app\exception\BusinessException;
use app\service\DatabaseSchemaService;
use support\Db;

/** 为新租户复制业务字典及字典选项。 */
final class TenantDefaultDataService
{
    /** 提供新租户默认字典的模板租户。 */
    private const int DEFAULT_TENANT_ID = 1;

    /**
     * 将默认商户的基础字典以幂等方式复制到指定租户。
     *
     * 只补缺失的字典类型和明细，不覆盖租户已有数据，也不复制业务演示数据。
     */
    public function seed(int $tenantId): array
    {
        if ($tenantId <= 0) {
            throw new BusinessException('租户不存在');
        }

        if ($tenantId === self::DEFAULT_TENANT_ID) {
            return [
                'status' => 'skipped_default_tenant',
                'tenantId' => $tenantId,
                'dictTypesInserted' => 0,
                'dictItemsInserted' => 0,
                'dictItemsRestored' => 0,
            ];
        }

        $schema = new DatabaseSchemaService();
        if (!$schema->tableExists('dict_types') || !$schema->tableExists('dict_items')) {
            return [
                'status' => 'skipped_missing_table',
                'tenantId' => $tenantId,
                'dictTypesInserted' => 0,
                'dictItemsInserted' => 0,
                'dictItemsRestored' => 0,
            ];
        }

        if (!$schema->hasColumn('dict_types', 'tenant_id') || !$schema->hasColumn('dict_items', 'tenant_id')) {
            return [
                'status' => 'skipped_missing_tenant_column',
                'tenantId' => $tenantId,
                'dictTypesInserted' => 0,
                'dictItemsInserted' => 0,
                'dictItemsRestored' => 0,
            ];
        }

        $typeColumns = array_fill_keys(
            $schema->schema()->getColumnListing($schema->schemaTableName('dict_types')),
            true
        );
        $itemColumns = array_fill_keys(
            $schema->schema()->getColumnListing($schema->schemaTableName('dict_items')),
            true
        );
        $sourceTypes = $schema->query('dict_types')
            ->where('tenant_id', self::DEFAULT_TENANT_ID)
            ->get();

        $counts = [
            'dictTypesInserted' => 0,
            'dictItemsInserted' => 0,
            'dictItemsRestored' => 0,
        ];

        Db::transaction(function () use ($schema, $sourceTypes, $tenantId, $typeColumns, $itemColumns, &$counts): void {
            foreach ($sourceTypes as $sourceType) {
                $dictCode = trim((string)($sourceType->dict_code ?? ''));
                if ($dictCode === '') {
                    continue;
                }

                $targetType = $schema->query('dict_types')
                    ->where('tenant_id', $tenantId)
                    ->where('dict_code', $dictCode)
                    ->first();
                if ($targetType === null) {
                    $payload = $this->copyPayload($sourceType, $typeColumns, $tenantId);
                    $targetTypeId = (int)$schema->query('dict_types')->insertGetId($payload);
                    $counts['dictTypesInserted']++;
                } else {
                    $targetTypeId = (int)($targetType->id ?? 0);
                }

                if ($targetTypeId <= 0) {
                    continue;
                }

                $sourceItems = $schema->query('dict_items')
                    ->where('tenant_id', self::DEFAULT_TENANT_ID)
                    ->where('dict_type_id', (int)$sourceType->id)
                    ->where('status', 1)
                    ->get();
                foreach ($sourceItems as $sourceItem) {
                    $itemValue = trim((string)($sourceItem->item_value ?? ''));
                    if ($itemValue === '') {
                        continue;
                    }

                    $targetItem = $schema->query('dict_items')
                        ->where('tenant_id', $tenantId)
                        ->where('dict_type_id', $targetTypeId)
                    ->where('item_value', $itemValue)
                    ->first();
                if ($targetItem === null) {
                    $schema->query('dict_items')->insert(
                            array_merge($this->copyPayload($sourceItem, $itemColumns, $tenantId), [
                                'dict_type_id' => $targetTypeId,
                            ])
                        );
                        $counts['dictItemsInserted']++;
                        continue;
                    }

                    if ($itemColumns['deleted_at'] ?? false && ($targetItem->deleted_at ?? null) !== null) {
                        $payload = ['deleted_at' => null, 'status' => 1];
                        if ($itemColumns['updated_at'] ?? false) {
                            $payload['updated_at'] = date('Y-m-d H:i:s');
                        }
                        $schema->query('dict_items')
                            ->where('id', (int)$targetItem->id)
                            ->update($payload);
                        $counts['dictItemsRestored']++;
                    }
                }
            }
        });

        return ['status' => 'upserted', 'tenantId' => $tenantId] + $counts;
    }

    /** 复制当前表支持的字段并把数据归属改为目标租户。 */
    private function copyPayload(object $source, array $columns, int $tenantId): array
    {
        $payload = array_intersect_key((array)$source, $columns);
        unset($payload['id']);
        $payload['tenant_id'] = $tenantId;
        if (isset($columns['deleted_at'])) {
            $payload['deleted_at'] = null;
        }

        return $payload;
    }
}
