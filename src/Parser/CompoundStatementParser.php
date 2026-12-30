<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\SystemVariable;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;
use ShipMonk\MySqlParser\Ast\Statement\ConditionInformationAssignment;
use ShipMonk\MySqlParser\Ast\Statement\ConditionInformationItem;
use ShipMonk\MySqlParser\Ast\Statement\DiagnosticsArea;
use ShipMonk\MySqlParser\Ast\Statement\GetConditionInformationStatement;
use ShipMonk\MySqlParser\Ast\Statement\GetDiagnosticsStatement;
use ShipMonk\MySqlParser\Ast\Statement\GetStatementInformationStatement;
use ShipMonk\MySqlParser\Ast\Statement\ResignalStatement;
use ShipMonk\MySqlParser\Ast\Statement\SignalAssignment;
use ShipMonk\MySqlParser\Ast\Statement\SignalInformationItem;
use ShipMonk\MySqlParser\Ast\Statement\SignalStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementInformationAssignment;
use ShipMonk\MySqlParser\Ast\Statement\StatementInformationItem;
use ShipMonk\MySqlParser\Ast\StoredProgram\BlockStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\CaseStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\CaseStatementBranch;
use ShipMonk\MySqlParser\Ast\StoredProgram\CategoryCondition;
use ShipMonk\MySqlParser\Ast\StoredProgram\CloseCursorStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\ConditionCategory;
use ShipMonk\MySqlParser\Ast\StoredProgram\ConditionDeclaration;
use ShipMonk\MySqlParser\Ast\StoredProgram\ConditionValue;
use ShipMonk\MySqlParser\Ast\StoredProgram\CursorDeclaration;
use ShipMonk\MySqlParser\Ast\StoredProgram\Declaration;
use ShipMonk\MySqlParser\Ast\StoredProgram\ErrorCodeCondition;
use ShipMonk\MySqlParser\Ast\StoredProgram\FetchCursorStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\HandlerAction;
use ShipMonk\MySqlParser\Ast\StoredProgram\HandlerDeclaration;
use ShipMonk\MySqlParser\Ast\StoredProgram\IfStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\IfStatementBranch;
use ShipMonk\MySqlParser\Ast\StoredProgram\IterateStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\LeaveStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\LoopStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\NamedCondition;
use ShipMonk\MySqlParser\Ast\StoredProgram\OpenCursorStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\RepeatStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\ReturnStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\SqlStateCondition;
use ShipMonk\MySqlParser\Ast\StoredProgram\VariableDeclaration;
use ShipMonk\MySqlParser\Ast\StoredProgram\WhileStatement;
use ShipMonk\MySqlParser\Lexer\Token;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function intval;
use function ltrim;
use function str_split;
use function strcmp;
use function strlen;
use function strspn;
use function strtoupper;
use function substr;
use function trim;

/**
 * Statements of stored programs: BEGIN ... END blocks, flow control, DECLARE, cursors, SIGNAL.
 *
 * @internal
 */
final class CompoundStatementParser
{

    private const LABELED_STATEMENTS = [
        'BEGIN' => true,
        'LOOP' => true,
        'REPEAT' => true,
        'WHILE' => true,
    ];

    /**
     * Words that are not reserved, but that the server does not accept as a label without quotes
     */
    private const NON_LABEL_WORDS = [
        'ASCII' => true,
        'BEGIN' => true,
        'BYTE' => true,
        'CACHE' => true,
        'CHARSET' => true,
        'CHECKSUM' => true,
        'CLONE' => true,
        'COMMENT' => true,
        'COMMIT' => true,
        'CONTAINS' => true,
        'DEALLOCATE' => true,
        'DO' => true,
        'END' => true,
        'EXECUTE' => true,
        'FLUSH' => true,
        'FOLLOWS' => true,
        'HANDLER' => true,
        'HELP' => true,
        'IMPORT' => true,
        'INSTALL' => true,
        'LANGUAGE' => true,
        'NO' => true,
        'PRECEDES' => true,
        'PREPARE' => true,
        'REPAIR' => true,
        'RESET' => true,
        'RESTART' => true,
        'ROLLBACK' => true,
        'SAVEPOINT' => true,
        'SHUTDOWN' => true,
        'SIGNED' => true,
        'SLAVE' => true,
        'START' => true,
        'STOP' => true,
        'TRUNCATE' => true,
        'UNICODE' => true,
        'UNINSTALL' => true,
        'XA' => true,
    ];

