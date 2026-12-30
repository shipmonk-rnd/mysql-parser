<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Statement\DiagnosticsAssignment;
use ShipMonk\MySqlParser\Ast\Statement\DiagnosticsItem;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\SignalInformation;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;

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

    private const CONDITION_INFORMATION_ITEMS = [
        'CLASS_ORIGIN',
        'SUBCLASS_ORIGIN',
        'CONSTRAINT_CATALOG',
        'CONSTRAINT_SCHEMA',
        'CONSTRAINT_NAME',
        'CATALOG_NAME',
        'SCHEMA_NAME',
        'TABLE_NAME',
        'COLUMN_NAME',
        'CURSOR_NAME',
        'MESSAGE_TEXT',
        'MYSQL_ERRNO',
    ];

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

        $label = null;
        if ($tokens->isIdentifier() && $tokens->isSymbol(':', 1)) {
            $label = TokenStream::identifierName($token);
            $tokens->skip(2);
            $token = $tokens->peek();
            if ($token->type !== TokenType::Word || !isset(self::LABELED_STATEMENTS[$token->upper])) {
                throw $tokens->error('expected BEGIN, LOOP, REPEAT or WHILE after the label');
            }
        }

        if ($token->type !== TokenType::Word) {
            return $this->session->statements->parseStatement();
        }

        $expressions = $this->session->expressions;
        $parts = [];

        switch ($token->upper) {
            case 'BEGIN':
                $kind = StatementKind::Block;
                $tokens->next();
                $parts = $this->parseDeclarations();
                $parts = [...$parts, ...$this->parseStatementList(['END'], allowEmpty: true)];
                $tokens->expectKeyword('END');
                $this->tryEndLabel($label);
                break;

            case 'IF':
                $kind = StatementKind::If;
                $tokens->next();
                $parts[] = $expressions->parseExpression();
                $tokens->expectKeyword('THEN');
                $parts = [...$parts, ...$this->parseStatementList(['ELSEIF', 'ELSE', 'END'])];
                while ($tokens->tryKeyword('ELSEIF')) {
                    $parts[] = $expressions->parseExpression();
                    $tokens->expectKeyword('THEN');
                    $parts = [...$parts, ...$this->parseStatementList(['ELSEIF', 'ELSE', 'END'])];
                }
                if ($tokens->tryKeyword('ELSE')) {
                    $parts = [...$parts, ...$this->parseStatementList(['END'])];
                }
                $tokens->expectKeywords('END', 'IF');
                break;

            case 'CASE':
                $kind = StatementKind::Case;
                $tokens->next();
                if (!$tokens->isKeyword('WHEN')) {
                    $parts[] = $expressions->parseExpression();
                }
                do {
                    $tokens->expectKeyword('WHEN');
                    $parts[] = $expressions->parseExpression();
                    $tokens->expectKeyword('THEN');
                    $parts = [...$parts, ...$this->parseStatementList(['WHEN', 'ELSE', 'END'])];
                } while ($tokens->isKeyword('WHEN'));
                if ($tokens->tryKeyword('ELSE')) {
                    $parts = [...$parts, ...$this->parseStatementList(['END'])];
                }
                $tokens->expectKeywords('END', 'CASE');
                break;

            case 'LOOP':
                $kind = StatementKind::Loop;
                $tokens->next();
                $parts = $this->parseStatementList(['END']);
                $tokens->expectKeywords('END', 'LOOP');
                $this->tryEndLabel($label);
                break;

            case 'REPEAT':
                $kind = StatementKind::Repeat;
                $tokens->next();
                $parts = $this->parseStatementList(['UNTIL']);
                $tokens->expectKeyword('UNTIL');
                $parts[] = $expressions->parseExpression();
                $tokens->expectKeywords('END', 'REPEAT');
                $this->tryEndLabel($label);
                break;

            case 'WHILE':
                $kind = StatementKind::While;
                $tokens->next();
                $parts[] = $expressions->parseExpression();
                $tokens->expectKeyword('DO');
                $parts = [...$parts, ...$this->parseStatementList(['END'])];
                $tokens->expectKeywords('END', 'WHILE');
                $this->tryEndLabel($label);
                break;

            case 'LEAVE':
            case 'ITERATE':
                $kind = $token->upper === 'LEAVE' ? StatementKind::Leave : StatementKind::Iterate;
                $tokens->next();
                $tokens->expectIdentifier('label');
                break;

            case 'RETURN':
                $kind = StatementKind::Return;
                $tokens->next();
                $parts[] = $expressions->parseExpression();
                break;

            case 'OPEN':
            case 'CLOSE':
                $kind = $token->upper === 'OPEN' ? StatementKind::OpenCursor : StatementKind::CloseCursor;
                $tokens->next();
                $tokens->expectIdentifier('cursor name');
                break;

            case 'FETCH':
                $kind = StatementKind::FetchCursor;
                $tokens->next();
                if ($tokens->tryKeyword('NEXT')) {
                    $tokens->expectKeyword('FROM');
                } else {
                    $tokens->tryKeyword('FROM');
                }
                $tokens->expectIdentifier('cursor name');
                $tokens->expectKeyword('INTO');
                do {
                    $tokens->expectIdentifier('variable');
                } while ($tokens->trySymbol(','));
                break;

            default:
                return $this->session->statements->parseStatement();
        }

        return $tokens->locate(new GenericStatement($kind, isChecked: true, parts: $parts, returnsRowset: false), $start);
    }

    private function tryEndLabel(?string $label): void
    {
        if ($label !== null && $this->tokens->isIdentifier()) {
            $this->tokens->next();
        }
    }

    /**
     * Statements that each end with a semicolon, up to one of the given keywords
     *
     * @param non-empty-list<string> $terminators
     * @param bool                   $allowEmpty  only a BEGIN ... END block can be empty
     * @return list<Statement>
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

        while (!$tokens->isAnyKeyword(...$terminators)) {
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
     * DECLARE statements at the start of a block
     *
     * @return list<Node> data types, default values, cursor queries and handler statements
     *
     * @throws SqlSyntaxException
     */
    private function parseDeclarations(): array
    {
        $tokens = $this->tokens;
        $parts = [];

        while ($tokens->tryKeyword('DECLARE')) {
            if ($tokens->isAnyKeyword('CONTINUE', 'EXIT') && $tokens->isKeyword('HANDLER', 1)) {
                $tokens->skip(2);
                $tokens->expectKeyword('FOR');
                do {
                    $this->parseConditionValue(handler: true);
                } while ($tokens->trySymbol(','));
                $parts[] = $this->parseBodyStatement();
            } elseif ($tokens->isKeyword('CONDITION', 1)) {
                $tokens->expectIdentifier('condition name');
                $tokens->expectKeywords('CONDITION', 'FOR');
                $this->parseConditionValue(handler: false);
            } elseif ($tokens->isKeyword('CURSOR', 1)) {
                $tokens->expectIdentifier('cursor name');
                $tokens->expectKeywords('CURSOR', 'FOR');
                $parts[] = $this->session->queries->parseQueryExpression();
            } else {
                do {
                    $tokens->expectIdentifier('variable name');
                } while ($tokens->trySymbol(','));
                $parts[] = $this->session->dataTypes->parseDataType();
                if ($tokens->tryKeyword('COLLATE')) {
                    $this->session->dataTypes->parseCollationName();
                }
                if ($tokens->tryKeyword('DEFAULT')) {
                    $parts[] = $this->session->expressions->parseExpression();
                }
            }

            $tokens->expectSymbol(';');
        }

        return $parts;
    }

    /**
     * @param bool $handler a handler accepts also SQLWARNING, NOT FOUND, SQLEXCEPTION and a condition name
     *
     * @throws SqlSyntaxException
     */
    private function parseConditionValue(bool $handler): void
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('SQLSTATE')) {
            $tokens->tryKeyword('VALUE');
            $tokens->expectString('SQLSTATE value');

            return;
        }

        if ($tokens->tryType(TokenType::Integer) !== null) {
            return;
        }

        if (!$handler) {
            throw $tokens->error('expected SQLSTATE or error code');
        }

        if ($tokens->tryAnyKeyword('SQLWARNING', 'SQLEXCEPTION') !== null) {
            return;
        }
        if ($tokens->tryKeyword('NOT')) {
            $tokens->expectKeyword('FOUND');

            return;
        }

        $tokens->expectIdentifier('condition');
    }

    /**
     * SIGNAL and RESIGNAL
     *
     * @throws SqlSyntaxException
     */
    public function parseSignal(): GenericStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $isResignal = $tokens->expectAnyKeyword('SIGNAL', 'RESIGNAL') === 'RESIGNAL';

        if ($tokens->tryKeyword('SQLSTATE')) {
            $tokens->tryKeyword('VALUE');
            $tokens->expectString('SQLSTATE value');
        } elseif (!$isResignal || ($tokens->isIdentifier() && !$tokens->isKeyword('SET'))) {
            $tokens->expectIdentifier('condition name');
        }

        $values = [];
        if ($tokens->tryKeyword('SET')) {
            do {
                $itemStart = $tokens->getPosition();
                $item = DiagnosticsItem::from($tokens->expectAnyKeyword(...self::CONDITION_INFORMATION_ITEMS));
                $tokens->expectSymbol('=');
                $values[] = $tokens->locate(new SignalInformation($item, $this->parseSignalValue()), $itemStart);
            } while ($tokens->trySymbol(','));
        }

        return $tokens->locate(new GenericStatement($isResignal ? StatementKind::Resignal : StatementKind::Signal, isChecked: true, parts: $values, returnsRowset: false), $start);
    }

    /**
     * signal_allowed_expr: literal, NULL, variable or identifier
     *
     * @throws SqlSyntaxException
     */
    private function parseSignalValue(): Expression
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
    public function parseGetDiagnostics(): GenericStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('GET');
        $tokens->tryAnyKeyword('CURRENT', 'STACKED');
        $tokens->expectKeyword('DIAGNOSTICS');

        $parts = [];
        $isCondition = $tokens->tryKeyword('CONDITION');
        if ($isCondition) {
            $parts[] = $this->parseSignalValue();
        }

        do {
            $assignmentStart = $tokens->getPosition();
            $target = $tokens->isSingleAt()
                ? $this->session->expressions->parseUserVariable()
                : $tokens->locate(new Identifier([$tokens->expectIdentifier('variable')]), $assignmentStart);
            $tokens->expectSymbol('=');
            $item = DiagnosticsItem::from($isCondition
                ? $tokens->expectAnyKeyword('RETURNED_SQLSTATE', ...self::CONDITION_INFORMATION_ITEMS)
                : $tokens->expectAnyKeyword('NUMBER', 'ROW_COUNT'));
            $parts[] = $tokens->locate(new DiagnosticsAssignment($target, $item), $assignmentStart);
        } while ($tokens->trySymbol(','));

        return $tokens->locate(new GenericStatement(StatementKind::GetDiagnostics, isChecked: true, parts: $parts, returnsRowset: false), $start);
    }

}
