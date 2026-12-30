<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\Expression\Asterisk;
use ShipMonk\MySqlParser\Ast\Expression\DefaultKeyword;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\IntervalExpression;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Expression\Subquery;
use ShipMonk\MySqlParser\Ast\Query\CommonTableExpression;
use ShipMonk\MySqlParser\Ast\Query\DerivedTable;
use ShipMonk\MySqlParser\Ast\Query\ExplicitTable;
use ShipMonk\MySqlParser\Ast\Query\FieldOptions;
use ShipMonk\MySqlParser\Ast\Query\IndexHint;
use ShipMonk\MySqlParser\Ast\Query\IndexHintAction;
use ShipMonk\MySqlParser\Ast\Query\IndexHintScope;
use ShipMonk\MySqlParser\Ast\Query\IntoClause;
use ShipMonk\MySqlParser\Ast\Query\IntoDumpfile;
use ShipMonk\MySqlParser\Ast\Query\IntoOutfile;
use ShipMonk\MySqlParser\Ast\Query\IntoVariables;
use ShipMonk\MySqlParser\Ast\Query\JoinedTable;
use ShipMonk\MySqlParser\Ast\Query\JoinType;
use ShipMonk\MySqlParser\Ast\Query\JsonNestedPath;
use ShipMonk\MySqlParser\Ast\Query\JsonOrdinalityColumn;
use ShipMonk\MySqlParser\Ast\Query\JsonPathColumn;
use ShipMonk\MySqlParser\Ast\Query\JsonTable;
use ShipMonk\MySqlParser\Ast\Query\JsonTableColumn;
use ShipMonk\MySqlParser\Ast\Query\LimitClause;
use ShipMonk\MySqlParser\Ast\Query\LineOptions;
use ShipMonk\MySqlParser\Ast\Query\LockedRowsAction;
use ShipMonk\MySqlParser\Ast\Query\LockingClause;
use ShipMonk\MySqlParser\Ast\Query\LockStrength;
use ShipMonk\MySqlParser\Ast\Query\NamedTable;
use ShipMonk\MySqlParser\Ast\Query\OrderByItem;
use ShipMonk\MySqlParser\Ast\Query\ParenthesizedQuery;
use ShipMonk\MySqlParser\Ast\Query\ParenthesizedTableReference;
use ShipMonk\MySqlParser\Ast\Query\QueryBody;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;
use ShipMonk\MySqlParser\Ast\Query\SelectItem;
use ShipMonk\MySqlParser\Ast\Query\SelectOption;
use ShipMonk\MySqlParser\Ast\Query\SelectSpecification;
use ShipMonk\MySqlParser\Ast\Query\SetOperation;
use ShipMonk\MySqlParser\Ast\Query\SetOperator;
use ShipMonk\MySqlParser\Ast\Query\SetQuantifier;
use ShipMonk\MySqlParser\Ast\Query\SortDirection;
use ShipMonk\MySqlParser\Ast\Query\TableReference;
use ShipMonk\MySqlParser\Ast\Query\TableValueConstructor;
use ShipMonk\MySqlParser\Ast\Query\WindowFrame;
use ShipMonk\MySqlParser\Ast\Query\WindowFrameBound;
use ShipMonk\MySqlParser\Ast\Query\WindowFrameBoundType;
use ShipMonk\MySqlParser\Ast\Query\WindowFrameExclusion;
use ShipMonk\MySqlParser\Ast\Query\WindowFrameUnit;
use ShipMonk\MySqlParser\Ast\Query\WindowSpecification;
use ShipMonk\MySqlParser\Ast\Query\WithClause;
use ShipMonk\MySqlParser\Ast\StoredProgramName;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function count;
use function substr;

/**
 * Queries: SELECT, set operations, table references and their clauses.
 *
 * @internal
 */
final class QueryParser
{

    private const JOIN_KEYWORDS = [
        'JOIN' => true,
        'INNER' => true,
        'CROSS' => true,
        'STRAIGHT_JOIN' => true,
        'LEFT' => true,
        'RIGHT' => true,
        'NATURAL' => true,
    ];

    private readonly TokenStream $tokens;

    /**
     * Results of parseQueryExpression() by token position: a guess that fails reads the same query again.
     *
     * @var array<int, array{QueryExpression, int}|SqlSyntaxException>
     */
    private array $queryExpressionResults = [];

    /**
     * Escapes `{OJ table_reference}` by the end offset of the table reference in them: start and end offset of the escape
     *
     * @var array<int, array{int, int}>
     */
    private array $joinEscapes = [];

    public function __construct(
        private readonly ParserSession $session,
    )
    {
        $this->tokens = $session->tokens;
    }

    /**
     * Does a query start at the token: SELECT, WITH, VALUES ROW or TABLE name
     */
    public function isQueryStart(int $ahead = 0): bool
    {
        $token = $this->tokens->peek($ahead);
        if ($token->type !== TokenType::Word) {
            return false;
        }

        return match ($token->upper) {
            'SELECT', 'WITH' => true,
            'VALUES' => $this->tokens->isKeyword('ROW', $ahead + 1),
            'TABLE' => $this->tokens->isIdentifier($ahead + 1),
            default => false,
        };
    }