    private const MAX_ERROR_CODE = 0xFFFFFFFF;

    private readonly TokenStream $tokens;

    public function __construct(
        private readonly ParserSession $session,
    )
    {
        $this->tokens = $session->tokens;
    }

    /**
     * Body of a stored routine, trigger or event: one statement, usually a BEGIN ... END block
     *
     * @throws SqlSyntaxException
     */
    public function parseBody(): Statement
    {
        return $this->parseBodyStatement();
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseBodyStatement(): Statement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();
        $keyword = $token->upper;

        $label = null;
        if ($tokens->isIdentifier() && $tokens->isSymbol(':', 1)) {
            $label = $this->expectLabel();
            $tokens->next();
            $token = $tokens->peek();
            $keyword = $token->upper;
            if ($token->type !== TokenType::Word || !isset(self::LABELED_STATEMENTS[$keyword])) {
                throw $tokens->error('expected BEGIN, LOOP, REPEAT or WHILE after the label');
            }
        } elseif ($tokens->isIdentifier() && !$tokens->isKeyword('DO') && $this->isLabeledKeywordAfterColon()) {
            $label = $this->expectLabel();
            $keyword = strtoupper(substr($tokens->peek()->text, 1));
        } elseif ($token->type !== TokenType::Word) {
            return $this->session->statements->parseStatement();
        }

        $expressions = $this->session->expressions;

        // The nested statements are parsed here, not in a method for each case: a deep body then needs fewer stack frames.
        switch ($keyword) {
            case 'BEGIN':
                $tokens->next();
                $declarations = $this->parseDeclarations();
                $statements = $this->parseStatementList(['END'], allowEmpty: true);
                $tokens->expectKeyword('END');
                $this->tryEndLabel($label);
                $statement = new BlockStatement($label, $declarations, $statements);
                break;

            case 'IF':
                $branches = [];
                do {
                    $branchStart = $tokens->getPosition();
                    $tokens->next();
                    $condition = $expressions->parseExpression();
                    $tokens->expectKeyword('THEN');
                    $branches[] = $tokens->locate(new IfStatementBranch($condition, $this->parseStatementList(['ELSEIF', 'ELSE', 'END'])), $branchStart);
                } while ($tokens->isKeyword('ELSEIF'));
                $else = $tokens->tryKeyword('ELSE') ? $this->parseStatementList(['END']) : null;
                $tokens->expectKeywords('END', 'IF');
                $statement = new IfStatement($branches, $else);
                break;

            case 'CASE':
                $tokens->next();
                $subject = $tokens->isKeyword('WHEN') ? null : $expressions->parseExpression();
                $branches = [];
                do {
                    $branchStart = $tokens->getPosition();
                    $tokens->expectKeyword('WHEN');
                    $when = $expressions->parseExpression();
                    $tokens->expectKeyword('THEN');
                    $branches[] = $tokens->locate(new CaseStatementBranch($when, $this->parseStatementList(['WHEN', 'ELSE', 'END'])), $branchStart);
                } while ($tokens->isKeyword('WHEN'));
                $else = $tokens->tryKeyword('ELSE') ? $this->parseStatementList(['END']) : null;
                $tokens->expectKeywords('END', 'CASE');
                $statement = new CaseStatement($subject, $branches, $else);
                break;

            case 'LOOP':
                $tokens->next();
                $statements = $this->parseStatementList(['END']);
                $tokens->expectKeywords('END', 'LOOP');
                $this->tryEndLabel($label);
                $statement = new LoopStatement($label, $statements);
                break;

            case 'REPEAT':
                $tokens->next();
                $statements = $this->parseStatementList(['UNTIL']);
                $tokens->expectKeyword('UNTIL');
                $until = $expressions->parseExpression();
                $tokens->expectKeywords('END', 'REPEAT');
                $this->tryEndLabel($label);
                $statement = new RepeatStatement($label, $statements, $until);
                break;

            case 'WHILE':
                $tokens->next();
                $condition = $expressions->parseExpression();
                $tokens->expectKeyword('DO');
                $statements = $this->parseStatementList(['END']);
                $tokens->expectKeywords('END', 'WHILE');
                $this->tryEndLabel($label);
                $statement = new WhileStatement($label, $condition, $statements);
                break;

            case 'LEAVE':
                $tokens->next();
                $statement = new LeaveStatement($this->expectLabel());
                break;

            case 'ITERATE':
                $tokens->next();
                $statement = new IterateStatement($this->expectLabel());
                break;

            case 'RETURN':
                $tokens->next();
                $statement = new ReturnStatement($expressions->parseExpression());
                break;

            case 'OPEN':
                $tokens->next();
                $statement = new OpenCursorStatement($tokens->expectIdentifier('cursor name'));
                break;

            case 'CLOSE':
                $tokens->next();
                $statement = new CloseCursorStatement($tokens->expectIdentifier('cursor name'));
                break;

            case 'FETCH':
                $tokens->next();
                if ($tokens->tryKeyword('NEXT')) {
                    $tokens->expectKeyword('FROM');
                } else {
                    $tokens->tryKeyword('FROM');
                }
                $cursor = $tokens->expectIdentifier('cursor name');
                $tokens->expectKeyword('INTO');
                $variables = [];
                do {
                    $variables[] = $this->parseVariable();
                } while ($tokens->trySymbol(','));
                $statement = new FetchCursorStatement($cursor, $variables);
                break;

            default:
                return $this->session->statements->parseStatement();
        }

        return $tokens->locate($statement, $start);
    }

