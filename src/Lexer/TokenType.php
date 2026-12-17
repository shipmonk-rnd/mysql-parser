<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Lexer;

enum TokenType
{

    /**
     * Unquoted identifier or keyword
     */
    case Word;

    /**
     * `identifier`
     */
    case QuotedIdentifier;

    /**
     * 'string' or "string"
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
     * @name, @'name', @`name`
     */
    case UserVariable;

    /**
     * @@name, @@global.name
     */
    case SystemVariable;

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
