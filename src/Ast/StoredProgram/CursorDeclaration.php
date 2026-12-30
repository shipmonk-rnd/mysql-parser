<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Query\QueryExpression;

/**
 * `DECLARE name CURSOR FOR query`
 *
 * @api
 */
final class CursorDeclaration extends Declaration
{

    public function __construct(
        public readonly string $name,
        public readonly QueryExpression $query,
    )
    {
    }

    /**
     * @return list<QueryExpression>
     */
    public function getChildren(): array
    {
        return [$this->query];
    }

}
