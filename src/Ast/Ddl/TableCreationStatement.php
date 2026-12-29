<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `CREATE TABLE`: the LIKE form is CreateTableLikeStatement, all other forms are CreateTableStatement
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
