<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `SHOW [EXTENDED] {INDEX | INDEXES | KEYS} {FROM | IN} table [{FROM | IN} database] [WHERE ...]`
 *
 * @api
 */
final class ShowIndexesStatement extends ShowStatement
{

    /**
     * @param string|null $database database after the table name; the server uses it in place of the schema of $table
     */
    public function __construct(
        public readonly bool $extended,
        public readonly TableName $table,
        public readonly ?string $database,
        public readonly ?ShowWhereFilter $filter,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<TableName|ShowWhereFilter>
     */
    public function getChildren(): array
    {
        return self::collect($this->table, $this->filter);
    }

}
