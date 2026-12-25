<?php

declare(strict_types=1);

namespace app\dealer\model;

use app\exception\BusinessException;
use app\merchant\model\Customer;
use app\merchant\model\Product;
use app\merchant\support\TenantScope;
use app\model\BaseModel;
use app\service\Money;
use DateTimeImmutable;
use support\Db;

/** 表示一个适用范围、单位及有效期内的阶梯价方案。 */
final class DealerPriceScheme extends BaseModel
{
    /** 解决多个适用范围同时命中时的取价次序。 */
    public const array PRIORITY = ['STANDARD' => 0, 'TYPE' => 1, 'LEVEL' => 2, 'CUSTOMER' => 3];

    protected $table = 'dealer_price_schemes';
    public $timestamps = false;
    protected $casts = ['tiers' => 'array'];

    public static function levelInUse(int $levelId, int $storeId): bool
    {
        if (self::query()->where([
            'tenant_id' => TenantScope::currentTenantId(), 'scope' => 'LEVEL', 'target_id' => $levelId,
        ])->exists() || Product::queryNotDeleted()->where('dealer_sell_scope->customer_scope', 'LEVEL')
            ->whereJsonContains('dealer_sell_scope->target_ids', $levelId)->exists()) {
            return true;
        }
        return $storeId === 0
            ? Customer::queryNotDeleted()->where('dealer_price_level_id', $levelId)->exists()
            : Db::table('sales_store_customers')->where([
                'tenant_id' => TenantScope::currentTenantId(), 'store_id' => $storeId, 'level_id' => $levelId,
            ])->exists();
    }

