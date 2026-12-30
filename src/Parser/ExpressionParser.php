<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Expression\AggregateFunction;
use ShipMonk\MySqlParser\Ast\Expression\AliasedArgument;
use ShipMonk\MySqlParser\Ast\Expression\Assignment;
use ShipMonk\MySqlParser\Ast\Expression\Asterisk;
use ShipMonk\MySqlParser\Ast\Expression\AtTimeZoneExpression;
use ShipMonk\MySqlParser\Ast\Expression\BetweenOperation;
use ShipMonk\MySqlParser\Ast\Expression\BinaryOperation;
use ShipMonk\MySqlParser\Ast\Expression\BinaryOperator;
use ShipMonk\MySqlParser\Ast\Expression\CaseBranch;
use ShipMonk\MySqlParser\Ast\Expression\CaseExpression;
use ShipMonk\MySqlParser\Ast\Expression\CastExpression;
use ShipMonk\MySqlParser\Ast\Expression\CharExpression;
use ShipMonk\MySqlParser\Ast\Expression\CollateExpression;
use ShipMonk\MySqlParser\Ast\Expression\ConvertUsingExpression;
use ShipMonk\MySqlParser\Ast\Expression\ExistsExpression;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\ExtractExpression;
use ShipMonk\MySqlParser\Ast\Expression\FulltextSearchMode;
use ShipMonk\MySqlParser\Ast\Expression\FunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\GetFormatExpression;
use ShipMonk\MySqlParser\Ast\Expression\GetFormatType;
use ShipMonk\MySqlParser\Ast\Expression\GroupConcatExpression;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\InOperation;
use ShipMonk\MySqlParser\Ast\Expression\IntervalExpression;
use ShipMonk\MySqlParser\Ast\Expression\IntervalUnit;
use ShipMonk\MySqlParser\Ast\Expression\IsOperation;
use ShipMonk\MySqlParser\Ast\Expression\JsonFallback;
use ShipMonk\MySqlParser\Ast\Expression\JsonFallbackKind;
use ShipMonk\MySqlParser\Ast\Expression\JsonValueExpression;
use ShipMonk\MySqlParser\Ast\Expression\LikeOperation;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\MatchAgainst;
use ShipMonk\MySqlParser\Ast\Expression\NthValueOrigin;
use ShipMonk\MySqlParser\Ast\Expression\NullTreatment;
use ShipMonk\MySqlParser\Ast\Expression\OdbcEscape;
use ShipMonk\MySqlParser\Ast\Expression\Parenthesized;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Expression\PlainAggregateFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\PlainFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\QuantifiedSubquery;
use ShipMonk\MySqlParser\Ast\Expression\RegexpOperation;
use ShipMonk\MySqlParser\Ast\Expression\RowExpression;
use ShipMonk\MySqlParser\Ast\Expression\Subquery;
use ShipMonk\MySqlParser\Ast\Expression\SubqueryQuantifier;
use ShipMonk\MySqlParser\Ast\Expression\SystemVariable;
use ShipMonk\MySqlParser\Ast\Expression\TimestampAddExpression;
use ShipMonk\MySqlParser\Ast\Expression\TimestampDiffExpression;
use ShipMonk\MySqlParser\Ast\Expression\TrimDirection;
use ShipMonk\MySqlParser\Ast\Expression\TrimExpression;
use ShipMonk\MySqlParser\Ast\Expression\TruthValue;
use ShipMonk\MySqlParser\Ast\Expression\UnaryOperation;
use ShipMonk\MySqlParser\Ast\Expression\UnaryOperator;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;
use ShipMonk\MySqlParser\Ast\Expression\VariableScope;
use ShipMonk\MySqlParser\Ast\Expression\WeightStringExpression;
use ShipMonk\MySqlParser\Ast\Expression\WindowFunction;
use ShipMonk\MySqlParser\Ast\Expression\WindowFunctionCall;
use ShipMonk\MySqlParser\Ast\Query\WindowSpecification;
use ShipMonk\MySqlParser\Lexer\Keywords;
use ShipMonk\MySqlParser\Lexer\Token;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function assert;
use function count;
use function implode;
use function strtolower;
use function strtoupper;
use function substr;

/**
 * Expressions (expr, bool_pri, predicate, bit_expr and simple_expr of the server grammar).
 *
 * @internal
 */
final class ExpressionParser
{

    private const SIMPLE_INTERVAL_UNITS = [
        'MICROSECOND' => true,
        'SECOND' => true,
        'MINUTE' => true,
        'HOUR' => true,
        'DAY' => true,
        'WEEK' => true,
        'MONTH' => true,
        'QUARTER' => true,
        'YEAR' => true,
    ];

    private const COMPARISON_OPERATORS = [
        '=' => BinaryOperator::Equal,
        '<=>' => BinaryOperator::NullSafeEqual,
        '<' => BinaryOperator::Less,
        '>' => BinaryOperator::Greater,
        '<=' => BinaryOperator::LessOrEqual,
        '>=' => BinaryOperator::GreaterOrEqual,
        '<>' => BinaryOperator::NotEqual,
        '!=' => BinaryOperator::NotEqual,
    ];

    private const BIT_OPERATOR_PRECEDENCE = [
        '|' => 1,
        '&' => 2,
        '<<' => 3,
        '>>' => 3,
        '+' => 4,
        '-' => 4,
        '*' => 5,
        '/' => 5,
        '%' => 5,
        'DIV' => 5,
        'MOD' => 5,
        '^' => 6,
    ];

    /**
     * Functions with a keyword name and a plain argument list. The grammar fixes the argument count: [min, max].
     */
    private const KEYWORD_FUNCTION_ARITY = [
        'DATE' => [1, 1],
        'DAY' => [1, 1],
        'HOUR' => [1, 1],
        'INSERT' => [4, 4],
        'LEFT' => [2, 2],
        'MINUTE' => [1, 1],
        'MONTH' => [1, 1],
        'RIGHT' => [2, 2],
        'SECOND' => [1, 1],
        'TIME' => [1, 1],
        'TIMESTAMP' => [1, 2],
        'USER' => [0, 0],
        'SESSION_USER' => [0, 0],
        'SYSTEM_USER' => [0, 0],
        'YEAR' => [1, 1],
        'ASCII' => [1, 1],
        'CHARSET' => [1, 1],
        'COALESCE' => [1, null],
        'COLLATION' => [1, 1],
        'DATABASE' => [0, 0],
        'IF' => [3, 3],
        'FORMAT' => [2, 3],
        'MICROSECOND' => [1, 1],
        'MOD' => [2, 2],
        'QUARTER' => [1, 1],
        'REPEAT' => [2, 2],
        'REPLACE' => [3, 3],
        'REVERSE' => [1, 1],
        'ROW_COUNT' => [0, 0],
        'TRUNCATE' => [2, 2],
        'WEEK' => [1, 2],
        'GEOMETRYCOLLECTION' => [0, null],
        'LINESTRING' => [1, null],
        'MULTILINESTRING' => [1, null],
        'MULTIPOINT' => [1, null],
        'MULTIPOLYGON' => [1, null],
        'POINT' => [2, 2],
        'POLYGON' => [1, null],
        'GROUPING' => [1, null],
    ];

    /**
     * Aggregate functions with one argument: name => is DISTINCT allowed
     */
    private const AGGREGATE_FUNCTIONS = [
        'AVG' => true,
        'BIT_AND' => false,
        'BIT_OR' => false,
        'BIT_XOR' => false,
        'JSON_ARRAYAGG' => false,
        'ST_COLLECT' => true,
        'MIN' => true,
        'MAX' => true,
        'STD' => false,
        'STDDEV' => false,
        'STDDEV_POP' => false,
        'VARIANCE' => false,
        'VAR_POP' => false,
        'STDDEV_SAMP' => false,
        'VAR_SAMP' => false,
        'SUM' => true,
    ];

    private const WINDOW_FUNCTIONS = [
        'ROW_NUMBER' => true,
        'RANK' => true,
        'DENSE_RANK' => true,
        'CUME_DIST' => true,
        'PERCENT_RANK' => true,
        'NTILE' => true,
        'LEAD' => true,
        'LAG' => true,
        'FIRST_VALUE' => true,
        'LAST_VALUE' => true,
        'NTH_VALUE' => true,
    ];

