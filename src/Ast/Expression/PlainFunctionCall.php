<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Call with a plain argument list: a built-in function without keywords in its call, a stored function or a loadable function
 *
 * @api
 */
final class PlainFunctionCall extends FunctionCall
{

    /**
     * @param string           $name        upper-case function name without the schema. LOCALTIME and other synonyms have the name of their main form.
     * @param string           $writtenName function name as written, without quotes
     * @param list<Expression> $arguments   arguments in the source order. `SUBSTRING(a FROM b FOR c)` gives the same arguments as `SUBSTRING(a, b, c)`.
     *                                      An argument of a loadable function can be an AliasedArgument.
     * @param string|null      $schema      schema of a stored function
     */
    public function __construct(
        string $name,
        public readonly string $writtenName,
        public readonly array $arguments,
        public readonly ?string $schema,
    )
    {
        parent::__construct($name);
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return $this->arguments;
    }

}
