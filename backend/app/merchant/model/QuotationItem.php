<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use app\merchant\support\TenantScope;

class QuotationItem extends BaseModel
{
    protected $table = 'quotation_items';

    public static function queryByQuotationId(int $quotationId): Builder
    {
        $query = static::query();
        TenantScope::apply($query);
        return $query->where('quotation_id', $quotationId);
    }
}
