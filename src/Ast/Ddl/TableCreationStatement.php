<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `CREATE TABLE`: with definitions or a query (CreateTableStatement), or as a copy of another table (CreateTableLikeStatement)
 *
 * @api
 */
abstract class TableCreationStatement extends Statement
{

    /**
     * @param TableName $table table that the statement creates
     */
    public function __construct(
        public readonly TableName $table,
        public readonly bool $temporary,
        public readonly bool $ifNotExists,
    )
    {
        parent::__construct(StatementKind::CreateTable);
    }

    /**
     * The server does not commit the open transaction for CREATE TEMPORARY TABLE.
     */
    public function isDdl(): bool
    {
        return !$this->temporary && parent::isDdl();
    }

}
