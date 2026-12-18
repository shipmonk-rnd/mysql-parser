<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\QualifiedName;

/**
 * `CALL procedure[([argument, ...])]`
 *
 * @api
 */
final class CallStatement extends Statement
{

    /**
     * @param list<Expression> $arguments empty also when the call has no parentheses
     */
    public function __construct(
        public readonly QualifiedName $procedure,
        public readonly array $arguments,
    )
    {
        parent::__construct(StatementKind::Call);
    }

    /**
     * @return list<QualifiedName|Expression>
     */
    public function getChildren(): array
    {
        return [$this->procedure, ...$this->arguments];
    }

}
