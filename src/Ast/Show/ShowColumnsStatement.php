<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\QualifiedName;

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
        public readonly QualifiedName $table,
        public readonly ?string $database,
        public readonly ?ShowFilter $filter,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<QualifiedName|ShowFilter>
     */
    public function getChildren(): array
    {
        return self::collect($this->table, $this->filter);
    }

}