    private function isLabel(): bool
    {
        return $this->tokens->isIdentifier() && !isset(self::NON_LABEL_WORDS[$this->tokens->peek()->upper]);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function expectLabel(): string
    {
        if (!$this->isLabel()) {
            throw $this->tokens->error('expected label');
        }

        return $this->tokens->expectIdentifier();
    }

    /**
     * In `label :LOOP`, the lexer reads `:LOOP` as a named placeholder.
     * The name of a placeholder ends before `$` and `é`, but a keyword does not: `:LOOPé` is not LOOP.
     */
    private function isLabeledKeywordAfterColon(): bool
    {
        $token = $this->tokens->peek(1);
        $next = $this->tokens->peek(2);

        return $token->type === TokenType::Placeholder
            && isset(self::LABELED_STATEMENTS[strtoupper(substr($token->text, 1))])
            && ($next->type !== TokenType::Word || $next->offset > $token->offset + strlen($token->text));
    }

    /**
     * Variable of a stored program that a statement writes to
     *
     * @throws SqlSyntaxException
     */
    private function parseVariable(): Identifier
    {
        $start = $this->tokens->getPosition();

        return $this->tokens->locate(new Identifier([$this->tokens->expectIdentifier('variable')]), $start);
    }

    /**
     * The end label is not in the tree. The server rejects a label that is not equal to the first one,
     * but it is not a syntax error, thus the parser accepts it.
     */
    private function tryEndLabel(?string $label): void
    {
        if ($label !== null && $this->isLabel()) {
            $this->tokens->next();
        }
    }

    /**
     * Statements that each end with a semicolon, up to one of the given keywords
     *
     * @param non-empty-list<string> $terminators
     * @param bool                   $allowEmpty  only a BEGIN ... END block can be empty
     * @return ($allowEmpty is true ? list<Statement> : non-empty-list<Statement>)
     *
     * @throws SqlSyntaxException
     */
    private function parseStatementList(
        array $terminators,
        bool $allowEmpty = false,
    ): array
    {
        $tokens = $this->tokens;
        $statements = [];

        while (!$tokens->isAnyKeyword(...$terminators) || $this->isUntilLabel()) {
            if ($tokens->isEnd()) {
                throw $tokens->error('expected ' . $terminators[0]);
            }
            $statements[] = $this->parseBodyStatement();
            $tokens->expectSymbol(';');
        }

        if ($statements === [] && !$allowEmpty) {
            throw $tokens->error('expected statement');
        }

        return $statements;
    }

    /**
     * UNTIL is not a reserved word, thus `until:` is a label.
     * `UNTIL :loop END REPEAT` has a placeholder, but `until :LOOP ...` is a label.
     */
    private function isUntilLabel(): bool
    {
        $tokens = $this->tokens;
        if ($tokens->isSymbol(':', 1)) {
            return true;
        }
        if (!$tokens->isKeyword('UNTIL') || !$this->isLabeledKeywordAfterColon()) {
            return false;
        }

        $start = $tokens->getPosition();
        $tokens->next();
        try {
            $this->session->expressions->parseExpression();

            return !$tokens->isKeywords('END', 'REPEAT');
        } catch (SqlSyntaxException $e) {
            return true;
        } finally {
            $tokens->rewind($start);
        }
    }

    /**
     * @return list<Declaration>
     *
     * @throws SqlSyntaxException
     */
    private function parseDeclarations(): array
    {
        $tokens = $this->tokens;
        $declarations = [];

        while ($tokens->isKeyword('DECLARE')) {
            $start = $tokens->getPosition();
            $tokens->next();

            if ($tokens->isAnyKeyword('CONTINUE', 'EXIT') && $tokens->isKeyword('HANDLER', 1)) {
                $action = $tokens->expectKeywordOf(HandlerAction::class);
                $tokens->next();
                $tokens->expectKeyword('FOR');
                $conditions = [];
                do {
                    $conditions[] = $this->parseHandlerCondition();
                } while ($tokens->trySymbol(','));
                $declaration = new HandlerDeclaration($action, $conditions, $this->parseBodyStatement());
            } elseif ($tokens->isKeyword('CONDITION', 1)) {
                $name = $tokens->expectIdentifier('condition name');
                $tokens->expectKeywords('CONDITION', 'FOR');
                $condition = $this->trySqlState() ?? $this->tryErrorCode() ?? throw $tokens->error('expected SQLSTATE or error code');
                $declaration = new ConditionDeclaration($name, $condition);
            } elseif ($tokens->isKeyword('CURSOR', 1)) {
                $name = $tokens->expectIdentifier('cursor name');
                $tokens->expectKeywords('CURSOR', 'FOR');
                $declaration = new CursorDeclaration($name, $this->session->queries->parseQueryExpression());
            } else {
                $names = [];
                do {
                    $names[] = $tokens->expectIdentifier('variable name');
                } while ($tokens->trySymbol(','));
                $type = $this->session->dataTypes->parseDataType();
                $collation = $tokens->tryKeyword('COLLATE') ? $this->session->dataTypes->parseCollationName() : null;
                $default = $tokens->tryKeyword('DEFAULT') ? $this->session->expressions->parseExpression() : null;
                $declaration = new VariableDeclaration($names, $type, $collation, $default);
            }

            $declarations[] = $tokens->locate($declaration, $start);
            $tokens->expectSymbol(';');
        }

        return $declarations;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseHandlerCondition(): ConditionValue
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        $condition = $this->trySqlState() ?? $this->tryErrorCode();
        if ($condition !== null) {
            return $condition;
        }

        if ($tokens->tryKeyword('NOT')) {
            $tokens->expectKeyword('FOUND');
            $category = ConditionCategory::NotFound;
        } else {
            $category = $tokens->tryKeywordOf(ConditionCategory::class);
        }

        return $tokens->locate($category !== null ? new CategoryCondition($category) : new NamedCondition($tokens->expectIdentifier('condition')), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function trySqlState(): ?SqlStateCondition
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        if (!$tokens->tryKeyword('SQLSTATE')) {
            return null;
        }
        $tokens->tryKeyword('VALUE');

        return $tokens->locate(new SqlStateCondition($tokens->expectString('SQLSTATE value')), $start);
    }

    /**
     * ulong_num: integer, decimal, float or hexadecimal number
     */
    private function tryErrorCode(): ?ErrorCodeCondition
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->tryType(TokenType::Integer)
            ?? $tokens->tryType(TokenType::Decimal)
            ?? $tokens->tryType(TokenType::Float)
            ?? $tokens->tryType(TokenType::HexLiteral);
        if ($token === null) {
            return null;
        }

        return $tokens->locate(new ErrorCodeCondition(self::errorCode($token)), $start);
    }

    /**
     * The server reads only the digits before `.` or `e`: `1062.9` is 1062, and `1e3` is 1.
     * It keeps the low 32 bits. All bits are 1 when a hexadecimal number needs more than 63 bits, or another number more than 64 bits.
     */
    private static function errorCode(Token $token): int
    {
        if ($token->type === TokenType::HexLiteral) {
            return intval(trim(substr($token->text, strlen('0x')), "'"), 16) & self::MAX_ERROR_CODE;
        }

        $digits = ltrim(substr($token->text, 0, strspn($token->text, '0123456789')), '0');
        if (strlen($digits) > 20 || (strlen($digits) === 20 && strcmp($digits, '18446744073709551615') > 0)) {
            return self::MAX_ERROR_CODE;
        }

        // more than 63 bits do not fit in an integer of PHP
        $code = 0;
        foreach (str_split($digits) as $digit) {
            $code = ($code * 10 + (int) $digit) & self::MAX_ERROR_CODE;
        }

        return $code;
    }

    /**
     * SIGNAL and RESIGNAL
     *
     * @throws SqlSyntaxException
     */
    public function parseSignal(): SignalStatement|ResignalStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $isResignal = $tokens->expectAnyKeyword('SIGNAL', 'RESIGNAL') === 'RESIGNAL';

        $condition = $this->trySqlState();
        if ($condition === null && (!$isResignal || $tokens->isIdentifier())) {
            $conditionStart = $tokens->getPosition();
            $condition = $tokens->locate(new NamedCondition($tokens->expectIdentifier('condition name')), $conditionStart);
        }

        $assignments = [];
        if ($tokens->tryKeyword('SET')) {
            do {
                $itemStart = $tokens->getPosition();
                $item = $tokens->expectKeywordOf(SignalInformationItem::class);
                $tokens->expectSymbol('=');
                $assignments[] = $tokens->locate(new SignalAssignment($item, $this->parseSignalValue()), $itemStart);
            } while ($tokens->trySymbol(','));
        }

        return $tokens->locate($isResignal ? new ResignalStatement($condition, $assignments) : new SignalStatement($condition, $assignments), $start);
    }

