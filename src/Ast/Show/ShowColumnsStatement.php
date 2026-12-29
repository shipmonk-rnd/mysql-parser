<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `SHOW [EXTENDED] [FULL] {COLUMNS | FIELDS} {FROM | IN} table [{FROM | IN} database] [LIKE ... | WHERE ...]`
 *
 * @api
 */
final class ShowColumnsStatement extends ShowStatement
{

    /**
     * @param string|null $database database after the table name; the server uses it in place of the schema of $table
     */
    public function __construct(
        public readonly bool $extended,
        public readonly bool $full,
        public readonly TableName $table,
        public readonly ?string $database,
        public readonly ?ShowFilter $filter,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<TableName|ShowFilter>
     */
    public function getChildren(): array
    {
        return self::collect($this->table, $this->filter);
    }

}
