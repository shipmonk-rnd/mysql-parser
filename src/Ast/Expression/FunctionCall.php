<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\Query\WindowSpecification;

/**
 * @api
 */
final class FunctionCall extends Expression
{

    /**
     * @param string                          $name      upper-case function name without the schema
     * @param list<Expression>                $arguments expressions between the parentheses in the source order.
     *                                                   Keywords of a special call syntax (CAST, TRIM, EXTRACT, ...) are not kept.
     * @param string|null                     $schema    schema of a stored function
     * @param WindowSpecification|string|null $over      window specification or window name
     */
    public function __construct(
        public readonly string $name,
        public readonly array $arguments,
        public readonly ?string $schema = null,
        public readonly WindowSpecification|string|null $over = null,
    )
    {
    }

    public function getChildren(): array
    {
        return $this->over instanceof WindowSpecification
            ? [...$this->arguments, $this->over]
            : $this->arguments;
    }

}