    /**
     * signal_allowed_expr: literal, NULL, variable or identifier
     *
     * @throws SqlSyntaxException
     */
    private function parseSignalValue(): Literal|Identifier|UserVariable|SystemVariable
    {
        $tokens = $this->tokens;

        $variable = $this->session->expressions->tryParseVariable();
        if ($variable !== null) {
            return $variable;
        }
        if ($tokens->isIdentifier() && !$tokens->isType(TokenType::String, 1)) {
            return $this->session->expressions->parseIdentifier(allowJsonOperator: false);
        }
        if ($tokens->isKeyword('NULL')) {
            $start = $tokens->getPosition();
            $tokens->next();

            return $tokens->locate(new Literal(LiteralType::Null, 'NULL', null), $start);
        }

        return $this->session->expressions->parseLiteral();
    }

    /**
     * GET [CURRENT | STACKED] DIAGNOSTICS
     *
     * @throws SqlSyntaxException
     */
    public function parseGetDiagnostics(): GetDiagnosticsStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('GET');
        $area = $tokens->tryKeywordOf(DiagnosticsArea::class) ?? DiagnosticsArea::Current;
        $tokens->expectKeyword('DIAGNOSTICS');

        if (!$tokens->tryKeyword('CONDITION')) {
            $assignments = [];
            do {
                $assignmentStart = $tokens->getPosition();
                $target = $this->parseDiagnosticsTarget();
                $assignments[] = $tokens->locate(new StatementInformationAssignment($target, $tokens->expectKeywordOf(StatementInformationItem::class)), $assignmentStart);
            } while ($tokens->trySymbol(','));

            return $tokens->locate(new GetStatementInformationStatement($area, $assignments), $start);
        }

        $conditionNumber = $this->parseSignalValue();
        $assignments = [];
        do {
            $assignmentStart = $tokens->getPosition();
            $target = $this->parseDiagnosticsTarget();
            $assignments[] = $tokens->locate(new ConditionInformationAssignment($target, $tokens->expectKeywordOf(ConditionInformationItem::class)), $assignmentStart);
        } while ($tokens->trySymbol(','));

        return $tokens->locate(new GetConditionInformationStatement($area, $conditionNumber, $assignments), $start);
    }

    /**
     * `target =` in GET DIAGNOSTICS
     *
     * @throws SqlSyntaxException
     */
    private function parseDiagnosticsTarget(): UserVariable|Identifier
    {
        $target = $this->tokens->isSingleAt()
            ? $this->session->expressions->parseUserVariable()
            : $this->parseVariable();
        $this->tokens->expectSymbol('=');

        return $target;
    }

}
