<?php

declare(strict_types=1);

namespace Tests\Harness;

/** 仅描述无税、无优惠、基本单位订货的预期金额。 */
final class CheckoutOracle
{
    /** 用整数分独立计算，结果按订单字段的四位小数输出。 */
    public static function amount(int $priceInCents, int $quantity): string
    {
        $cents = $priceInCents * $quantity;

        return sprintf('%d.%02d00', intdiv($cents, 100), $cents % 100);
    }
}
