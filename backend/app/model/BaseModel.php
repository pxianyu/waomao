<?php

declare(strict_types=1);

namespace app\model;

use Carbon\Carbon;
use DateTimeInterface;
use app\merchant\support\TenantScope;
use support\Model;

abstract class BaseModel extends Model
{
    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s';

    public function save(array $options = [])
    {
        if (!$this->exists && class_exists(TenantScope::class)) {
            TenantScope::fillTenant($this);
        }

        return parent::save($options);
    }

    public function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }

    public static function nowString(): string
    {
        return Carbon::now()->format('Y-m-d H:i:s');
    }
}
