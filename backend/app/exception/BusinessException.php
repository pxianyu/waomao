<?php

declare(strict_types=1);

namespace app\exception;

use RuntimeException;

class BusinessException extends RuntimeException
{
    public function __construct(string $message, int $code = 1)
    {
        parent::__construct($message, $code);
    }
}
