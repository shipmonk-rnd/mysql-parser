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
     * `!` binds stronger than `NOT`, but as strong as `NOT` with HIGH_NOT_PRECEDENCE
     */
    case LogicalNot = '!';

    case Not = 'NOT';
    case Binary = 'BINARY';

}
