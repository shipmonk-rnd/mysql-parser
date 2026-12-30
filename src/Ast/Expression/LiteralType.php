<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
enum LiteralType
{

    case String;

    /**
     * Digits only, at most 18446744073709551615. The server reads a larger number as Decimal.
     */
    case Integer;

    case Decimal;
    case Float;
    case Hexadecimal;
    case Bit;
    case Null;
    case Boolean;

    /**
     * `DATE '2020-01-01'`
     */
    case Date;

    /**
     * `TIME '10:00:00'`
     */
    case Time;

    /**
     * `TIMESTAMP '2020-01-01 10:00:00'`
     */
    case Timestamp;

}
