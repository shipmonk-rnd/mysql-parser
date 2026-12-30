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
     * @param string           $writtenName   function name as written, without quotes and without the schema
     * @param list<Expression> $arguments     arguments in the source order. `SUBSTRING(a FROM b FOR c)` gives the same arguments as `SUBSTRING(a, b, c)`.
     *                                        An argument of a loadable function can be an AliasedArgument.
     * @param string|null      $schema        schema of a stored function
     * @param bool             $isKeywordCall true when the server reads the name as a keyword of its grammar: `VALUES(a)`, `NOW()`, `CURRENT_DATE`, `IF(a, b, c)`.
     *                                        This is always the built-in function.
     *                                        False when the server looks for a function with this name: `CONCAT(a)`, a call with a schema,
     *                                        and also a keyword
     *                                        that is not read as one: with quotes, e.g. `` `VALUES`(a) ``, or with a space for some names, e.g. `NOW ()` without IGNORE_SPACE.
     *                                        For most keywords, the server then finds only a stored function.
     */
    public function __construct(
        public readonly string $writtenName,
        public readonly array $arguments,
        public readonly ?string $schema,
        public readonly bool $isKeywordCall,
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
