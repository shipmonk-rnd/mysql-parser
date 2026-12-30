<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Call of a built-in function by a keyword of the grammar, e.g. `VALUES(a)`, `DEFAULT(a)`, `IF(a, b, c)`, `NOW()` or `CURRENT_DATE`.
 * With quotes around the name, the server does not read a keyword: `` `VALUES`(a) `` is a NamedFunctionCall.
 *
 * `SUBSTRING(a FROM b FOR c)` gives the same arguments as `SUBSTRING(a, b, c)`. The second argument of `DATE_ADD` can be an IntervalExpression.
 *
 * @api
 */
final class KeywordFunctionCall extends PlainFunctionCall
{

}