    /**
     * Query in parentheses as an expression: `(query)`
     *
     * @throws SqlSyntaxException
     */
    public function parseSubquery(): Subquery
    {
        $start = $this->tokens->getPosition();

        return $this->tokens->locate(new Subquery($this->parseQueryInParentheses()), $start);
    }

    /**
     * Reads `(query)`. The result does not include the parentheses.
     *
     * @throws SqlSyntaxException
     */
    private function parseQueryInParentheses(): QueryExpression
    {
        $this->tokens->expectSymbol('(');
        $query = $this->parseQueryExpression();
        $this->tokens->expectSymbol(')');

        return $query;
    }

    /**
     * @param bool $topLevel a trailing INTO clause is accepted only in a top level SELECT statement
     *
     * @throws SqlSyntaxException
     */
    public function parseQueryExpression(bool $topLevel = false): QueryExpression
    {
        if ($topLevel) {
            return $this->readQueryExpression(topLevel: true);
        }

        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        $result = $this->queryExpressionResults[$start] ?? null;
        if ($result instanceof SqlSyntaxException) {
            throw $result;
        }
        if ($result !== null) {
            $tokens->rewind($result[1]);

            return $result[0];
        }

        try {
            $query = $this->readQueryExpression(topLevel: false);
        } catch (SqlSyntaxException $e) {
            $this->queryExpressionResults[$start] = $e;

            throw $e;
        }
        $this->queryExpressionResults[$start] = [$query, $tokens->getPosition()];

        return $query;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function readQueryExpression(bool $topLevel): QueryExpression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        $with = $tokens->isKeyword('WITH') ? $this->parseWithClause() : null;
        $body = $this->parseQueryBody($topLevel);

        $orderBy = [];
        if ($tokens->tryKeyword('ORDER')) {
            $tokens->expectKeyword('BY');
            $orderBy = $this->parseOrderList();
        }

        $limit = $tokens->isKeyword('LIMIT') ? $this->parseLimit() : null;

        $into = null;
        $locking = $this->parseLockingClauses();
        if ($topLevel && $tokens->isKeyword('INTO')) {
            $into = $this->parseInto();
            if ($locking === []) {
                $locking = $this->parseLockingClauses();
            }
        }

        return $tokens->locate(new QueryExpression($with, $body, $orderBy, $limit, $into, $locking), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseQueryBody(bool $topLevel): QueryBody
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $left = $this->parseQueryTerm($topLevel);

        while ($tokens->isAnyKeyword('UNION', 'EXCEPT')) {
            $this->assertNoTrailingInto($left);
            $operator = SetOperator::from($tokens->next()->upper);
            $quantifier = $tokens->tryKeywordOf(SetQuantifier::class);
            $right = $this->parseQueryTerm(topLevel: false);
            $left = $tokens->locate(new SetOperation($left, $operator, $quantifier, $right), $start);
        }

        return $left;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseQueryTerm(bool $topLevel): QueryBody
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $left = $this->parseQueryPrimary($topLevel);

        while ($tokens->isKeyword('INTERSECT')) {
            $this->assertNoTrailingInto($left);
            $tokens->next();
            $quantifier = $tokens->tryKeywordOf(SetQuantifier::class);
            $right = $this->parseQueryPrimary(topLevel: false);
            $left = $tokens->locate(new SetOperation($left, SetOperator::Intersect, $quantifier, $right), $start);
        }

        return $left;
    }

    /**
     * A query in parentheses with INTO at its end is a statement of its own, not an operand.
     *
     * @throws SqlSyntaxException
     */
    private function assertNoTrailingInto(QueryBody $operand): void
    {
        if ($operand instanceof ParenthesizedQuery && $operand->query->into !== null) {
            throw $this->tokens->error('unexpected set operation after INTO');
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseQueryPrimary(bool $topLevel): QueryBody
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        if ($tokens->trySymbol('(')) {
            $query = $this->parseQueryExpression($topLevel);
            $tokens->expectSymbol(')');

            return $tokens->locate(new ParenthesizedQuery($query), $start);
        }

        if ($tokens->isKeyword('SELECT')) {
            return $this->parseSelectSpecification();
        }

        if ($tokens->tryKeyword('VALUES')) {
            $rows = [];
            do {
                $tokens->expectKeyword('ROW');
                $rows[] = $this->parseValuesRow();
            } while ($tokens->trySymbol(','));

            return $tokens->locate(new TableValueConstructor($rows), $start);
        }

        if ($tokens->tryKeyword('TABLE')) {
            return $tokens->locate(new ExplicitTable($this->parseTableName()), $start);
        }

        throw $tokens->error('expected SELECT');
    }

    /**
     * `(value, value, ...)` where a value is an expression or DEFAULT
     *
     * @return list<Expression>
     *
     * @throws SqlSyntaxException
     */
    public function parseValuesRow(): array
    {
        $tokens = $this->tokens;
        $tokens->expectSymbol('(');
        $values = [];

        if (!$tokens->isSymbol(')')) {
            do {
                $values[] = $this->parseExpressionOrDefault();
            } while ($tokens->trySymbol(','));
        }
        $tokens->expectSymbol(')');

        return $values;
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseExpressionOrDefault(): Expression
    {
        $tokens = $this->tokens;
        if ($tokens->isKeyword('DEFAULT') && !$tokens->isSymbol('(', 1)) {
            $start = $tokens->getPosition();
            $tokens->next();

            return $tokens->locate(new DefaultKeyword(), $start);
        }

        return $this->session->expressions->parseExpression();
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseSelectSpecification(): SelectSpecification
    {
        $tokens = $this->tokens;
        $expressions = $this->session->expressions;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('SELECT');
        $optimizerHints = $tokens->tryOptimizerHints();

        $options = [];
        while (($option = $tokens->tryKeywordOf(SelectOption::class)) !== null) {
            $options[] = $option;
        }

        $items = $this->parseSelectItemList();

        // the server reports a misplaced INTO with an error of its own, not as a syntax error
        $into = $tokens->isKeyword('INTO') ? $this->parseInto() : null;

        $from = [];
        if ($tokens->tryKeyword('FROM')) {
            if (!$tokens->tryKeyword('DUAL')) {
                $from = $this->parseTableReferenceList();
            }
        }

        $where = $tokens->tryKeyword('WHERE') ? $expressions->parseExpression() : null;

        $groupBy = [];
        $withRollup = false;
        if ($tokens->tryKeyword('GROUP')) {
            $tokens->expectKeyword('BY');
            $groupBy = $expressions->parseExpressionList();
            $withRollup = $tokens->tryKeywords('WITH', 'ROLLUP');
        }

        $having = $tokens->tryKeyword('HAVING') ? $expressions->parseExpression() : null;

        $windows = [];
        if ($tokens->tryKeyword('WINDOW')) {
            do {
                $name = $tokens->expectIdentifier('window name');
                $tokens->expectKeyword('AS');
                $windows[] = $this->parseWindowSpecification($name);
            } while ($tokens->trySymbol(','));
        }

        return $tokens->locate(new SelectSpecification($options, $items, $into, $from, $where, $groupBy, $withRollup, $having, $windows, $optimizerHints), $start);
    }

    /**
     * select_item_list: `*` can only be the first item
     *
     * @return non-empty-list<SelectItem>
     *
     * @throws SqlSyntaxException
     */
    public function parseSelectItemList(): array
    {
        $tokens = $this->tokens;
        $items = [];
        if ($tokens->isSymbol('*')) {
            $itemStart = $tokens->getPosition();
            $tokens->next();
            $asterisk = $tokens->locate(new Asterisk([]), $itemStart);
            $items[] = $tokens->locate(new SelectItem($asterisk, null), $itemStart);
        } else {
            $items[] = $this->parseSelectItem();
        }
        while ($tokens->trySymbol(',')) {
            $items[] = $this->parseSelectItem();
        }

        return $items;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseSelectItem(): SelectItem
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        // table.* or schema.table.*
        if ($tokens->isIdentifier() && $tokens->isSymbol('.', 1)) {
            if ($tokens->isSymbol('*', 2)) {
                $qualifier = [$tokens->expectIdentifier()];
                $tokens->skip(2);

                return $tokens->locate(new SelectItem($tokens->locate(new Asterisk($qualifier), $start), null), $start);
            }
            if ($tokens->isSymbol('.', 3) && $tokens->isSymbol('*', 4)) {
                $qualifier = [$tokens->expectIdentifier()];
                $tokens->next();
                $qualifier[] = $tokens->expectIdentifierAfterDot();
                $tokens->skip(2);

                return $tokens->locate(new SelectItem($tokens->locate(new Asterisk($qualifier), $start), null), $start);
            }
        }

        $expression = $this->session->expressions->parseExpression();
        $alias = $this->tryParseAlias(allowString: true);

        return $tokens->locate(new SelectItem($expression, $alias), $start);
    }

    /**
     * `[AS] alias`
     *
     * @param bool $allowString a select alias can be a string, a table alias cannot
     *
     * @throws SqlSyntaxException
     */
    public function tryParseAlias(bool $allowString): ?string
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('AS')) {
            return $allowString ? $tokens->expectIdentifierOrString('alias') : $tokens->expectIdentifier('alias');
        }

        return $allowString ? $tokens->tryIdentifierOrString() : $tokens->tryIdentifier();
    }

    /**
     * @return non-empty-list<OrderByItem>
     *
     * @throws SqlSyntaxException
     */
    public function parseOrderList(): array
    {
        $tokens = $this->tokens;
        $items = [];

        do {
            $start = $tokens->getPosition();
            $expression = $this->session->expressions->parseExpression();
            $direction = $tokens->tryKeywordOf(SortDirection::class);
            $items[] = $tokens->locate(new OrderByItem($expression, $direction), $start);
        } while ($tokens->trySymbol(','));

        return $items;
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseLimit(): LimitClause
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('LIMIT');
        $first = $this->parseLimitOption();

        if ($tokens->trySymbol(',')) {
            $count = $this->parseLimitOption();

            return $tokens->locate(new LimitClause($count, $first), $start);
        }

        $offset = $tokens->tryKeyword('OFFSET') ? $this->parseLimitOption() : null;

        return $tokens->locate(new LimitClause($first, $offset), $start);
    }

    /**
     * limit_option: integer, placeholder or identifier (a variable of a stored program)
     *
     * @throws SqlSyntaxException
     */
    public function parseLimitOption(): Expression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();

        if ($token->type === TokenType::Integer) {
            $tokens->next();

            return $tokens->locate(new Literal(LiteralType::Integer, $token->text, null), $start);
        }

        if ($token->type === TokenType::Placeholder) {
            $tokens->next();

            return $tokens->locate(new Placeholder($token->text === '?' ? null : substr($token->text, 1)), $start);
        }

        return $tokens->locate(new Identifier([$tokens->expectIdentifier('limit')]), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseInto(): IntoClause
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('INTO');

        if ($tokens->tryKeyword('OUTFILE')) {
            $fileName = $tokens->expectString('file name');
            $charset = $this->session->dataTypes->tryCharacterSetKeyword() ? $this->session->dataTypes->parseCharsetName() : null;
            $fields = $tokens->isKeyword('COLUMNS') ? $this->parseFieldOptions() : null;
            $lines = $tokens->isKeyword('LINES') ? $this->parseLineOptions() : null;

            return $tokens->locate(new IntoOutfile($fileName, $charset, $fields, $lines), $start);
        }

        // DUMPFILE is not reserved: without a file name, it is the name of a variable
        if ($tokens->isKeyword('DUMPFILE') && $tokens->isType(TokenType::String, 1)) {
            $tokens->next();

            return $tokens->locate(new IntoDumpfile($tokens->expectString('file name')), $start);
        }

        $variables = [];
        do {
            $variableStart = $tokens->getPosition();
            $variables[] = $tokens->isSingleAt()
                ? $this->session->expressions->parseUserVariable()
                : $tokens->locate(new Identifier([$tokens->expectIdentifierOrString('variable')]), $variableStart);
        } while ($tokens->trySymbol(','));

        return $tokens->locate(new IntoVariables($variables), $start);
    }

    /**
     * `{FIELDS | COLUMNS} ...` of SELECT INTO OUTFILE
     *
     * @throws SqlSyntaxException
     */
    private function parseFieldOptions(): FieldOptions
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('COLUMNS');

        $terminatedBy = null;
        $enclosedBy = null;
        $optionallyEnclosed = false;
        $escapedBy = null;

        while (true) {
            if ($tokens->tryKeyword('TERMINATED')) {
                $tokens->expectKeyword('BY');
                $terminatedBy = $this->parseTextString();
            } elseif ($tokens->tryKeyword('ESCAPED')) {
                $tokens->expectKeyword('BY');
                $escapedBy = $this->parseTextString();
            } elseif ($tokens->tryKeyword('OPTIONALLY')) {
                $tokens->expectKeywords('ENCLOSED', 'BY');
                $enclosedBy = $this->parseTextString();
                // a later ENCLOSED without OPTIONALLY changes only the text
                $optionallyEnclosed = true;
            } elseif ($tokens->tryKeyword('ENCLOSED')) {
                $tokens->expectKeyword('BY');
                $enclosedBy = $this->parseTextString();
            } else {
                break;
            }
        }
        if ($terminatedBy === null && $enclosedBy === null && $escapedBy === null) {
            throw $tokens->error('expected TERMINATED, ENCLOSED or ESCAPED');
        }

        return $tokens->locate(new FieldOptions($terminatedBy, $enclosedBy, $optionallyEnclosed, $escapedBy), $start);
    }

    /**
     * `LINES ...` of SELECT INTO OUTFILE
     *
     * @throws SqlSyntaxException
     */
    private function parseLineOptions(): LineOptions
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('LINES');

        $startingBy = null;
        $terminatedBy = null;

        while (true) {
            if ($tokens->tryKeyword('TERMINATED')) {
                $tokens->expectKeyword('BY');
                $terminatedBy = $this->parseTextString();
            } elseif ($tokens->tryKeyword('STARTING')) {
                $tokens->expectKeyword('BY');
                $startingBy = $this->parseTextString();
            } else {
                break;
            }
        }
        if ($startingBy === null && $terminatedBy === null) {
            throw $tokens->error('expected TERMINATED or STARTING');
        }

        return $tokens->locate(new LineOptions($startingBy, $terminatedBy), $start);
    }

