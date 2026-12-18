<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\ObjectName;

/**
 * Name of a table or a routine, e.g. `t` or `schema.t`
 *
 * @api
 */
final class ObjectPrivilegeLevel extends PrivilegeLevel
{

    /**
     * @param ObjectName $object a TableName when the statement gives no object type or `TABLE`; a StoredProgramName for `FUNCTION` and `PROCEDURE`
     */
    public function __construct(
        public readonly ObjectName $object,
    )
    {
    }

    /**
     * @return list<ObjectName>
     */
    public function getChildren(): array
    {
        return [$this->object];
    }

}
