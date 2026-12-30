<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `RETURN value` in a stored function
 *
 * @api
 */
final class ReturnStatement extends Statement
{

    public function __construct(
        public readonly Expression $value,
    )
    {
        parent::__construct(StatementKind::Return);
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->value];
    }

}