    /** 校验同范围、单位和有效期内的阶梯区间并规范金额。 */
    public static function normalize(mixed $schemes, string|array $units): array
    {
        if (!is_array($schemes) || !array_is_list($schemes) || count($schemes) > 60) {
            throw new BusinessException('商品最多保存 60 套阶梯价方案');
        }
        $result = [];
        $periods = [];
        foreach ($schemes as $scheme) {
            if (!is_array($scheme)) {
                throw new BusinessException('阶梯价方案格式错误');
            }
            $scope = $scheme['scope'] ?? '';
            $target = filter_var($scheme['target_id'] ?? null, FILTER_VALIDATE_INT);
            $store = filter_var($scheme['store_id'] ?? null, FILTER_VALIDATE_INT);
            $unitCode = $scheme['unit_code'] ?? '';
            $start = $scheme['starts_on'] ?? '';
            $end = $scheme['ends_on'] ?? '';
            if (!is_string($scope) || !isset(self::PRIORITY[$scope]) || $target === false
                || ($scope === 'STANDARD' ? $target !== 0 : $target <= 0) || $store === false || $store < -1
                || !in_array($unitCode, (array)$units, true)) {
                throw new BusinessException('阶梯价方案的单位、层级、客户或渠道无效');
            }
            foreach ([$start, $end] as $day) {
                if (!is_string($day) || $day < '1000-01-01' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day)
                    || ($date = DateTimeImmutable::createFromFormat('!Y-m-d', $day)) === false || $date->format('Y-m-d') !== $day) {
                    throw new BusinessException('请填写阶梯价方案的有效起止日期');
                }
            }
            if ($start > $end) {
                throw new BusinessException('阶梯价结束日期不能早于开始日期');
            }
            $key = implode('|', [$unitCode, $scope, $target, $store]);
            foreach ($periods[$key] ?? [] as [$previousStart, $previousEnd]) {
                if ($start <= $previousEnd && $end >= $previousStart) {
                    throw new BusinessException('同单位、适用对象和渠道的阶梯价有效期重叠');
                }
            }
            $periods[$key][] = [$start, $end];
            $rows = $scheme['tiers'] ?? [];
            if (!is_array($rows) || !array_is_list($rows) || count($rows) < 1 || count($rows) > 20) {
                throw new BusinessException('每套方案须填写 1 至 20 档阶梯价');
            }
            $tiers = [];
            $previous = null;
            foreach ($rows as $index => $row) {
                if (!is_array($row)) {
                    throw new BusinessException('阶梯价数量区间格式错误');
                }
                $min = filter_var($row['min_quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999999]]);
                $max = isset($row['max_quantity']) ? filter_var($row['max_quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999999]]) : null;
                $price = $row['price'] ?? '';
                if ($min === false || $max === false || ($max !== null && $max < $min)
                    || ($index > 0 && $min !== $previous + 1) || ($max === null && $index !== count($rows) - 1)) {
                    throw new BusinessException('数量区间须连续，只有末档可以不限数量');
                }
                if ((!is_string($price) && !is_int($price)) || !preg_match('/^\d{1,14}(?:\.\d{1,2})?$/D', (string)$price) || !Money::gt($price, '0')) {
                    throw new BusinessException('阶梯单价须大于零，最多两位小数');
                }
                $tiers[] = ['min_quantity' => $min, 'max_quantity' => $max, 'price' => Money::format($price, 2)];
                $previous = $max;
            }
            $result[] = ['unit_code' => $unitCode, 'scope' => $scope, 'target_id' => $target, 'store_id' => $store,
                'starts_on' => $start, 'ends_on' => $end, 'tiers' => $tiers];
        }
        return $result;
    }

    /** 合并固定价和阶梯方案，给出有效数量区间的适用报价。 */
    public static function priceSchedule(array $fixed, array $schemes): array
    {
        usort($schemes, static fn (array $a, array $b): int =>
            [self::PRIORITY[$b['scope']], $b['store_id']] <=> [self::PRIORITY[$a['scope']], $a['store_id']]);
        $boundaries = [1 => true];
        $minimumPriority = self::PRIORITY[$fixed['price_source']];
        foreach ($schemes as $scheme) {
            if (self::PRIORITY[$scheme['scope']] < $minimumPriority) {
                break;
            }
            foreach ($scheme['tiers'] as $tier) {
                $boundaries[$tier['min_quantity']] = true;
                if ($tier['max_quantity'] !== null && $tier['max_quantity'] < 999999) {
                    $boundaries[$tier['max_quantity'] + 1] = true;
                }
            }
        }
        ksort($boundaries);
        $schedule = [];
        foreach (array_keys($boundaries) as $quantity) {
            $resolved = $fixed;
            foreach ($schemes as $scheme) {
                if (self::PRIORITY[$scheme['scope']] < $minimumPriority) {
                    break;
                }
                foreach ($scheme['tiers'] as $tier) {
                    if ($tier['min_quantity'] <= $quantity && ($tier['max_quantity'] === null || $quantity <= $tier['max_quantity'])) {
                        $resolved = [
                            'price' => Money::format($tier['price']), 'price_source' => $scheme['scope'] . '_TIER',
                            'price_rule_version' => hash('sha256', implode('|', [$scheme['scope'], $scheme['target_id'],
                                $scheme['store_id'], $scheme['unit_code'], $scheme['starts_on'], $scheme['ends_on'],
                                $tier['min_quantity'], $tier['max_quantity'], $tier['price']])),
                            'price_starts_on' => $scheme['starts_on'], 'price_ends_on' => $scheme['ends_on'],
                            'price_tier_min_quantity' => $tier['min_quantity'],
                        ];
                        break 2;
                    }
                }
            }
            $last = array_key_last($schedule);
            if ($last !== null && array_intersect_key($schedule[$last], $resolved) === $resolved
                && isset($schedule[$last]['price_tier_min_quantity']) === isset($resolved['price_tier_min_quantity'])) {
                continue;
            }
            if ($last !== null) {
                $schedule[$last]['max_quantity'] = $quantity - 1;
            }
            $schedule[] = $resolved + ['min_quantity' => $quantity, 'max_quantity' => null];
        }
        return $schedule;
    }
}
