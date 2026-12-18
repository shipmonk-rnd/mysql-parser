<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * Password text of `IDENTIFIED BY`, `REPLACE` and SET PASSWORD. It is the decoded string as written in the source.
 * The AST does not hide it: remove it before you log a statement.
 *
 * @api
 */
final class Password extends Node
{

    public function __construct(
        public readonly string $value,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
