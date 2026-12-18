<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * `schema.*`, or `*` for the current schema
 *
 * @api
 */
final class SchemaPrivilegeLevel extends PrivilegeLevel
{

    /**
     * @param string|null $schema null for `*`: the current schema
     */
    public function __construct(
        public readonly ?string $schema,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
