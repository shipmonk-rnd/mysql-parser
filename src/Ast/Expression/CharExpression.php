<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `CHAR(code, ... [USING charset])`
 *
 * @api
 */
final class CharExpression extends FunctionCall
{

    /**
     * @param non-empty-list<Expression> $codes
     */
    public function __construct(
        public readonly array $codes,
        public readonly ?string $charset,
    )
    {
        parent::__construct('CHAR');
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return $this->codes;
    }

}
