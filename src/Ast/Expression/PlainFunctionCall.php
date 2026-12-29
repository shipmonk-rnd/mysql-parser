<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use function strtoupper;

/**
 * Call with a plain argument list: a built-in function without keywords in its call, a stored function or a loadable function.
 * A space before `(` or a schema also gives this class for a function with a class of its own, e.g. `COUNT (a)`:
 * without IGNORE_SPACE, the server then calls a stored function.
 * With IGNORE_SPACE, `COUNT (a)` is the same call as `COUNT(a)`, see ParserOptions::$ignoreSpace.
 *
 * @api
 */
final class PlainFunctionCall extends FunctionCall
{

    /**
     * @param string           $writtenName function name as written, without quotes and without the schema
     * @param list<Expression> $arguments   arguments in the source order. `SUBSTRING(a FROM b FOR c)` gives the same arguments as `SUBSTRING(a, b, c)`.
     *                                      An argument of a loadable function can be an AliasedArgument.
     * @param string|null      $schema      schema of a stored function
     */
    public function __construct(
        public readonly string $writtenName,
        public readonly array $arguments,
        public readonly ?string $schema,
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