    /**
     * Functions callable without parentheses: name => takes an optional precision argument
     */
    private const NILADIC_FUNCTIONS = [
        'CURRENT_USER' => false,
        'CURRENT_DATE' => false,
        'UTC_DATE' => false,
        'CURRENT_TIME' => true,
        'CURRENT_TIMESTAMP' => true,
        'UTC_TIME' => true,
        'UTC_TIMESTAMP' => true,
    ];

    /**
     * Functions that need parentheses and take an optional precision argument only
     */
    private const PRECISION_FUNCTIONS = [
        'CURDATE' => false,
        'CURTIME' => true,
        'NOW' => true,
        'SYSDATE' => true,
    ];

    /**
     * Scope prefixes of `@@scope.name` in an expression
     */
    private const VARIABLE_SCOPES = [
        'global' => VariableScope::Global,
        'session' => VariableScope::Session,
        'local' => VariableScope::Session,
    ];

    /**
     * Scope prefixes of `@@scope.name` and scope keywords in the target of SET
     */
    private const SET_VARIABLE_SCOPES = [
        'global' => VariableScope::Global,
        'session' => VariableScope::Session,
        'local' => VariableScope::Session,
        'persist' => VariableScope::Persist,
        'persist_only' => VariableScope::PersistOnly,
    ];

    private readonly TokenStream $tokens;

    private readonly bool $pipesAsConcat;

    private readonly bool $highNotPrecedence;

    /**
     * Results of parseParenthesized() by token position: a guess that fails reads the same parentheses again.
     * An error is not here: no guess reads parentheses with an error again.
     *
     * @var array<int, array{Expression, int}>
     */
    private array $parenthesizedResults = [];

    /**
     * Results of parseIntervalValue() by token position: ADDDATE reads the interval again when `+` follows it.
     *
     * @var array<int, array{IntervalExpression, int}>
     */
    private array $intervalResults = [];

