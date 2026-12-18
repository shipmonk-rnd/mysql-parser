<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `SHOW CREATE {TABLE | VIEW | PROCEDURE | FUNCTION | TRIGGER | EVENT} name`. SHOW CREATE DATABASE and SHOW CREATE USER have classes of their own.
 *
 * @api
 */
final class ShowCreateStatement extends ShowStatement
{

    /**
     * @param TableName|QualifiedName $name a TableName for `TABLE` and `VIEW`; a QualifiedName for the other objects
     */
    public function __construct(
        public readonly ShowCreateObject $object,
        public readonly TableName|QualifiedName $name,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<TableName|QualifiedName>
     */
    public function getChildren(): array
    {
        return [$this->name];
    }

}
