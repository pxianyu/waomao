<?php

declare(strict_types=1);

namespace app\database\tables;

use app\service\DatabaseSchemaService;
use Illuminate\Database\Schema\Blueprint;

/** 经销商常用收货地址。 */
final class DealerAddressesDataBase
{
    /** 本类创建的数据库表名。 */
    public const string TABLE = 'dealer_addresses';

    /** 安装表、字段和约束。 */
    public static function init(DatabaseSchemaService $schema): void
    {
        $schema->ensureTable(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');
            $table->comment('经销商常用收货地址');

            $table->bigIncrements('id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->string('recipient', 80);
            $table->string('phone', 24);
            $table->string('address', 255);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->index(['tenant_id', 'customer_id'], 'dealer_addresses_tenant_id_customer_id_index');
        });
    }
}
