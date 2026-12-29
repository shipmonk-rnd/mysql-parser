<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `CREATE TABLE table LIKE source` or `CREATE TABLE table (LIKE source)`
 *
 * @api
 */
final class CreateTableLikeStatement extends TableCreationStatement
{

    /**
     * @param TableName $source table whose definition the server copies
     */
    public function __construct(
        TableName $table,
        bool $temporary,
        bool $ifNotExists,
        public readonly TableName $source,
    )
    {
        parent::__construct($table, $temporary, $ifNotExists);
    }

    /**
     * @return list<TableName>
     */
    public function getChildren(): array
    {
        return [$this->table, $this->source];
    }

}
