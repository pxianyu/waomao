<?php

declare(strict_types=1);

namespace app\service;

final class Money
{
    /** 货币金额计算和输出默认保留的小数位。 */
    private const int DEFAULT_SCALE = 4;

    public static function format(mixed $amount, int $scale = self::DEFAULT_SCALE): string
    {
        $scale = max(0, $scale);
        $value = self::decimalString($amount);
        $negative = str_starts_with($value, '-');
        $absolute = $negative ? substr($value, 1) : $value;
        [$integer, $fraction] = array_pad(explode('.', $absolute, 2), 2, '');

        $roundDigit = (int)($fraction[$scale] ?? '0');
        $fraction = str_pad(substr($fraction, 0, $scale), $scale, '0');
        $base = ($integer === '' ? '0' : $integer) . ($scale > 0 ? '.' . $fraction : '');

        if ($roundDigit >= 5) {
            $step = $scale > 0 ? '0.' . str_repeat('0', $scale - 1) . '1' : '1';
            $base = bcadd($base, $step, $scale);
        } else {
            $base = bcadd($base, '0', $scale);
        }

        if ($negative && bccomp($base, '0', $scale) > 0) {
            return '-' . $base;
        }

        return $base;
    }

    public static function add(mixed $left, mixed $right, int $scale = self::DEFAULT_SCALE): string
    {
        return self::format(bcadd(self::decimalString($left), self::decimalString($right), $scale + 1), $scale);
    }

    public static function sub(mixed $left, mixed $right, int $scale = self::DEFAULT_SCALE): string
    {
        return self::format(bcsub(self::decimalString($left), self::decimalString($right), $scale + 1), $scale);
    }

    public static function mul(mixed $left, mixed $right, int $scale = self::DEFAULT_SCALE): string
    {
        return self::format(bcmul(self::decimalString($left), self::decimalString($right), $scale + 1), $scale);
    }

    public static function cmp(mixed $left, mixed $right, int $scale = self::DEFAULT_SCALE): int
    {
        return bccomp(self::format($left, $scale), self::format($right, $scale), $scale);
    }

    public static function gt(mixed $left, mixed $right, int $scale = self::DEFAULT_SCALE): bool
    {
        return self::cmp($left, $right, $scale) > 0;
    }

    private static function decimalString(mixed $amount): string
    {
        if (is_int($amount)) {
            return (string)$amount;
        }
        if (is_float($amount)) {
            return rtrim(rtrim(sprintf('%.10F', $amount), '0'), '.') ?: '0';
        }

        $value = trim((string)$amount);
        if ($value === '') {
            return '0';
        }
        $value = str_replace(',', '', $value);
        if (!preg_match('/^-?\d+(?:\.\d+)?$/', $value)) {
            return '0';
        }

        return $value;
    }
}
