<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `@@name`, `@@global.name` or a system variable after a scope keyword in SET, e.g. `SET GLOBAL name = 1`
 *
 * @api
 */
final class SystemVariable extends Expression
{

    /**
     * @param VariableScope|null $scope the written scope, or in SET the scope keyword of an earlier assignment.
     *                                  Null when not given: the server then uses SESSION in SET, and when it reads, the session value if one exists.
     * @param string             $name  name in lower case without the scope, e.g. `sort_buffer_size`, or `hot.key_buffer_size` for a structured variable
     */
    public function __construct(
        public readonly ?VariableScope $scope,
        public readonly string $name,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
