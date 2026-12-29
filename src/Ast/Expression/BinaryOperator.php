<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Operator of a BinaryOperation. Spellings with the same meaning are one case, see BinaryOperation::$symbol.
 *
 * @api
 */
enum BinaryOperator: string
{

    /**
     * `OR`, or `||` without PIPES_AS_CONCAT
     */
    case Or = 'OR';

    case Xor = 'XOR';
    /**
     * `AND` or `&&`
     */
    case And = 'AND';

    case Equal = '=';
    case NullSafeEqual = '<=>';
    /**
     * `<>` or `!=`
     */
    case NotEqual = '<>';

    case Less = '<';
    case LessOrEqual = '<=';
    case Greater = '>';
    case GreaterOrEqual = '>=';
    case SoundsLike = 'SOUNDS LIKE';
    case MemberOf = 'MEMBER OF';
    case BitOr = '|';
    case BitAnd = '&';
    case BitXor = '^';
    /**
     * `||` with PIPES_AS_CONCAT, see ParserOptions::$pipesAsConcat
     */
    case Concat = '||';
    case ShiftLeft = '<<';
    case ShiftRight = '>>';
    case Plus = '+';
    case Minus = '-';
    case Multiply = '*';
    case Divide = '/';
    case IntegerDivide = 'DIV';
    /**
     * `%` or `MOD`
     */
    case Modulo = '%';

    case JsonExtract = '->';
    case JsonExtractUnquoted = '->>';

}
