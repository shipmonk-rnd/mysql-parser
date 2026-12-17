<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
enum LiteralType
{

    case String;
    case Integer;
    case Decimal;
    case Float;
    case Hexadecimal;
    case Bit;
    case Null;
    case Boolean;

    /**
     * DATE, TIME or TIMESTAMP followed by a string
     */
    case Temporal;

}
