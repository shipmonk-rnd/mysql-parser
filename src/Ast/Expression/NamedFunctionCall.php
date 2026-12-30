<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Call of a function that the server finds by its name: a built-in function without a keyword such as `CONCAT(a)`,
 * a stored function or a loadable function.
 *
 * A schema, quotes around the name, and for some names a space before `(` also give this class for a function with a class of its own.
 * The server then calls a stored function, e.g. for `s.count(a)`, `` `COUNT`(a) `` and `COUNT (a)`. See ParserOptions::$ignoreSpace for the space.
 *
 * @api
 */
final class NamedFunctionCall extends PlainFunctionCall
{

    /**
     * @param list<Expression> $arguments an argument of a loadable function can be an AliasedArgument
     * @param string|null      $schema    schema of a stored function
     */
    public function __construct(
        string $writtenName,
        array $arguments,
        public readonly ?string $schema,
    )
    {
        parent::__construct($writtenName, $arguments);
    }

}
