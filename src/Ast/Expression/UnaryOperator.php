<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Operator of an UnaryOperation
 *
 * @api
 */
enum UnaryOperator: string
{

    case Minus = '-';
    case Plus = '+';
    case BitNot = '~';
    /**
     * `!` binds stronger than `NOT`
     */
    case LogicalNot = '!';

    case Not = 'NOT';
    case Binary = 'BINARY';

}