    public function __construct(
        private readonly ParserSession $session,
    )
    {
        $this->tokens = $session->tokens;
        $this->pipesAsConcat = $session->tokens->options->pipesAsConcat;
        $this->highNotPrecedence = $session->tokens->options->highNotPrecedence;
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseExpression(): Expression
    {
        $start = $this->tokens->getPosition();
        $left = $this->parseXorLevel();

        while (true) {
            $token = $this->tokens->peek();
            if (!($token->type === TokenType::Word && $token->upper === 'OR') && !($token->type === TokenType::Symbol && $token->text === '||' && !$this->pipesAsConcat)) {
                return $left;
            }

            $this->tokens->next();
            $right = $this->parseXorLevel();
            $left = $this->tokens->locate(new BinaryOperation($left, BinaryOperator::Or, $right, $token->upper), $start);
        }
    }

    /**
     * @return non-empty-list<Expression>
     *
     * @throws SqlSyntaxException
     */
    public function parseExpressionList(): array
    {
        $expressions = [];
        do {
            $expressions[] = $this->parseExpression();
        } while ($this->tokens->trySymbol(','));

        return $expressions;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseXorLevel(): Expression
    {
        $start = $this->tokens->getPosition();
        $left = $this->parseAndLevel();

        while ($this->tokens->tryKeyword('XOR')) {
            $right = $this->parseAndLevel();
            $left = $this->tokens->locate(new BinaryOperation($left, BinaryOperator::Xor, $right, 'XOR'), $start);
        }

        return $left;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseAndLevel(): Expression
    {
        $start = $this->tokens->getPosition();
        $left = $this->parseNotLevel();

        while (true) {
            $token = $this->tokens->peek();
            if (!($token->type === TokenType::Word && $token->upper === 'AND') && !($token->type === TokenType::Symbol && $token->text === '&&')) {
                return $left;
            }

            $this->tokens->next();
            $right = $this->parseNotLevel();
            $left = $this->tokens->locate(new BinaryOperation($left, BinaryOperator::And, $right, $token->upper), $start);
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseNotLevel(): Expression
    {
        $start = $this->tokens->getPosition();

        if (!$this->highNotPrecedence && $this->tokens->tryKeyword('NOT')) {
            return $this->tokens->locate(new UnaryOperation(UnaryOperator::Not, $this->parseNotLevel()), $start);
        }

        $operand = $this->parseBooleanPrimary();

        if ($this->tokens->isKeyword('IS')) {
            // IS [NOT] NULL was read by parseBooleanPrimary(), thus a truth value follows
            $this->tokens->next();
            $not = $this->tokens->tryKeyword('NOT');
            $value = TruthValue::from($this->tokens->expectAnyKeyword('TRUE', 'FALSE', 'UNKNOWN'));

            return $this->tokens->locate(new IsOperation($operand, $not, $value), $start);
        }

        return $operand;
    }

    /**
     * bool_pri: comparisons and IS [NOT] NULL
     *
     * @throws SqlSyntaxException
     */
    private function parseBooleanPrimary(): Expression
    {
        $start = $this->tokens->getPosition();
        $left = $this->parsePredicate();

        while (true) {
            $token = $this->tokens->peek();

            if ($token->type === TokenType::Word && $token->upper === 'IS') {
                $ahead = $this->tokens->isKeyword('NOT', 1) ? 2 : 1;
                if (!$this->tokens->isKeyword('NULL', $ahead)) {
                    return $left;
                }

                $this->tokens->skip($ahead + 1);
                $left = $this->tokens->locate(new IsOperation($left, $ahead === 2, TruthValue::Null), $start);
                continue;
            }

            if ($token->type !== TokenType::Symbol || !isset(self::COMPARISON_OPERATORS[$token->text])) {
                return $left;
            }

            $this->tokens->next();
            $operator = $token->text;

            $quantifierStart = $this->tokens->getPosition();
            // ANY and SOME are not reserved: without a parenthesis, they are names
            $quantifier = $operator !== '<=>' && $this->tokens->isSymbol('(', 1) ? $this->tokens->tryKeywordOf(SubqueryQuantifier::class) : null;
            if ($quantifier !== null) {
                $subquery = $this->session->queries->parseSubquery();
                $right = $this->tokens->locate(new QuantifiedSubquery($quantifier, $subquery), $quantifierStart);
            } else {
                $right = $this->parsePredicate();
            }

            $left = $this->tokens->locate(new BinaryOperation($left, self::COMPARISON_OPERATORS[$operator], $right, $operator), $start);
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parsePredicate(): Expression
    {
        $start = $this->tokens->getPosition();
        $left = $this->parseBitExpression();

        $token = $this->tokens->peek();
        if ($token->type !== TokenType::Word) {
            return $left;
        }

        $not = false;
        $keyword = $token->upper;
        if ($keyword === 'NOT') {
            $keyword = $this->tokens->peek(1)->type === TokenType::Word ? $this->tokens->peek(1)->upper : '';
            if ($keyword !== 'IN' && $keyword !== 'BETWEEN' && $keyword !== 'LIKE' && $keyword !== 'REGEXP') {
                return $left;
            }
            $not = true;
            $this->tokens->next();
        }

        switch ($keyword) {
            case 'IN':
                $this->tokens->next();

                return $this->tokens->locate(new InOperation($left, $not, $this->parseInItems()), $start);

            case 'BETWEEN':
                $this->tokens->next();
                $low = $this->parseBitExpression();
                $this->tokens->expectKeyword('AND');
                $high = $this->parsePredicate();

                return $this->tokens->locate(new BetweenOperation($left, $not, $low, $high), $start);

            case 'LIKE':
                $this->tokens->next();
                $pattern = $this->parseSimpleExpression();
                $escape = $this->tokens->tryKeyword('ESCAPE') ? $this->parseSimpleExpression() : null;

                return $this->tokens->locate(new LikeOperation($left, $not, $pattern, $escape), $start);

            case 'REGEXP':
                $this->tokens->next();
                $pattern = $this->parseBitExpression();

                return $this->tokens->locate(new RegexpOperation($left, $not, $pattern), $start);

            case 'SOUNDS':
                $this->tokens->next();
                $this->tokens->expectKeyword('LIKE');
                $right = $this->parseBitExpression();

                return $this->tokens->locate(new BinaryOperation($left, BinaryOperator::SoundsLike, $right, 'SOUNDS LIKE'), $start);

            case 'MEMBER':
                $this->tokens->next();
                $this->tokens->tryKeyword('OF');
                $this->tokens->expectSymbol('(');
                $right = $this->parseSimpleExpression();
                $this->tokens->expectSymbol(')');

                return $this->tokens->locate(new BinaryOperation($left, BinaryOperator::MemberOf, $right, 'MEMBER OF'), $start);

            default:
                return $left;
        }
    }

    /**
     * @return non-empty-list<Expression>|Subquery
     *
     * @throws SqlSyntaxException
     */
    private function parseInItems(): array|Subquery
    {
        if (!$this->tokens->isSymbol('(')) {
            throw $this->tokens->error("expected '('");
        }

        return $this->parseSubqueryOrList();
    }

    /**
     * bit_expr: arithmetic and bit operators
     *
     * @throws SqlSyntaxException
     */
    public function parseBitExpression(int $minPrecedence = 1): Expression
    {
        $start = $this->tokens->getPosition();
        $left = $this->parseSimpleExpression();

        while (true) {
            $token = $this->tokens->peek();
            $operator = $token->type === TokenType::Symbol ? $token->text : ($token->type === TokenType::Word ? $token->upper : '');
            $precedence = self::BIT_OPERATOR_PRECEDENCE[$operator] ?? 0;

            if ($precedence < $minPrecedence || $precedence === 0) {
                return $left;
            }

            $this->tokens->next();

            if (($operator === '+' || $operator === '-') && $this->tokens->isKeyword('INTERVAL') && !$this->isIntervalFunction()) {
                $right = $this->parseIntervalValue();
            } else {
                $right = $this->parseBitExpression($precedence + 1);
            }

            $left = $this->tokens->locate(new BinaryOperation($left, $operator === 'MOD' ? BinaryOperator::Modulo : BinaryOperator::from($operator), $right, $operator), $start);
        }
    }

    /**
     * simple_expr: operand with its prefix operators and COLLATE. With PIPES_AS_CONCAT, `||` can join more operands.
     *
     * @param bool $concatAllowed false for the operand of an operator that binds stronger than the `||` of PIPES_AS_CONCAT
     *
     * @throws SqlSyntaxException
     */
    public function parseSimpleExpression(bool $concatAllowed = true): Expression
    {
        $start = $this->tokens->getPosition();
        $expression = $this->parsePrimary();

        while ($this->tokens->tryKeyword('COLLATE')) {
            $collation = $this->tokens->expectIdentifierOrString('collation name');
            $expression = $this->tokens->locate(new CollateExpression($expression, $collation), $start);
        }

        while ($this->pipesAsConcat && $concatAllowed && $this->tokens->trySymbol('||')) {
            $right = $this->parseSimpleExpression(concatAllowed: false);
            $expression = $this->tokens->locate(new BinaryOperation($expression, BinaryOperator::Concat, $right, '||'), $start);
        }

        return $expression;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parsePrimary(): Expression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();

        switch ($token->type) {
            case TokenType::Word:
                return $this->parseWord($token);

            case TokenType::QuotedIdentifier:
                if ($tokens->isSymbol('(', 1)) {
                    return $this->parseGenericFunctionCall();
                }

                return $this->parseIdentifier();

            case TokenType::String:
            case TokenType::NationalString:
                return $this->parseStringLiteral();

            case TokenType::Integer:
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Integer, $token->text, null), $start);

            case TokenType::Decimal:
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Decimal, $token->text, null), $start);

            case TokenType::Float:
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Float, $token->text, null), $start);

            case TokenType::HexLiteral:
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Hexadecimal, $token->text, null), $start);

            case TokenType::BitLiteral:
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Bit, $token->text, null), $start);

            case TokenType::Placeholder:
                $tokens->next();

                return $tokens->locate(new Placeholder($token->text === '?' ? null : substr($token->text, 1)), $start);

            case TokenType::Symbol:
                switch ($token->upper) {
                    case '@':
                        if ($tokens->isDoubleAt()) {
                            return $this->parseSystemVariable(isSetTarget: false);
                        }
                        $variable = $this->parseUserVariable();
                        if ($tokens->trySymbol(':=')) {
                            return $tokens->locate(new Assignment($variable, $this->parseExpression()), $start);
                        }

                        return $variable;

                    case '(':
                        return $this->parseParenthesized();

                    case '-':
                    case '+':
                    case '~':
                    case '!':
                        $tokens->next();

                        return $tokens->locate(new UnaryOperation(UnaryOperator::from($token->upper), $this->parseSimpleExpression(concatAllowed: false)), $start);

                    case '{':
                        $tokens->next();
                        $identifier = $tokens->expectIdentifier();
                        $expression = $this->parseExpression();
                        $tokens->expectSymbol('}');

                        return $tokens->locate(new OdbcEscape($identifier, $expression), $start);

                    default:
                        throw $tokens->error('expected expression');
                }

            default:
                throw $tokens->error('expected expression');
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseWord(Token $token): Expression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $upper = $token->upper;
        $next = $tokens->peek(1);
        $hasParenthesis = $next->type === TokenType::Symbol && $next->text === '(';

        switch ($upper) {
            case 'NULL':
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Null, 'NULL', null), $start);

            case 'TRUE':
            case 'FALSE':
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Boolean, $upper, null), $start);

            case 'BINARY':
                $tokens->next();

                return $tokens->locate(new UnaryOperation(UnaryOperator::Binary, $this->parseSimpleExpression(concatAllowed: false)), $start);

            case 'NOT':
                if ($this->highNotPrecedence) {
                    $tokens->next();

                    return $tokens->locate(new UnaryOperation(UnaryOperator::Not, $this->parseSimpleExpression(concatAllowed: false)), $start);
                }
                break;

            case 'EXISTS':
                $tokens->next();

                return $tokens->locate(new ExistsExpression($this->session->queries->parseSubquery()), $start);

            case 'CASE':
                return $this->parseCase();

            case 'MATCH':
                return $this->parseMatch();

            case 'INTERVAL':
                return $this->parseIntervalOperand();

            case 'ROW':
                if ($hasParenthesis) {
                    $tokens->skip(2);
                    $items = $this->parseExpressionList();
                    if (count($items) < 2) {
                        throw $tokens->error("expected ','");
                    }
                    $tokens->expectSymbol(')');

                    return $tokens->locate(new RowExpression($items), $start);
                }
                break;

            case 'DEFAULT':
            case 'VALUES':
                if ($hasParenthesis) {
                    $tokens->skip(2);
                    $argument = $this->parseIdentifier(allowJsonOperator: false);
                    $tokens->expectSymbol(')');

                    return $tokens->locate(new PlainFunctionCall($token->text, [$argument], schema: null, isKeywordCall: true), $start);
                }
                break;

            default:
                break;
        }

        $literal = $this->tryParsePrefixedLiteral();
        if ($literal !== null) {
            return $literal;
        }
        if (Keywords::isCharsetIntroducer($token->text)) {
            throw $tokens->error('expected expression');
        }

        if ($hasParenthesis) {
            if (!Keywords::isFunctionName($upper) || $tokens->isCallParenthesis(1)) {
                $call = $this->tryParseSpecialFunctionCall($upper);
                if ($call !== null) {
                    return $call;
                }

                if (Keywords::isKeyword($upper)) {
                    throw $tokens->error('this keyword is not a function');
                }
            }

            return $this->parseGenericFunctionCall();
        }

        if (isset(self::NILADIC_FUNCTIONS[$upper])) {
            $tokens->next();

            return $tokens->locate(new PlainFunctionCall($token->text, [], schema: null, isKeywordCall: true), $start);
        }

        if (Keywords::isReserved($upper)) {
            throw $tokens->error('expected expression');
        }

        return $this->parseIdentifier();
    }

    /**
     * Literal with a word before it: `DATE 'text'`, `TIME 'text'`, `TIMESTAMP 'text'`, or a character set introducer
     */
    private function tryParsePrefixedLiteral(): ?Literal
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $prefix = $tokens->peek();
        $next = $tokens->peek(1);

        if ($next->type !== TokenType::String && $next->type !== TokenType::HexLiteral && $next->type !== TokenType::BitLiteral) {
            return null;
        }

        if ($next->type === TokenType::String) {
            $temporalType = match ($prefix->upper) {
                'DATE' => LiteralType::Date,
                'TIME' => LiteralType::Time,
                'TIMESTAMP' => LiteralType::Timestamp,
                default => null,
            };
            if ($temporalType !== null) {
                $tokens->skip(2);

                return $tokens->locate(new Literal($temporalType, $tokens->stringValue($next), null), $start);
            }
        }

        if (!Keywords::isCharsetIntroducer($prefix->text)) {
            return null;
        }

        $charset = strtolower(substr($prefix->text, 1));
        $tokens->next();
        if ($next->type === TokenType::String) {
            return $this->parseStringLiteral($start, $charset);
        }
        $tokens->next();

        return $tokens->locate(new Literal($next->type === TokenType::HexLiteral ? LiteralType::Hexadecimal : LiteralType::Bit, $next->text, $charset), $start);
    }

    private function parseStringLiteral(
        ?int $start = null,
        ?string $charset = null,
    ): Literal
    {
        $start ??= $this->tokens->getPosition();
        $token = $this->tokens->next();
        $value = $this->tokens->stringValue($token);
        if ($token->type === TokenType::NationalString) {
            $charset = 'utf8mb3'; // the national character set of the server
        }

        // adjacent strings are one literal
        while ($this->tokens->isType(TokenType::String)) {
            $value .= $this->tokens->stringValue($this->tokens->next());
        }

        return $this->tokens->locate(new Literal(LiteralType::String, $value, $charset), $start);
    }

    /**
     * Column reference: ident, ident.ident or ident.ident.ident, optionally followed by a JSON path operator.
     *
     * @return ($allowJsonOperator is true ? Expression : Identifier)
     *
     * @throws SqlSyntaxException
     */
    public function parseIdentifier(bool $allowJsonOperator = true): Expression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        if ($allowJsonOperator && $tokens->isSymbol('.', 1) && $tokens->isSymbol('(', 3) && $tokens->isIdentifier()) {
            return $this->parseQualifiedFunctionCall();
        }

        $parts = [$tokens->expectIdentifier('expression')];

        while (count($parts) < 3 && $tokens->isSymbol('.') && !$tokens->isSymbol('*', 1)) {
            $tokens->next();
            $parts[] = $tokens->expectIdentifierAfterDot();
        }

        $identifier = $tokens->locate(new Identifier($parts), $start);

        if ($allowJsonOperator && ($tokens->isSymbol('->') || $tokens->isSymbol('->>'))) {
            $operator = $tokens->next()->text;
            $pathStart = $tokens->getPosition();
            $path = $tokens->locate(new Literal(LiteralType::String, $tokens->expectString('JSON path'), null), $pathStart);

            return $tokens->locate(new BinaryOperation($identifier, BinaryOperator::from($operator), $path, $operator), $start);
        }

        return $identifier;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseParenthesized(): Expression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        $result = $this->parenthesizedResults[$start] ?? null;
        if ($result !== null) {
            $tokens->rewind($result[1]);

            return $result[0];
        }

        $content = $this->parseSubqueryOrList();
        if ($content instanceof Subquery) {
            $expression = $content;
        } elseif (count($content) === 1) {
            $expression = $tokens->locate(new Parenthesized($content[0]), $start);
        } else {
            $expression = $tokens->locate(new RowExpression($content), $start);
        }
        $this->parenthesizedResults[$start] = [$expression, $tokens->getPosition()];

        return $expression;
    }

    /**
     * Reads `(query)` or `(expression, ...)`.
     * `((` is ambiguous: `((SELECT 1) + 1)` is an expression and `((SELECT 1) UNION (SELECT 2))` is a query.
     *
     * @return Subquery|non-empty-list<Expression>
     *
     * @throws SqlSyntaxException
     */
    private function parseSubqueryOrList(): Subquery|array
    {
        $tokens = $this->tokens;

        if ($this->session->queries->isQueryStart(1)) {
            return $this->session->queries->parseSubquery();
        }

        $depth = 1;
        while ($tokens->isSymbol('(', $depth)) {
            $depth++;
        }

        $queryError = null;
        if ($depth > 1 && $this->session->queries->isQueryStart($depth)) {
            $position = $tokens->getPosition();
            try {
                return $this->session->queries->parseSubquery();
            } catch (SqlSyntaxException $queryError) {
                $tokens->rewind($position);
            }
        }

        try {
            $tokens->expectSymbol('(');
            $items = $this->parseExpressionList();
            $tokens->expectSymbol(')');
        } catch (SqlSyntaxException $expressionError) {
            throw $queryError !== null && $queryError->offset > $expressionError->offset ? $queryError : $expressionError;
        }

        return $items;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseCase(): CaseExpression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('CASE');

        $subject = $tokens->isKeyword('WHEN') ? null : $this->parseExpression();
        $branches = [];

        do {
            $branchStart = $tokens->getPosition();
            $tokens->expectKeyword('WHEN');
            $when = $this->parseExpression();
            $tokens->expectKeyword('THEN');
            $branches[] = $tokens->locate(new CaseBranch($when, $this->parseExpression()), $branchStart);
        } while ($tokens->isKeyword('WHEN'));

        $else = $tokens->tryKeyword('ELSE') ? $this->parseExpression() : null;
        $tokens->expectKeyword('END');

        return $tokens->locate(new CaseExpression($subject, $branches, $else), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseMatch(): MatchAgainst
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('MATCH');

        $hasParenthesis = $tokens->trySymbol('(');
        $columns = [];
        do {
            $columns[] = $this->parseIdentifier(allowJsonOperator: false);
        } while ($tokens->trySymbol(','));
        if ($hasParenthesis) {
            $tokens->expectSymbol(')');
        }

        $tokens->expectKeyword('AGAINST');
        $tokens->expectSymbol('(');
        $against = $this->parseBitExpression();

        $mode = null;
        if ($tokens->tryKeyword('IN')) {
            if ($tokens->tryKeyword('BOOLEAN')) {
                $tokens->expectKeyword('MODE');
                $mode = FulltextSearchMode::Boolean;
            } else {
                $tokens->expectKeywords('NATURAL', 'LANGUAGE', 'MODE');
                $mode = FulltextSearchMode::NaturalLanguage;
            }
        }
        if ($mode !== FulltextSearchMode::Boolean && $tokens->tryKeyword('WITH')) {
            $tokens->expectKeywords('QUERY', 'EXPANSION');
            $mode = FulltextSearchMode::QueryExpansion;
        }

        $tokens->expectSymbol(')');

        return $tokens->locate(new MatchAgainst($columns, $against, $mode), $start);
    }

    /**
     * The function `INTERVAL(expr, expr, ...)` or the date addition `INTERVAL expr unit + expr`.
     * The right operand of the date addition is a full expression, but it ends before AND, OR and XOR.
     *
     * @throws SqlSyntaxException
     */
    private function parseIntervalOperand(): Expression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        if ($this->isIntervalFunction()) {
            $writtenName = $tokens->next()->text;
            $list = $this->parseParenthesized();
            assert($list instanceof RowExpression);

            return $tokens->locate(new PlainFunctionCall($writtenName, $list->items, schema: null, isKeywordCall: true), $start);
        }

        $interval = $this->parseIntervalValue();
        $tokens->expectSymbol('+');
        $right = $this->parseNotLevel();

        return $tokens->locate(new BinaryOperation($interval, BinaryOperator::Plus, $right, '+'), $start);
    }

    /**
     * Is the current INTERVAL the function: a list of two or more expressions in parentheses follows it.
     * The server decides this at the first comma, thus a unit after the list does not make it a date interval.
     *
     * @throws SqlSyntaxException
     */
    private function isIntervalFunction(): bool
    {
        if (!$this->tokens->isSymbol('(', 1)) {
            return false;
        }

        $position = $this->tokens->getPosition();
        $this->tokens->next();
        $content = $this->parseParenthesized();
        $this->tokens->rewind($position);

        return $content instanceof RowExpression;
    }

    /**
     * Does the NOW() form start at the current token: CURRENT_TIMESTAMP, LOCALTIME, LOCALTIMESTAMP or NOW(
     */
    public function isNow(): bool
    {
        $token = $this->tokens->peek();
        if ($token->type !== TokenType::Word) {
            return false;
        }
        if ($token->upper === 'CURRENT_TIMESTAMP') {
            return true;
        }

        return $token->upper === 'NOW' && $this->tokens->isCallParenthesis(1);
    }

    /**
     * now: CURRENT_TIMESTAMP [([precision])] or NOW([precision])
     *
     * @throws SqlSyntaxException
     */
    public function parseNow(): PlainFunctionCall
    {
        $tokens = $this->tokens;
        if (!$this->isNow()) {
            throw $tokens->error('expected CURRENT_TIMESTAMP');
        }

        $name = $tokens->peek()->upper;
        if ($tokens->isSymbol('(', 1)) {
            $call = $this->tryParseSpecialFunctionCall($name);
            assert($call instanceof PlainFunctionCall);

            return $call;
        }

        $start = $tokens->getPosition();
        $writtenName = $tokens->next()->text;

        return $tokens->locate(new PlainFunctionCall($writtenName, [], schema: null, isKeywordCall: true), $start);
    }

    /**
     * ulong_num: integer, decimal, float or hexadecimal number
     *
     * @throws SqlSyntaxException
     */
    private function expectNumber(): string
    {
        $token = $this->tokens->peek();
        $isNumber = $token->type === TokenType::Integer
            || $token->type === TokenType::Decimal
            || $token->type === TokenType::Float
            || $token->type === TokenType::HexLiteral;
        if (!$isNumber) {
            throw $this->tokens->error('expected number');
        }
        $this->tokens->next();

        return $token->text;
    }

    /**
     * `INTERVAL expr unit` as a function argument or a window frame bound
     *
     * @throws SqlSyntaxException
     */
    public function parseIntervalValue(): IntervalExpression
    {
        $start = $this->tokens->getPosition();
        $result = $this->intervalResults[$start] ?? null;
        if ($result !== null) {
            $this->tokens->rewind($result[1]);

            return $result[0];
        }

        $this->tokens->expectKeyword('INTERVAL');
        $value = $this->parseExpression();
        $unit = $this->tokens->tryKeywordOf(IntervalUnit::class);
        if ($unit === null) {
            throw $this->tokens->error('expected interval unit');
        }

        $interval = $this->tokens->locate(new IntervalExpression($value, $unit), $start);
        $this->intervalResults[$start] = [$interval, $this->tokens->getPosition()];

        return $interval;
    }

    /**
     * Function call `name(expr [alias], ...)` or `schema.name(expr, ...)`
     *
     * @throws SqlSyntaxException
     */
    private function parseGenericFunctionCall(): PlainFunctionCall
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $name = TokenStream::identifierName($tokens->next());
        $tokens->expectSymbol('(');

        $arguments = [];
        if (!$tokens->isSymbol(')')) {
            do {
                $argumentStart = $tokens->getPosition();
                $argument = $this->parseExpression();
                $alias = $this->session->queries->tryParseAlias(allowString: true);
                $arguments[] = $alias === null ? $argument : $tokens->locate(new AliasedArgument($argument, $alias), $argumentStart);
            } while ($tokens->trySymbol(','));
        }
        $tokens->expectSymbol(')');

        return $tokens->locate(new PlainFunctionCall($name, $arguments, schema: null, isKeywordCall: false), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseQualifiedFunctionCall(): PlainFunctionCall
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $schema = $tokens->expectIdentifier();
        $tokens->expectSymbol('.');
        $name = $tokens->expectIdentifierAfterDot();
        $tokens->expectSymbol('(');
        $arguments = $tokens->isSymbol(')') ? [] : $this->parseExpressionList();
        $tokens->expectSymbol(')');

        return $tokens->locate(new PlainFunctionCall($name, $arguments, $schema, isKeywordCall: false), $start);
    }

    /**
     * Reads a function whose call syntax the grammar defines by its name. The current token is the name and `(` follows.
     *
     * @return FunctionCall|null null when the name has no rule of its own
     *
     * @throws SqlSyntaxException
     */
    private function tryParseSpecialFunctionCall(string $name): ?FunctionCall
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $writtenName = $tokens->peek()->text;

        if (isset(self::KEYWORD_FUNCTION_ARITY[$name])) {
            [$min, $max] = self::KEYWORD_FUNCTION_ARITY[$name];
            $tokens->skip(2);
            $arguments = $tokens->isSymbol(')') ? [] : $this->parseExpressionList();
            $argumentCount = count($arguments);
            if ($argumentCount < $min) {
                throw $tokens->error('expected more arguments');
            }
            if ($max !== null && $argumentCount > $max) {
                throw $tokens->error('too many arguments');
            }
            $tokens->expectSymbol(')');

            return $tokens->locate(new PlainFunctionCall($writtenName, $arguments, schema: null, isKeywordCall: true), $start);
        }

        if (isset(self::AGGREGATE_FUNCTIONS[$name])) {
            $tokens->skip(2);
            $distinct = self::AGGREGATE_FUNCTIONS[$name] && $tokens->tryKeyword('DISTINCT');
            if (!$distinct) {
                $tokens->tryKeyword('ALL');
            }
            $arguments = [$this->parseExpression()];
            $tokens->expectSymbol(')');

            return $tokens->locate(new PlainAggregateFunctionCall(AggregateFunction::from($name), $distinct, $arguments, $this->tryParseOver()), $start);
        }

        if (isset(self::WINDOW_FUNCTIONS[$name])) {
            return $this->parseWindowFunction($name);
        }

        if (isset(self::NILADIC_FUNCTIONS[$name]) || isset(self::PRECISION_FUNCTIONS[$name])) {
            $takesPrecision = self::NILADIC_FUNCTIONS[$name] ?? self::PRECISION_FUNCTIONS[$name] ?? false;
            $tokens->skip(2);
            $arguments = [];
            if ($takesPrecision && $tokens->isType(TokenType::Integer)) {
                $argumentStart = $tokens->getPosition();
                $arguments[] = $tokens->locate(new Literal(LiteralType::Integer, $tokens->next()->text, null), $argumentStart);
            }
            $tokens->expectSymbol(')');

            return $tokens->locate(new PlainFunctionCall($writtenName, $arguments, schema: null, isKeywordCall: true), $start);
        }

        switch ($name) {
            case 'COUNT':
                $tokens->skip(2);
                $distinct = $tokens->tryKeyword('DISTINCT');
                if ($distinct) {
                    $arguments = $this->parseExpressionList();
                } else {
                    $tokens->tryKeyword('ALL');
                    if ($tokens->isSymbol('*')) {
                        $asteriskStart = $tokens->getPosition();
                        $tokens->next();
                        $arguments = [$tokens->locate(new Asterisk([]), $asteriskStart)];
                    } else {
                        $arguments = [$this->parseExpression()];
                    }
                }
                $tokens->expectSymbol(')');

                return $tokens->locate(new PlainAggregateFunctionCall(AggregateFunction::from($name), $distinct, $arguments, $this->tryParseOver()), $start);

            case 'JSON_OBJECTAGG':
                $tokens->skip(2);
                $tokens->tryKeyword('ALL');
                $arguments = [$this->parseExpression()];
                $tokens->expectSymbol(',');
                $tokens->tryKeyword('ALL');
                $arguments[] = $this->parseExpression();
                $tokens->expectSymbol(')');

                return $tokens->locate(new PlainAggregateFunctionCall(AggregateFunction::from($name), distinct: false, arguments: $arguments, over: $this->tryParseOver()), $start);

            case 'GROUP_CONCAT':
                $tokens->skip(2);
                $distinct = $tokens->tryKeyword('DISTINCT');
                $arguments = $this->parseExpressionList();
                $orderBy = [];
                if ($tokens->tryKeyword('ORDER')) {
                    $tokens->expectKeyword('BY');
                    $orderBy = $this->session->queries->parseOrderList();
                }
                $separator = $tokens->tryKeyword('SEPARATOR') ? $this->parseSeparator() : null;
                $tokens->expectSymbol(')');

                return $tokens->locate(new GroupConcatExpression($distinct, $arguments, $orderBy, $separator, $this->tryParseOver()), $start);

            case 'CAST':
                return $this->parseCast();

            case 'CONVERT':
                $tokens->skip(2);
                $expression = $this->parseExpression();
                if ($tokens->tryKeyword('USING')) {
                    $charset = $this->parseCharsetName();
                    $tokens->expectSymbol(')');

                    return $tokens->locate(new ConvertUsingExpression($expression, $charset), $start);
                }
                $tokens->expectSymbol(',');
                $type = $this->parseCastType();
                $tokens->expectSymbol(')');

                return $tokens->locate(new CastExpression('CONVERT', $expression, $type, array: false), $start);

            case 'CHAR':
                $tokens->skip(2);
                $codes = $this->parseExpressionList();
                $charset = $tokens->tryKeyword('USING') ? $this->parseCharsetName() : null;
                $tokens->expectSymbol(')');

                return $tokens->locate(new CharExpression($codes, $charset), $start);

            case 'TRIM':
                $tokens->skip(2);
                $direction = $tokens->tryKeywordOf(TrimDirection::class);
                $removed = $direction !== null && $tokens->isKeyword('FROM') ? null : $this->parseExpression();
                if ($direction === null && !$tokens->isKeyword('FROM')) {
                    $expression = $removed;
                    $removed = null;
                } else {
                    $tokens->expectKeyword('FROM');
                    $expression = $this->parseExpression();
                }
                $tokens->expectSymbol(')');

                return $tokens->locate(new TrimExpression($direction, $removed, $expression), $start);

            case 'SUBSTRING':
            case 'SUBSTR':
            case 'MID':
                $tokens->skip(2);
                $arguments = [$this->parseExpression()];
                if ($tokens->tryKeyword('FROM')) {
                    $arguments[] = $this->parseExpression();
                    if ($tokens->tryKeyword('FOR')) {
                        $arguments[] = $this->parseExpression();
                    }
                } else {
                    $tokens->expectSymbol(',');
                    $arguments[] = $this->parseExpression();
                    if ($tokens->trySymbol(',')) {
                        $arguments[] = $this->parseExpression();
                    }
                }
                $tokens->expectSymbol(')');

                return $tokens->locate(new PlainFunctionCall($writtenName, $arguments, schema: null, isKeywordCall: true), $start);

            case 'EXTRACT':
                $tokens->skip(2);
                $unit = $tokens->tryKeywordOf(IntervalUnit::class);
                if ($unit === null) {
                    throw $tokens->error('expected interval unit');
                }
                $tokens->expectKeyword('FROM');
                $expression = $this->parseExpression();
                $tokens->expectSymbol(')');

                return $tokens->locate(new ExtractExpression($unit, $expression), $start);

            case 'POSITION':
                $tokens->skip(2);
                $arguments = [$this->parseBitExpression()];
                $tokens->expectKeyword('IN');
                $arguments[] = $this->parseExpression();
                $tokens->expectSymbol(')');

                return $tokens->locate(new PlainFunctionCall($writtenName, $arguments, schema: null, isKeywordCall: true), $start);

            case 'GET_FORMAT':
                $tokens->skip(2);
                $type = $tokens->expectAnyKeyword('DATE', 'TIME', 'TIMESTAMP', 'DATETIME');
                $tokens->expectSymbol(',');
                $format = $this->parseExpression();
                $tokens->expectSymbol(')');

                return $tokens->locate(new GetFormatExpression(GetFormatType::tryFrom($type) ?? GetFormatType::Datetime, $format), $start);

            case 'TIMESTAMPADD':
            case 'TIMESTAMPDIFF':
                $tokens->skip(2);
                $unit = isset(self::SIMPLE_INTERVAL_UNITS[$tokens->peek()->upper]) ? $tokens->tryKeywordOf(IntervalUnit::class) : null;
                if ($unit === null) {
                    throw $tokens->error('expected interval unit');
                }
                $tokens->expectSymbol(',');
                $first = $this->parseExpression();
                $tokens->expectSymbol(',');
                $second = $this->parseExpression();
                $tokens->expectSymbol(')');

                return $tokens->locate(
                    $name === 'TIMESTAMPADD'
                        ? new TimestampAddExpression($unit, $first, $second)
                        : new TimestampDiffExpression($unit, $first, $second),
                    $start,
                );

            case 'ADDDATE':
            case 'SUBDATE':
            case 'DATE_ADD':
            case 'DATE_SUB':
                $tokens->skip(2);
                $arguments = [$this->parseExpression()];
                $tokens->expectSymbol(',');
                if ($tokens->isKeyword('INTERVAL')) {
                    $arguments[] = $this->parseIntervalArgument($name === 'ADDDATE' || $name === 'SUBDATE');
                } elseif ($name === 'ADDDATE' || $name === 'SUBDATE') {
                    $arguments[] = $this->parseExpression();
                } else {
                    throw $tokens->error('expected INTERVAL');
                }
                $tokens->expectSymbol(')');

                return $tokens->locate(new PlainFunctionCall($writtenName, $arguments, schema: null, isKeywordCall: true), $start);

            case 'WEIGHT_STRING':
                $tokens->skip(2);
                $expression = $this->parseExpression();
                $type = null;
                $numbers = null;
                if ($tokens->tryKeyword('AS')) {
                    $type = $this->parseWeightStringType();
                } elseif ($tokens->trySymbol(',')) {
                    $length = $this->expectNumber();
                    $tokens->expectSymbol(',');
                    $weights = $this->expectNumber();
                    $tokens->expectSymbol(',');
                    $numbers = [$length, $weights, $this->expectNumber()];
                }
                $tokens->expectSymbol(')');

                return $tokens->locate(new WeightStringExpression($expression, $type, $numbers), $start);

            case 'JSON_VALUE':
                $tokens->skip(2);
                $document = $this->parseSimpleExpression();
                $tokens->expectSymbol(',');
                $path = $this->parseTextLiteral('JSON path');
                $returning = $tokens->tryKeyword('RETURNING') ? $this->parseCastType() : null;
                [$onEmpty, $onError] = $this->parseJsonOnEmptyOrError(errorFirstAllowed: false);
                $tokens->expectSymbol(')');

                return $tokens->locate(new JsonValueExpression($document, $path, $returning, $onEmpty, $onError), $start);

            default:
                return null;
        }
    }

    /**
     * `CAST(expression [AT LOCAL] AS type [ARRAY])` or `CAST(expression AT TIME ZONE [INTERVAL] 'zone' AS DATETIME[(precision)])`
     *
     * @throws SqlSyntaxException
     */
    private function parseCast(): CastExpression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->skip(2);
        $expressionStart = $tokens->getPosition();
        $expression = $this->parseExpression();

        if ($tokens->tryKeyword('AT')) {
            if (!$tokens->tryKeyword('LOCAL')) {
                $tokens->expectKeywords('TIME', 'ZONE');
                $tokens->tryKeyword('INTERVAL');
                $timeZoneStart = $tokens->getPosition();
                $timeZone = $tokens->locate(new Literal(LiteralType::String, $tokens->expectString('time zone'), null), $timeZoneStart);
                $expression = $tokens->locate(new AtTimeZoneExpression($expression, $timeZone), $expressionStart);
                $tokens->expectKeyword('AS');
                $typeStart = $tokens->getPosition();
                $tokens->expectKeyword('DATETIME');
                $precision = $this->tryParseDatetimePrecision();
                $type = $tokens->locate(new DataType('DATETIME', $precision, values: [], attributes: [], charset: null), $typeStart);
                $tokens->expectSymbol(')');

                return $tokens->locate(new CastExpression('CAST', $expression, $type, array: false), $start);
            }
            $expression = $tokens->locate(new AtTimeZoneExpression($expression, timeZone: null), $expressionStart);
        }

        $tokens->expectKeyword('AS');
        $type = $this->parseCastType();
        $isArray = $tokens->tryKeyword('ARRAY');
        $tokens->expectSymbol(')');

        return $tokens->locate(new CastExpression('CAST', $expression, $type, $isArray), $start);
    }

    /**
     * `CHAR(length)` or `BINARY(length)`
     *
     * @throws SqlSyntaxException
     */
    private function parseWeightStringType(): DataType
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $name = $tokens->expectAnyKeyword('CHAR', 'BINARY');
        $tokens->expectSymbol('(');
        $length = $tokens->isType(TokenType::HexLiteral) ? $tokens->next()->text : $tokens->expectUnsignedInteger('length');
        $tokens->expectSymbol(')');

        return $tokens->locate(new DataType($name, [$length], values: [], attributes: [], charset: null), $start);
    }

    /**
     * text_string: one string, hexadecimal or bit literal. The server does not join adjacent strings here.
     *
     * @throws SqlSyntaxException
     */
    private function parseSeparator(): Literal
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();

        if ($token->type === TokenType::String) {
            $literal = new Literal(LiteralType::String, $tokens->stringValue($token), null);
        } elseif ($token->type === TokenType::HexLiteral) {
            $literal = new Literal(LiteralType::Hexadecimal, $token->text, null);
        } elseif ($token->type === TokenType::BitLiteral) {
            $literal = new Literal(LiteralType::Bit, $token->text, null);
        } else {
            throw $tokens->error('expected separator string');
        }
        $tokens->next();

        return $tokens->locate($literal, $start);
    }

    /**
     * The interval argument of ADDDATE, SUBDATE, DATE_ADD and DATE_SUB.
     * In ADDDATE and SUBDATE, it can also be an expression that starts with INTERVAL: `INTERVAL(a, b)` or `INTERVAL 1 DAY + a`.
     *
     * @throws SqlSyntaxException
     */
    private function parseIntervalArgument(bool $expressionAllowed): Expression
    {
        if (!$expressionAllowed) {
            return $this->parseIntervalValue();
        }

        if (!$this->isIntervalFunction()) {
            $position = $this->tokens->getPosition();
            $interval = $this->parseIntervalValue();
            if (!$this->tokens->isSymbol('+')) {
                return $interval;
            }
            $this->tokens->rewind($position);
        }

        return $this->parseExpression();
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseWindowFunction(string $name): WindowFunctionCall
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->skip(2);
        $arguments = [];

        switch ($name) {
            case 'NTILE':
                $arguments[] = $this->parseStableInteger();
                break;

            case 'LEAD':
            case 'LAG':
                $arguments[] = $this->parseExpression();
                if ($tokens->trySymbol(',')) {
                    $arguments[] = $this->parseStableInteger();
                    if ($tokens->trySymbol(',')) {
                        $arguments[] = $this->parseExpression();
                    }
                }
                break;

            case 'FIRST_VALUE':
            case 'LAST_VALUE':
                $arguments[] = $this->parseExpression();
                break;

            case 'NTH_VALUE':
                $arguments[] = $this->parseExpression();
                $tokens->expectSymbol(',');
                $arguments[] = $this->parseSimpleExpression();
                break;

            default:
                break;
        }

        $tokens->expectSymbol(')');

        $origin = $name === 'NTH_VALUE' && $tokens->tryKeyword('FROM')
            ? $tokens->expectKeywordOf(NthValueOrigin::class)
            : null;
        $nullTreatment = null;
        if ($name === 'LEAD' || $name === 'LAG' || $name === 'FIRST_VALUE' || $name === 'LAST_VALUE' || $name === 'NTH_VALUE') {
            $nullTreatment = $tokens->tryKeywordOf(NullTreatment::class);
            if ($nullTreatment !== null) {
                $tokens->expectKeyword('NULLS');
            }
        }

        $over = $this->tryParseOver();
        if ($over === null) {
            throw $tokens->error('expected OVER');
        }

        return $tokens->locate(new WindowFunctionCall(WindowFunction::from($name), $arguments, $origin, $nullTreatment, $over), $start);
    }

    /**
     * stable_integer: integer literal, placeholder, identifier or user variable
     *
     * @throws SqlSyntaxException
     */
    private function parseStableInteger(): Expression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();

        switch ($token->type) {
            case TokenType::Integer:
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Integer, $token->text, null), $start);

            case TokenType::Placeholder:
                $tokens->next();

                return $tokens->locate(new Placeholder($token->text === '?' ? null : substr($token->text, 1)), $start);

            default:
                if ($tokens->isSingleAt()) {
                    return $this->parseUserVariable();
                }

                return $tokens->locate(new Identifier([$tokens->expectIdentifier('integer')]), $start);
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    private function tryParseOver(): WindowSpecification|string|null
    {
        $tokens = $this->tokens;
        if (!$tokens->tryKeyword('OVER')) {
            return null;
        }

        return $tokens->isSymbol('(')
            ? $this->session->queries->parseWindowSpecification(name: null)
            : $tokens->expectIdentifier('window name');
    }

    /**
     * cast_type of the server grammar
     *
     * @throws SqlSyntaxException
     */
    public function parseCastType(): DataType
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();
        $name = strtoupper($token->text);
        $parameters = [];
        $attributes = [];
        $charset = null;

        switch ($token->type === TokenType::Word ? $token->upper : '') {
            case 'BINARY':
            case 'NCHAR':
            case 'FLOAT':
                $tokens->next();
                $parameters = $this->tryParseLength();
                break;

            case 'CHAR':
                $tokens->next();
                $parameters = $this->tryParseLength();
                [$attributes, $charset] = $this->session->dataTypes->tryParseCharsetWithBinary();
                break;

            case 'NATIONAL':
                $tokens->next();
                $tokens->expectKeyword('CHAR');
                $name .= ' CHAR';
                $parameters = $this->tryParseLength();
                break;

            case 'SIGNED':
            case 'UNSIGNED':
                $tokens->next();
                $tokens->tryKeyword('INT');
                break;

            case 'DATE':
            case 'YEAR':
            case 'JSON':
            case 'REAL':
            case 'POINT':
            case 'LINESTRING':
            case 'POLYGON':
            case 'MULTIPOINT':
            case 'MULTILINESTRING':
            case 'MULTIPOLYGON':
            case 'GEOMETRYCOLLECTION':
                $tokens->next();
                break;

            case 'TIME':
            case 'DATETIME':
                $tokens->next();
                $parameters = $this->tryParseDatetimePrecision();
                break;

            case 'DECIMAL':
                $tokens->next();
                if (!$tokens->isSymbol('(') || !$tokens->isSymbol(',', 2)) {
                    $parameters = $this->tryParseLength();
                    break;
                }
                $tokens->expectSymbol('(');
                $parameters[] = $tokens->expectUnsignedInteger('precision');
                $tokens->expectSymbol(',');
                $parameters[] = $tokens->expectUnsignedInteger('scale');
                $tokens->expectSymbol(')');
                break;

            case 'DOUBLE':
                $tokens->next();
                if ($tokens->tryKeyword('PRECISION')) {
                    $name .= ' PRECISION';
                }
                break;

            default:
                throw $tokens->error('expected data type');
        }

        return $tokens->locate(new DataType($name, $parameters, values: [], attributes: $attributes, charset: $charset), $start);
    }

    /**
     * `(length)`: the grammar accepts an integer or a decimal number
     *
     * @return list<string>
     *
     * @throws SqlSyntaxException
     */
    private function tryParseLength(): array
    {
        $tokens = $this->tokens;
        if (!$tokens->trySymbol('(')) {
            return [];
        }

        $token = $tokens->peek();
        if ($token->type !== TokenType::Integer && $token->type !== TokenType::Decimal) {
            throw $tokens->error('expected length');
        }
        $tokens->next();
        $tokens->expectSymbol(')');

        return [$token->text];
    }

    /**
     * @return list<string>
     *
     * @throws SqlSyntaxException
     */
    private function tryParseDatetimePrecision(): array
    {
        $tokens = $this->tokens;
        if (!$tokens->trySymbol('(')) {
            return [];
        }

        $precision = $tokens->expectUnsignedInteger('precision');
        $tokens->expectSymbol(')');

        return [$precision];
    }

    /**
     * charset_name: identifier, string or BINARY
     *
     * @throws SqlSyntaxException
     */
    public function parseCharsetName(): string
    {
        if ($this->tokens->tryKeyword('BINARY')) {
            return 'binary';
        }

        return $this->tokens->expectIdentifierOrString('character set name');
    }

    /**
     * [{ERROR | NULL | DEFAULT literal} ON EMPTY] [{ERROR | NULL | DEFAULT literal} ON ERROR]
     *
     * @param bool $errorFirstAllowed JSON_TABLE accepts ON ERROR before ON EMPTY
     * @return array{JsonFallback|null, JsonFallback|null} ON EMPTY and ON ERROR
     *
     * @throws SqlSyntaxException
     */
    public function parseJsonOnEmptyOrError(bool $errorFirstAllowed): array
    {
        $tokens = $this->tokens;
        $onEmpty = null;
        $onError = null;

        while (true) {
            $start = $tokens->getPosition();
            $kind = $tokens->tryKeywordOf(JsonFallbackKind::class);
            if ($kind === null) {
                return [$onEmpty, $onError];
            }

            $default = $kind === JsonFallbackKind::Default ? $this->parseSignedLiteral() : null;
            $tokens->expectKeyword('ON');
            $isEmpty = $tokens->expectAnyKeyword('EMPTY', 'ERROR') === 'EMPTY';

            $isRepeated = ($isEmpty ? $onEmpty : $onError) !== null;
            $isWrongOrder = $isEmpty && $onError !== null && !$errorFirstAllowed;
            if ($isRepeated || $isWrongOrder) {
                $tokens->rewind($tokens->getPosition() - 1);

                throw $tokens->error('unexpected clause');
            }

            $fallback = $tokens->locate(new JsonFallback($kind, $default), $start);
            if ($isEmpty) {
                $onEmpty = $fallback;
            } else {
                $onError = $fallback;
            }
        }
    }

    /**
     * text_literal: string with an optional character set introducer
     *
     * @throws SqlSyntaxException
     */
    public function parseTextLiteral(string $what): Literal
    {
        $tokens = $this->tokens;
        $token = $tokens->peek();
        $isIntroducer = $token->type === TokenType::Word
            && Keywords::isCharsetIntroducer($token->text)
            && $tokens->isType(TokenType::String, 1);

        if ($token->type !== TokenType::String && $token->type !== TokenType::NationalString && !$isIntroducer) {
            throw $tokens->error("expected {$what}");
        }

        return $this->parseLiteral();
    }

    /**
     * literal: string, number, temporal, TRUE, FALSE, hexadecimal or bit literal
     *
     * @throws SqlSyntaxException
     */
    public function parseLiteral(): Literal
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();

        switch ($token->type) {
            case TokenType::String:
            case TokenType::NationalString:
                return $this->parseStringLiteral();

            case TokenType::Integer:
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Integer, $token->text, null), $start);

            case TokenType::Decimal:
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Decimal, $token->text, null), $start);

            case TokenType::Float:
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Float, $token->text, null), $start);

            case TokenType::HexLiteral:
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Hexadecimal, $token->text, null), $start);

            case TokenType::BitLiteral:
                $tokens->next();

                return $tokens->locate(new Literal(LiteralType::Bit, $token->text, null), $start);

            case TokenType::Word:
                if ($token->upper === 'TRUE' || $token->upper === 'FALSE') {
                    $tokens->next();

                    return $tokens->locate(new Literal(LiteralType::Boolean, $token->upper, null), $start);
                }

                return $this->tryParsePrefixedLiteral() ?? throw $tokens->error('expected literal');

            default:
                throw $tokens->error('expected literal');
        }
    }

    /**
     * signed_literal: literal, or a number with a sign
     *
     * @throws SqlSyntaxException
     */
    public function parseSignedLiteral(): Expression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        if ($tokens->isSymbol('+') || $tokens->isSymbol('-')) {
            $sign = $tokens->next()->text;
            $number = $tokens->peek();
            if ($number->type !== TokenType::Integer && $number->type !== TokenType::Decimal && $number->type !== TokenType::Float) {
                throw $tokens->error('expected number');
            }

            return $tokens->locate(new UnaryOperation(UnaryOperator::from($sign), $this->parseLiteral()), $start);
        }

        return $this->parseLiteral();
    }

    /**
     * signed_literal_or_null
     *
     * @throws SqlSyntaxException
     */
    public function parseSignedLiteralOrNull(): Expression
    {
        $start = $this->tokens->getPosition();
        if ($this->tokens->tryKeyword('NULL')) {
            return $this->tokens->locate(new Literal(LiteralType::Null, 'NULL', null), $start);
        }

        return $this->parseSignedLiteral();
    }

    /**
     * `@name` or `@@[scope.]name[.component]`
     *
     * @param bool $isSetTarget PERSIST and PERSIST_ONLY are scopes only in the target of SET
     *
     * @throws SqlSyntaxException
     */
    public function tryParseVariable(bool $isSetTarget = false): UserVariable|SystemVariable|null
    {
        if ($this->tokens->isDoubleAt()) {
            return $this->parseSystemVariable($isSetTarget);
        }
        if ($this->tokens->isSingleAt()) {
            return $this->parseUserVariable();
        }

        return null;
    }

    /**
     * `@name`, `@'name'` or `@`
     *
     * @throws SqlSyntaxException
     */
    public function parseUserVariable(): UserVariable
    {
        $start = $this->tokens->getPosition();

        return $this->tokens->locate(new UserVariable($this->tokens->expectAtAndName()), $start);
    }

    /**
     * `@@[scope.]name[.component]`. The first part follows `@@` directly; spaces can be around each dot.
     *
     * @param bool $isSetTarget PERSIST and PERSIST_ONLY are scopes only in the target of SET
     *
     * @throws SqlSyntaxException
     */
    private function parseSystemVariable(bool $isSetTarget): SystemVariable
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->skip(2);

        $first = $tokens->peek();
        // the server reads `"` here as a wrong character, also with ANSI_QUOTES
        $isFirstQuoted = $first->type === TokenType::QuotedIdentifier && $first->text[0] === '`';
        $isAdjacent = $first->offset === $tokens->peek(-1)->offset + 1;
        // the server reads a keyword after `@@`; only a non-reserved one is a name
        if (!$isAdjacent || !($isFirstQuoted || ($first->type === TokenType::Word && !Keywords::isReserved(strtoupper($first->text))))) {
            throw $tokens->error('expected variable name');
        }
        $firstName = TokenStream::identifierName($tokens->next());
        $scopes = $isSetTarget ? self::SET_VARIABLE_SCOPES : self::VARIABLE_SCOPES;
        $scope = null;
        if (!$isFirstQuoted && isset($scopes[strtolower($firstName)])) {
            // a scope needs a name after it; outside SET the name after a scope can also be a string
            $tokens->expectSymbol('.');
            $scope = $scopes[strtolower($firstName)];
            $parts = [!$isSetTarget && $tokens->isType(TokenType::String) ? $tokens->stringValue($tokens->next()) : $tokens->expectIdentifierAfterDot()];
        } else {
            $parts = [$firstName];
        }

        if ($tokens->isSymbol('.') && $tokens->isIdentifier(1)) {
            // the server rejects GLOBAL, SESSION and LOCAL as the first part of `name.component`, also a quoted one
            if (isset(self::VARIABLE_SCOPES[strtolower($parts[0])])) {
                throw $tokens->error('expected variable name');
            }
            $tokens->next();
            $parts[] = $tokens->expectIdentifierAfterDot();
        }

        return $tokens->locate(new SystemVariable($scope, strtolower(implode('.', $parts))), $start);
    }

}
