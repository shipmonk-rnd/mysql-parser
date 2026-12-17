<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;

/**
 * `INTO @variable, variable, ...`
 *
 * @api
 */
final class IntoVariables extends IntoClause
{

    /**
     * @param non-empty-list<UserVariable|Identifier> $variables an Identifier is a variable of a stored program
     */
    public function __construct(
        public readonly array $variables,
    )
    {
    }

    /**
     * @return list<UserVariable|Identifier>
     */
    public function getChildren(): array
    {
        return $this->variables;
    }

}
