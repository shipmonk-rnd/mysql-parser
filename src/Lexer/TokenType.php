<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Lexer;

/**
 * @internal
 */
enum TokenType
{

    /**
     * Unquoted identifier or keyword
     */
    case Word;

    /**
     * `identifier`, or "identifier" with ANSI_QUOTES
     */
    case QuotedIdentifier;

    /**
     * 'string', or "string" without ANSI_QUOTES
     */
    case String;

    /**
     * N'string'
     */
    case NationalString;

    /**
     * X'0F', 0x0F
     */
    case HexLiteral;

    /**
     * B'01', 0b01
     */
    case BitLiteral;

    case Integer;

    case Decimal;

    case Float;

    /**
     * ? or :name
     */
    case Placeholder;

    /**
     * Name directly after `@`: letters, digits, `.`, `_` and `$`, e.g. `a.b` in `@a.b` or `localhost` in `root@localhost`
     */
    case NameAfterAt;

    /**
     * Operator or punctuation
     */
    case Symbol;

    /**
     * Optimizer hint comment after SELECT, INSERT, REPLACE, UPDATE or DELETE
     */
    case OptimizerHint;

    case End;

}
