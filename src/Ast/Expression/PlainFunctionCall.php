<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use function strtoupper;

/**
 * Call with a plain argument list. The class tells how the server finds the function:
 *
 * - KeywordFunctionCall: the name is a keyword of the grammar, thus it is always the built-in function, e.g. `NOW()` or `VALUES(a)`
 * - NamedFunctionCall: the server looks for a function with this name, e.g. `CONCAT(a)`, `my_func(a)`, `s.f(a)` or `` `NOW`() ``
 *
 * @api
 */
abstract class PlainFunctionCall extends FunctionCall
{

    /**
     * @param string           $writtenName function name as written, without quotes and without the schema
     * @param list<Expression> $arguments   arguments in the source order
     */
    public function __construct(
        public readonly string $writtenName,
        public readonly array $arguments,
    )
    {
        parent::__construct(strtoupper($writtenName));
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return $this->arguments;
    }

}
