<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast;

/**
 * Name of a stored program: a procedure, a function, a trigger or an event.
 *
 * The AST keeps this name as a node in these statements:
 * - CALL
 * - CREATE, ALTER and DROP of a stored program
 * - SHOW CREATE and SHOW ... CODE
 * - GRANT and REVOKE with ON PROCEDURE or ON FUNCTION
 *
 * A function call in an expression, for example `SELECT s.f(1)`, is a PlainFunctionCall.
 * It keeps the schema and the name as strings.
 *
 * @api
 */
final class StoredProgramName extends ObjectName
{

}
