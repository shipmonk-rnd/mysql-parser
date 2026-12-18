<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\QualifiedName;

/**
 * Name of a table or a routine, e.g. `t` or `schema.t`
 *
 * @api
 */
final class ObjectPrivilegeLevel extends PrivilegeLevel
{

    public function __construct(
        public readonly QualifiedName $object,
    )
    {
    }

    /**
     * @return list<QualifiedName>
     */
    public function getChildren(): array
    {
        return [$this->object];
    }

}
