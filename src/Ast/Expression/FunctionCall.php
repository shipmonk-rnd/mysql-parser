<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Call of a function with a plain argument list.
 * A function with keywords in its call has a node of its own. Examples are CAST, TRIM and the aggregate functions.
 *
 * @api
 */
final class FunctionCall extends Expression
{

    /**
     * @param string           $name      upper-case function name without the schema
     * @param list<Expression> $arguments arguments in the source order. `SUBSTRING(a FROM b FOR c)` and `POSITION(a IN b)` give the same arguments as the form with commas.
     * @param string|null      $schema    schema of a stored function
     */
    public function __construct(
        public readonly string $name,
        public readonly array $arguments,
        public readonly ?string $schema = null,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return $this->arguments;
    }

}
