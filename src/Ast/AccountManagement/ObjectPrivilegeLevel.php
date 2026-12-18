<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * Name of a table or a routine, e.g. `t` or `schema.t`
 *
 * @api
 */
final class ObjectPrivilegeLevel extends PrivilegeLevel
{

    /**
     * @param TableName|QualifiedName $object a TableName when the statement gives no object type or `TABLE`; a QualifiedName for `FUNCTION` and `PROCEDURE`
     */
    public function __construct(
        public readonly TableName|QualifiedName $object,
    )
    {
    }

    /**
     * @return list<TableName|QualifiedName>
     */
    public function getChildren(): array
    {
        return [$this->object];
    }

}
