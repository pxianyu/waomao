<?php

declare(strict_types=1);

namespace app\merchant\service\masterdata;

use app\dto\PaginationDTO;
use app\exception\BusinessException;
use app\service\BaseService;
use app\merchant\repository\masterdata\MasterDataDictRepository;
use app\merchant\repository\masterdata\ServiceProviderRepository;
use app\merchant\repository\masterdata\SettlementAccountRepository;

class MasterDataService extends BaseService
{
    public function page(string $scene, PaginationDTO $pageQuery, array $filters): array
    {
        $config = $this->sceneConfig($scene);
        return match ($config['driver']) {
            'dict' => (new MasterDataDictRepository())->page($config['dict_code'], $pageQuery, $filters, $config),
            'bank' => (new SettlementAccountRepository())->page($pageQuery, $filters),
            'service_provider' => (new ServiceProviderRepository())->page($pageQuery, $filters),
            default => ['items' => [], 'total' => 0],
        };
    }

    public function find(string $scene, int $id): ?array
    {
        $config = $this->sceneConfig($scene);
        return match ($config['driver']) {
            'dict' => (new MasterDataDictRepository())->find($config['dict_code'], $id, $config),
            'bank' => (new SettlementAccountRepository())->find($id),
            'service_provider' => (new ServiceProviderRepository())->find($id),
            default => null,
        };
    }

    public function save(string $scene, array $payload, string $username): void
    {
        $config = $this->sceneConfig($scene);
        match ($config['driver']) {
            'dict' => (new MasterDataDictRepository())->save($config['dict_code'], $config, $payload, $username),
            'bank' => (new SettlementAccountRepository())->save($payload, $username),
            'service_provider' => (new ServiceProviderRepository())->save($payload, $username),
            default => null,
        };
    }

    public function delete(string $scene, string $ids): bool
    {
        $config = $this->sceneConfig($scene);
        $idList = array_filter(array_map('intval', explode(',', $ids)));
        return match ($config['driver']) {
            'dict' => (new MasterDataDictRepository())->delete($config['dict_code'], $idList),
            'bank' => (new SettlementAccountRepository())->delete($idList),
            'service_provider' => (new ServiceProviderRepository())->delete($idList),
            default => false,
        };
    }

    public function setProperty(string $scene, int $id, string $field, string $value): bool
    {
        $config = $this->sceneConfig($scene);
        return match ($config['driver']) {
            'dict' => (new MasterDataDictRepository())->setProperty($config['dict_code'], $id, $field, $value),
            'bank' => (new SettlementAccountRepository())->setProperty($id, $field, $value),
            'service_provider' => (new ServiceProviderRepository())->setProperty($id, $field, $value),
            default => false,
        };
    }

    public function meta(string $scene): array
    {
        $config = $this->sceneConfig($scene);
        $meta = array_intersect_key($config, array_flip([
            'title',
            'list_title',
            'search_fields',
            'columns',
            'form_fields',
            'form_defaults',
            'dict_search_fields',
        ]));

        foreach (['search_fields', 'columns', 'form_fields'] as $key) {
            $meta[$key] = $this->normalizeFields((array)($meta[$key] ?? []));
        }

        return $meta;
    }

    private function sceneConfig(string $scene): array
    {
        $registry = require __DIR__ . '/legacy_scene_registry.php';
        if (!isset($registry[$scene])) {
            throw new BusinessException('不支持的基础数据场景');
        }
        return $registry[$scene];
    }

    private function normalizeFields(array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }

            $key = (string)($field['key'] ?? '');
            $label = (string)($field['label'] ?? '');
            if ($key === '' || $label === '') {
                continue;
            }

            $item = [
                'key' => $key,
                'label' => $label,
                'type' => (string)($field['type'] ?? 'text'),
            ];
            if (isset($field['width'])) {
                $item['width'] = (int)$field['width'];
            }

            $options = $field['options'] ?? null;
            if ($options === 'currency') {
                $item['options'] = (new SettlementAccountRepository())->currencyOptions();
            } elseif ($options === 'service_provider_type') {
                $item['options'] = (new ServiceProviderRepository())->typeOptions();
            } elseif (is_array($options)) {
                $item['options'] = array_values($options);
            }

            $result[] = $item;
        }

        return $result;
    }

}
