<?php

declare(strict_types=1);

namespace app\merchant\model;

use app\model\BaseModel;

class OrderProfitSnapshot extends BaseModel
{
    protected $table = 'order_profit_snapshots';

    public $timestamps = false;
}
