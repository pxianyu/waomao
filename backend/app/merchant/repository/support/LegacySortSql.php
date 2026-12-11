<?php

declare(strict_types=1);

namespace app\merchant\repository\support;

class LegacySortSql
{
    /** 按编号数字部分排序时需要忽略的字符。 */
    private const array NUMERIC_CODE_STRIP_CHARS = [
        'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M',
        'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z',
        '-', '_', ' ',
    ];

    public static function numericCode(string $column): string
    {
        $expression = 'UPPER(COALESCE(' . $column . ", ''))";
        foreach (self::NUMERIC_CODE_STRIP_CHARS as $char) {
            $expression = "REPLACE({$expression}, '{$char}', '')";
        }

        return "COALESCE(CAST(NULLIF({$expression}, '') AS UNSIGNED), 0)";
    }
}
