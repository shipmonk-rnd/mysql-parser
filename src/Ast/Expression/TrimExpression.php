<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `TRIM([[LEADING | TRAILING | BOTH] [removed] FROM] expression)`
 *
 * @api
 */
final class TrimExpression extends FunctionCall
{

    /**
     * @param TrimDirection|null $direction null when not given; the server then trims both ends
     * @param Expression|null    $removed   text to remove, null for spaces
     */
    public function __construct(
        public readonly ?TrimDirection $direction,
        public readonly ?Expression $removed,
        public readonly Expression $expression,
    )
    {
        parent::__construct('TRIM');
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return self::collect($this->removed, $this->expression);
    }

}