    /**
     * text_string: string, hexadecimal or bit literal
     *
     * @throws SqlSyntaxException
     */
    public function parseTextString(): Literal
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
            throw $tokens->error('expected string');
        }
        $tokens->next();

        return $tokens->locate($literal, $start);
    }

    /**
     * @return list<LockingClause>
     *
     * @throws SqlSyntaxException
     */
    private function parseLockingClauses(): array
    {
        $tokens = $this->tokens;
        $clauses = [];

        while (true) {
            $start = $tokens->getPosition();

            if ($tokens->isKeyword('FOR') && ($tokens->isKeyword('UPDATE', 1) || $tokens->isKeyword('SHARE', 1))) {
                $tokens->next();
                $strength = $tokens->expectKeywordOf(LockStrength::class);
                $tables = [];
                if ($tokens->tryKeyword('OF')) {
                    do {
                        $tables[] = $this->parseTableNameWithOptionalWildcard()[0];
                    } while ($tokens->trySymbol(','));
                }
                $lockedRows = null;
                if ($tokens->tryKeyword('SKIP')) {
                    $tokens->expectKeyword('LOCKED');
                    $lockedRows = LockedRowsAction::SkipLocked;
                } elseif ($tokens->tryKeyword('NOWAIT')) {
                    $lockedRows = LockedRowsAction::Nowait;
                }
                $clauses[] = $tokens->locate(new LockingClause($strength, $tables, $lockedRows), $start);
                continue;
            }

            if ($tokens->isKeywords('LOCK', 'IN')) {
                $tokens->skip(2);
                $tokens->expectKeywords('SHARE', 'MODE');
                $clauses[] = $tokens->locate(new LockingClause(LockStrength::Share, tables: [], lockedRows: null), $start);
                continue;
            }

            return $clauses;
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseWithClause(): WithClause
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('WITH');
        $recursive = $tokens->tryKeyword('RECURSIVE');

        $expressions = [];
        do {
            $expressionStart = $tokens->getPosition();
            $name = $tokens->expectIdentifier('name');
            $columns = $tokens->isSymbol('(') ? $this->parseIdentifierList() : [];
            $tokens->expectKeyword('AS');
            $query = $this->parseQueryInParentheses();
            $expressions[] = $tokens->locate(new CommonTableExpression($name, $columns, $query), $expressionStart);
        } while ($tokens->trySymbol(','));

        return $tokens->locate(new WithClause($recursive, $expressions), $start);
    }

    /**
     * `(identifier, identifier, ...)`
     *
     * @return non-empty-list<string>
     *
     * @throws SqlSyntaxException
     */
    public function parseIdentifierList(): array
    {
        $tokens = $this->tokens;
        $tokens->expectSymbol('(');
        $names = [];
        do {
            $names[] = $tokens->expectIdentifier();
        } while ($tokens->trySymbol(','));
        $tokens->expectSymbol(')');

        return $names;
    }

    /**
     * `(window specification)`
     *
     * @throws SqlSyntaxException
     */
    public function parseWindowSpecification(?string $name): WindowSpecification
    {
        $tokens = $this->tokens;
        $expressions = $this->session->expressions;
        $start = $tokens->getPosition();
        $tokens->expectSymbol('(');

        $baseWindow = null;
        if ($tokens->isIdentifier() && !$tokens->isAnyKeyword('ROWS', 'RANGE', 'GROUPS')) {
            $baseWindow = $tokens->expectIdentifier();
        }

        $partitionBy = [];
        if ($tokens->tryKeyword('PARTITION')) {
            $tokens->expectKeyword('BY');
            $partitionBy = $expressions->parseExpressionList();
        }

        $orderBy = [];
        if ($tokens->tryKeyword('ORDER')) {
            $tokens->expectKeyword('BY');
            $orderBy = $this->parseOrderList();
        }

        $frame = $this->tryParseWindowFrame();
        $tokens->expectSymbol(')');

        return $tokens->locate(new WindowSpecification($name, $baseWindow, $partitionBy, $orderBy, $frame), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function tryParseWindowFrame(): ?WindowFrame
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $unit = $tokens->tryKeywordOf(WindowFrameUnit::class);
        if ($unit === null) {
            return null;
        }

        $endBound = null;
        if ($tokens->tryKeyword('BETWEEN')) {
            $startBound = $this->parseWindowFrameBound(followingAllowed: true);
            $tokens->expectKeyword('AND');
            $endBound = $this->parseWindowFrameBound(followingAllowed: true);
        } else {
            $startBound = $this->parseWindowFrameBound(followingAllowed: false);
        }

        $exclusion = $tokens->tryKeyword('EXCLUDE') ? $this->parseWindowFrameExclusion() : null;

        return $tokens->locate(new WindowFrame($unit, $startBound, $endBound, $exclusion), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseWindowFrameExclusion(): WindowFrameExclusion
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('CURRENT')) {
            $tokens->expectKeyword('ROW');

            return WindowFrameExclusion::CurrentRow;
        }
        if ($tokens->tryKeyword('NO')) {
            $tokens->expectKeyword('OTHERS');

            return WindowFrameExclusion::NoOthers;
        }

        return WindowFrameExclusion::from($tokens->expectAnyKeyword('GROUP', 'TIES'));
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseWindowFrameBound(bool $followingAllowed): WindowFrameBound
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        if ($tokens->tryKeyword('CURRENT')) {
            $tokens->expectKeyword('ROW');

            return $tokens->locate(new WindowFrameBound(WindowFrameBoundType::CurrentRow, offset: null), $start);
        }

        $offset = $tokens->tryKeyword('UNBOUNDED') ? null : $this->parseWindowFrameOffset();

        if ($followingAllowed) {
            $isPreceding = $tokens->expectAnyKeyword('PRECEDING', 'FOLLOWING') === 'PRECEDING';
        } else {
            $tokens->expectKeyword('PRECEDING');
            $isPreceding = true;
        }

        $type = $offset === null
            ? ($isPreceding ? WindowFrameBoundType::UnboundedPreceding : WindowFrameBoundType::UnboundedFollowing)
            : ($isPreceding ? WindowFrameBoundType::Preceding : WindowFrameBoundType::Following);

        return $tokens->locate(new WindowFrameBound($type, $offset), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseWindowFrameOffset(): Literal|Placeholder|IntervalExpression
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();

        if ($tokens->isKeyword('INTERVAL')) {
            return $this->session->expressions->parseIntervalValue();
        }
        if ($token->type === TokenType::Integer || $token->type === TokenType::Decimal || $token->type === TokenType::Float) {
            return $this->session->expressions->parseLiteral();
        }
        if ($token->type === TokenType::Placeholder) {
            $tokens->next();

            return $tokens->locate(new Placeholder($token->text === '?' ? null : substr($token->text, 1)), $start);
        }

        throw $tokens->error('expected frame bound');
    }

    /**
     * table_ident_opt_wild: `name`, `schema.name`, `name.*` or `schema.name.*`
     *
     * @return array{TableName, bool} the name without the wildcard, and true when the wildcard is there
     *
     * @throws SqlSyntaxException
     */
    public function parseTableNameWithOptionalWildcard(): array
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $name = $tokens->expectIdentifier('table name');
        $schema = null;

        if ($tokens->isSymbol('.') && !$tokens->isSymbol('*', 1)) {
            $tokens->next();
            $schema = $name;
            $name = $tokens->expectIdentifierAfterDot();
        }

        $tableName = $tokens->locate(new TableName($schema, $name), $start);
        $hasWildcard = $tokens->isSymbol('.') && $tokens->isSymbol('*', 1);
        if ($hasWildcard) {
            $tokens->skip(2);
        }

        return [$tableName, $hasWildcard];
    }

    /**
     * table_ident: `name` or `schema.name` of a table or a view
     *
     * @throws SqlSyntaxException
     */
    public function parseTableName(string $what = 'table name'): TableName
    {
        $start = $this->tokens->getPosition();
        [$schema, $name] = $this->parseSchemaAndName($what);

        return $this->tokens->locate(new TableName($schema, $name), $start);
    }

    /**
     * sp_name: `name` or `schema.name` of a routine, an event or a trigger
     *
     * @throws SqlSyntaxException
     */
    public function parseStoredProgramName(string $what): StoredProgramName
    {
        $start = $this->tokens->getPosition();
        [$schema, $name] = $this->parseSchemaAndName($what);

        return $this->tokens->locate(new StoredProgramName($schema, $name), $start);
    }

    /**
     * @return array{string|null, string}
     *
     * @throws SqlSyntaxException
     */
    private function parseSchemaAndName(string $what): array
    {
        $tokens = $this->tokens;
        $name = $tokens->expectIdentifier($what);

        if ($tokens->trySymbol('.')) {
            return [$name, $tokens->expectIdentifierAfterDot()];
        }

        return [null, $name];
    }

    /**
     * @return non-empty-list<TableReference>
     *
     * @throws SqlSyntaxException
     */
    public function parseTableReferenceList(): array
    {
        $references = [];
        do {
            $references[] = $this->parseTableReference();
        } while ($this->tokens->trySymbol(','));

        return $references;
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseTableReference(): TableReference
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        $left = $this->parseTableFactorOrEscape();

        while ($this->isJoinStart()) {
            $left = $this->parseJoin($left, $start);
        }

        return $left;
    }

    /**
     * table_factor, or the ODBC escape `{OJ table_reference}`. The tree does not hold the escape, as in the server.
     *
     * @throws SqlSyntaxException
     */
    private function parseTableFactorOrEscape(): TableReference
    {
        $tokens = $this->tokens;
        if (!$tokens->isSymbol('{') || !$tokens->isKeyword('OJ', 1)) {
            return $this->parseTableFactor();
        }

        $startOffset = $tokens->peek()->offset;
        $tokens->skip(2);
        $contentOffset = $tokens->peek()->offset;
        $reference = $this->parseTableReference();
        if ($reference->getStartOffset() !== $contentOffset) {
            // the tree does not hold an escape, thus the node of a single one starts after its first token
            throw $tokens->error('expected a join after the escape');
        }
        $endOffset = $tokens->peek()->offset + 1;
        $tokens->expectSymbol('}');
        $this->joinEscapes[$reference->getEndOffset()] = [$startOffset, $endOffset];

        return $reference;
    }

    private function isJoinStart(): bool
    {
        $token = $this->tokens->peek();

        return $token->type === TokenType::Word && isset(self::JOIN_KEYWORDS[$token->upper]);
    }

    /**
     * Reads one join operator, its right operand and its condition.
     * A join that follows the right operand before the condition belongs to the right operand:
     * `a JOIN b JOIN c ON x ON y` is `a JOIN (b JOIN c ON x) ON y`.
     * A join without a condition then joins the leftmost table of that right operand:
     * `a JOIN b JOIN c ON x` is `(a JOIN b) JOIN c ON x`.
     *
     * @throws SqlSyntaxException
     */
    private function parseJoin(
        TableReference $left,
        int $start,
    ): JoinedTable
    {
        $tokens = $this->tokens;
        $isOuter = false;
        $isNatural = false;

        if ($tokens->tryKeyword('NATURAL')) {
            $isNatural = true;
            $type = match ($tokens->tryAnyKeyword('LEFT', 'RIGHT')) {
                'LEFT' => JoinType::NaturalLeft,
                'RIGHT' => JoinType::NaturalRight,
                default => JoinType::Natural,
            };
            $tokens->tryKeyword($type === JoinType::Natural ? 'INNER' : 'OUTER');
            $tokens->expectKeyword('JOIN');
        } elseif ($tokens->tryKeyword('STRAIGHT_JOIN')) {
            $type = JoinType::Straight;
        } elseif ($tokens->tryKeyword('JOIN')) {
            $type = JoinType::Join;
        } elseif ($tokens->tryKeyword('INNER')) {
            $tokens->expectKeyword('JOIN');
            $type = JoinType::Inner;
        } elseif ($tokens->tryKeyword('CROSS')) {
            $tokens->expectKeyword('JOIN');
            $type = JoinType::Cross;
        } else {
            $type = $tokens->expectAnyKeyword('LEFT', 'RIGHT') === 'LEFT' ? JoinType::Left : JoinType::Right;
            $tokens->tryKeyword('OUTER');
            $tokens->expectKeyword('JOIN');
            $isOuter = true;
        }

        $rightStart = $tokens->getPosition();
        $right = $isNatural ? $this->parseTableFactor() : $this->parseTableFactorOrEscape();

        if ($isNatural) {
            return $tokens->locate(new JoinedTable($left, $type, $right, on: null, using: []), $start);
        }

        while ($this->isJoinStart()) {
            $right = $this->parseJoin($right, $rightStart);
        }

        $on = null;
        $using = [];
        if ($tokens->tryKeyword('ON')) {
            $on = $this->session->expressions->parseExpression();
        } elseif ($tokens->tryKeyword('USING')) {
            $using = $this->parseIdentifierList();
        } elseif ($isOuter) {
            throw $tokens->error('expected ON or USING');
        } else {
            return $tokens->locate($this->joinLeftmostTable($left, $type, $right, $start), $start);
        }

        return $tokens->locate(new JoinedTable($left, $type, $right, $on, $using), $start);
    }

    /**
     * Joins the left operand to the leftmost table of the right operand, as PT_joined_table::add_cross_join() in the server.
     */
    private function joinLeftmostTable(
        TableReference $left,
        JoinType $type,
        TableReference $right,
        int $start,
    ): JoinedTable
    {
        $joined = $right instanceof JoinedTable
            ? new JoinedTable($this->joinLeftmostTable($left, $type, $right->left, $start), $right->type, $right->right, $right->on, $right->using)
            : new JoinedTable($left, $type, $right, on: null, using: []);

        $this->tokens->locate($joined, $start);
        $startOffset = $joined->getStartOffset();
        $escape = $this->joinEscapes[$right->getEndOffset()] ?? null;
        $endOffset = $escape !== null && $escape[0] >= $startOffset ? $escape[1] : $right->getEndOffset();
        $joined->setSource($this->tokens->source, $startOffset, $endOffset);

        return $joined;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseTableFactor(): TableReference
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        if ($tokens->isSymbol('(')) {
            $query = $this->tryParseDerivedTableQuery();
            if ($query !== null) {
                return $this->finishDerivedTable($query, $start, lateral: false);
            }

            $tokens->expectSymbol('(');
            $contentOffset = $tokens->peek()->offset;
            $references = $this->parseTableReferenceList();
            $isEscape = $references[0]->getStartOffset() !== $contentOffset;
            if (count($references) === 1 && ($isEscape || $references[0] instanceof DerivedTable || $references[0] instanceof JsonTable)) {
                // the grammar allows only a named table, a join or a list in parentheses
                throw $tokens->error('expected a join or another table');
            }
            $tokens->expectSymbol(')');

            return $tokens->locate(new ParenthesizedTableReference($references), $start);
        }

        if ($tokens->tryKeyword('LATERAL')) {
            return $this->finishDerivedTable($this->parseQueryInParentheses(), $start, lateral: true);
        }

        if ($tokens->isKeyword('JSON_TABLE') && $tokens->isSymbol('(', 1)) {
            return $this->parseJsonTable();
        }

        $table = $this->parseTableName();

        $partitions = [];
        if ($tokens->tryKeyword('PARTITION')) {
            $partitions = $this->parseIdentifierList();
        }

        $alias = $this->tryParseAlias(allowString: false);
        $indexHints = $this->parseIndexHints();

        return $tokens->locate(new NamedTable($table, $alias, $partitions, $indexHints), $start);
    }

    /**
     * Reads `(query)` at an opening parenthesis of a table factor.
     * `((SELECT 1) AS a JOIN b)` starts like a query and is a joined table in parentheses.
     *
     * @throws SqlSyntaxException
     */
    private function tryParseDerivedTableQuery(): ?QueryExpression
    {
        $tokens = $this->tokens;

        if ($this->isQueryStart(1)) {
            return $this->parseQueryInParentheses();
        }

        $depth = 1;
        while ($tokens->isSymbol('(', $depth)) {
            $depth++;
        }
        if ($depth === 1 || !$this->isQueryStart($depth)) {
            return null;
        }

        $position = $tokens->getPosition();
        try {
            return $this->parseQueryInParentheses();
        } catch (SqlSyntaxException $e) {
            $tokens->rewind($position);

            return null;
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    private function finishDerivedTable(
        QueryExpression $query,
        int $start,
        bool $lateral,
    ): DerivedTable
    {
        $alias = $this->tryParseAlias(allowString: false);
        $columns = $this->tokens->isSymbol('(') ? $this->parseIdentifierList() : [];

        return $this->tokens->locate(new DerivedTable($query, $alias, $columns, $lateral), $start);
    }

    /**
     * @return list<IndexHint>
     *
     * @throws SqlSyntaxException
     */
    private function parseIndexHints(): array
    {
        $tokens = $this->tokens;
        $hints = [];

        while ($tokens->isAnyKeyword('USE', 'FORCE', 'IGNORE') && ($tokens->isKeyword('INDEX', 1) || $tokens->isKeyword('KEY', 1))) {
            $start = $tokens->getPosition();
            $action = IndexHintAction::from($tokens->next()->upper);
            $tokens->next();
            $scope = $tokens->tryKeyword('FOR') ? $this->parseIndexHintScope() : null;

            $indexes = [];
            $tokens->expectSymbol('(');
            if (!($action === IndexHintAction::Use && $tokens->isSymbol(')'))) {
                do {
                    $indexes[] = $tokens->tryKeyword('PRIMARY') ? 'PRIMARY' : $tokens->expectIdentifier('index name');
                } while ($tokens->trySymbol(','));
            }
            $tokens->expectSymbol(')');

            $hints[] = $tokens->locate(new IndexHint($action, $scope, $indexes), $start);
        }

        return $hints;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseIndexHintScope(): IndexHintScope
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('JOIN')) {
            return IndexHintScope::Join;
        }

        $scope = $tokens->expectAnyKeyword('ORDER', 'GROUP') === 'ORDER' ? IndexHintScope::OrderBy : IndexHintScope::GroupBy;
        $tokens->expectKeyword('BY');

        return $scope;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseJsonTable(): JsonTable
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->skip(2);

        $expression = $this->session->expressions->parseExpression();
        $tokens->expectSymbol(',');
        $path = $this->parseJsonPath();
        $columns = $this->parseJsonTableColumns();
        $tokens->expectSymbol(')');

        $alias = $this->tryParseAlias(allowString: false);

        return $tokens->locate(new JsonTable($expression, $path, $columns, $alias), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseJsonPath(): Literal
    {
        return $this->session->expressions->parseTextLiteral('JSON path');
    }

    /**
     * @return non-empty-list<JsonTableColumn>
     *
     * @throws SqlSyntaxException
     */
    private function parseJsonTableColumns(): array
    {
        $tokens = $this->tokens;
        $tokens->expectKeyword('COLUMNS');
        $tokens->expectSymbol('(');

        $columns = [];
        do {
            $columns[] = $this->parseJsonTableColumn();
        } while ($tokens->trySymbol(','));

        $tokens->expectSymbol(')');

        return $columns;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseJsonTableColumn(): JsonTableColumn
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        // NESTED is not reserved: without PATH, it is the name of a column
        if ($tokens->tryKeywords('NESTED', 'PATH')) {
            $path = $this->parseJsonPath();

            return $tokens->locate(new JsonNestedPath($path, $this->parseJsonTableColumns()), $start);
        }

        $name = $tokens->expectIdentifier('column name');
        if ($tokens->tryKeyword('FOR')) {
            $tokens->expectKeyword('ORDINALITY');

            return $tokens->locate(new JsonOrdinalityColumn($name), $start);
        }

        $type = $this->session->dataTypes->parseDataType();
        $collation = $tokens->tryKeyword('COLLATE') ? $this->session->dataTypes->parseCollationName() : null;
        $exists = $tokens->tryKeyword('EXISTS');
        $tokens->expectKeyword('PATH');
        $path = $this->parseJsonPath();
        [$onEmpty, $onError] = $this->session->expressions->parseJsonOnEmptyOrError(errorFirstAllowed: true);

        return $tokens->locate(new JsonPathColumn($name, $type, $collation, $exists, $path, $onEmpty, $onError), $start);
    }

}
