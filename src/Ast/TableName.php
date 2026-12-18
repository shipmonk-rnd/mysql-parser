<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast;

/**
 * Name of a table or a view.
 * `find(TableName::class)` also returns references to a common table expression.
 * It also returns aliases where the grammar accepts a table or an alias.
 *
 * @api
 */
final class TableName extends ObjectName
{

}
