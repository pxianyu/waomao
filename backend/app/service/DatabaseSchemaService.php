<?php

declare(strict_types=1);

namespace app\service;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Schema\Builder;
use support\Db;

/** 提供迁移和平台维护所用的数据库连接。 */
final class DatabaseSchemaService
{
    /** 使用指定连接，留空时取应用默认连接。 */
    public function __construct(
        private readonly string $connectionName = '',
    ) {
    }

    /**
     * 获取当前连接名。
     */
    public function connectionName(): string
    {
        $name = trim($this->connectionName);
        return $name === '' ? (string)config('database.default', 'mysql') : $name;
    }

    /**
     * 获取连接前缀。
     */
    public function prefix(): string
    {
        return (string)config("database.connections.{$this->connectionName()}.prefix", '');
    }

    /**
     * 获取 Schema Builder。
     */
    public function schema(): Builder
    {
        return Db::schema($this->connectionName());
    }

    /**
     * 返回带前缀的真实表名。
     */
    public function tableName(string $baseName): string
    {
        $prefix = $this->prefix();
        if ($prefix !== '' && str_starts_with($baseName, $prefix)) {
            return $baseName;
        }
        return $prefix . $baseName;
    }

    /**
     * 返回 Schema 使用的无前缀表名。
     */
    public function schemaTableName(string $table): string
    {
        $prefix = $this->prefix();
        if ($prefix !== '' && str_starts_with($table, $prefix)) {
            return substr($table, strlen($prefix));
        }
        return $table;
    }

    /**
     * 获取 Query Builder。
     */
    public function query(string $table): QueryBuilder
    {
        return Db::connection($this->connectionName())->table($this->schemaTableName($table));
    }

    /**
     * 表是否存在。
     */
    public function tableExists(string $table): bool
    {
        return $this->schema()->hasTable($this->schemaTableName($table));
    }

    /**
     * 字段是否存在。
     */
    public function hasColumn(string $table, string $column): bool
    {
        return $this->tableExists($table) && $this->schema()->hasColumn($this->schemaTableName($table), $column);
    }

    /** 在缺表时安装完整结构。 */
    public function ensureTable(string $table, callable $define): void
    {
        $table = $this->schemaTableName($table);
        $schema = $this->schema();
        if (!$schema->hasTable($table)) {
            $schema->create($table, $define);
        }
    }
}

