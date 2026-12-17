<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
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

        switch ($token->upper) {
            case 'BEGIN':
                $tokens->next();
                $this->parseDeclarations();
                $this->parseStatementList(['END'], allowEmpty: true);
                $tokens->expectKeyword('END');
                $this->tryEndLabel($label);
                break;

            case 'IF':
                $tokens->next();
                $this->session->expressions->parseExpression();
                $tokens->expectKeyword('THEN');
                $this->parseStatementList(['ELSEIF', 'ELSE', 'END']);
                while ($tokens->tryKeyword('ELSEIF')) {
                    $this->session->expressions->parseExpression();
                    $tokens->expectKeyword('THEN');
                    $this->parseStatementList(['ELSEIF', 'ELSE', 'END']);
                }
                if ($tokens->tryKeyword('ELSE')) {
                    $this->parseStatementList(['END']);
                }
                $tokens->expectKeywords('END', 'IF');
                break;

            case 'CASE':
                $tokens->next();
                if (!$tokens->isKeyword('WHEN')) {
                    $this->session->expressions->parseExpression();
                }
                do {
                    $tokens->expectKeyword('WHEN');
                    $this->session->expressions->parseExpression();
                    $tokens->expectKeyword('THEN');
                    $this->parseStatementList(['WHEN', 'ELSE', 'END']);
                } while ($tokens->isKeyword('WHEN'));
                if ($tokens->tryKeyword('ELSE')) {
                    $this->parseStatementList(['END']);
                }
                $tokens->expectKeywords('END', 'CASE');
                break;

            case 'LOOP':
                $tokens->next();
                $this->parseStatementList(['END']);
                $tokens->expectKeywords('END', 'LOOP');
                $this->tryEndLabel($label);
                break;

            case 'REPEAT':
                $tokens->next();
                $this->parseStatementList(['UNTIL']);
                $tokens->expectKeyword('UNTIL');
                $this->session->expressions->parseExpression();
                $tokens->expectKeywords('END', 'REPEAT');
                $this->tryEndLabel($label);
                break;

            case 'WHILE':
                $tokens->next();
                $this->session->expressions->parseExpression();
                $tokens->expectKeyword('DO');
                $this->parseStatementList(['END']);
                $tokens->expectKeywords('END', 'WHILE');
                $this->tryEndLabel($label);
                break;

            case 'LEAVE':
            case 'ITERATE':
                $tokens->next();
                $tokens->expectIdentifier('label');
                break;

            case 'RETURN':
                $tokens->next();
                $this->session->expressions->parseExpression();
                break;

            case 'OPEN':
            case 'CLOSE':
                $tokens->next();
                $tokens->expectIdentifier('cursor name');
                break;

            case 'FETCH':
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

        return $tokens->locate(new GenericStatement(StatementKind::Compound, isChecked: true), $start);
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
     *
     * @throws SqlSyntaxException
     */
    private function parseStatementList(
        array $terminators,
        bool $allowEmpty = false,
    ): void
    {
        $tokens = $this->tokens;
        $count = 0;

        while (!$tokens->isAnyKeyword(...$terminators)) {
            if ($tokens->isEnd()) {
                throw $tokens->error('expected ' . $terminators[0]);
            }
            $this->parseBodyStatement();
            $tokens->expectSymbol(';');
            $count++;
        }

        if ($count === 0 && !$allowEmpty) {
            throw $tokens->error('expected statement');
        }
    }

    /**
     * DECLARE statements at the start of a block
     *
     * @throws SqlSyntaxException
     */
    private function parseDeclarations(): void
    {
        $tokens = $this->tokens;

        while ($tokens->tryKeyword('DECLARE')) {
            if ($tokens->isAnyKeyword('CONTINUE', 'EXIT') && $tokens->isKeyword('HANDLER', 1)) {
                $tokens->skip(2);
                $tokens->expectKeyword('FOR');
                do {
                    $this->parseConditionValue(handler: true);
                } while ($tokens->trySymbol(','));
                $this->parseBodyStatement();
            } elseif ($tokens->isKeyword('CONDITION', 1)) {
                $tokens->expectIdentifier('condition name');
                $tokens->expectKeywords('CONDITION', 'FOR');
                $this->parseConditionValue(handler: false);
            } elseif ($tokens->isKeyword('CURSOR', 1)) {
                $tokens->expectIdentifier('cursor name');
                $tokens->expectKeywords('CURSOR', 'FOR');
                $this->session->queries->parseQueryExpression();
            } else {
                do {
                    $tokens->expectIdentifier('variable name');
                } while ($tokens->trySymbol(','));
                $this->session->dataTypes->parseDataType();
                if ($tokens->tryKeyword('COLLATE')) {
                    $this->session->dataTypes->parseCollationName();
                }
                if ($tokens->tryKeyword('DEFAULT')) {
                    $this->session->expressions->parseExpression();
                }
            }

            $tokens->expectSymbol(';');
        }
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

        if ($tokens->tryKeyword('SET')) {
            do {
                $tokens->expectAnyKeyword(...self::CONDITION_INFORMATION_ITEMS);
                $tokens->expectSymbol('=');
                $this->parseSignalValue();
            } while ($tokens->trySymbol(','));
        }

        return $tokens->locate(new GenericStatement(StatementKind::Diagnostics, isChecked: true), $start);
    }

    /**
     * signal_allowed_expr: literal, NULL, variable or identifier
     *
     * @throws SqlSyntaxException
     */
    private function parseSignalValue(): void
    {
        $tokens = $this->tokens;

        if ($tokens->tryType(TokenType::UserVariable) !== null || $tokens->tryType(TokenType::SystemVariable) !== null) {
            return;
        }
        if ($tokens->isIdentifier() && !$tokens->isType(TokenType::String, 1)) {
            $this->session->expressions->parseIdentifier(allowJsonOperator: false);

            return;
        }
        if (!$tokens->tryKeyword('NULL')) {
            $this->session->expressions->parseLiteral();
        }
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

        $isCondition = $tokens->tryKeyword('CONDITION');
        if ($isCondition) {
            $this->parseSignalValue();
        }

        do {
            if ($tokens->tryType(TokenType::UserVariable) === null) {
                $tokens->expectIdentifier('variable');
            }
            $tokens->expectSymbol('=');
            if ($isCondition) {
                $tokens->expectAnyKeyword('RETURNED_SQLSTATE', ...self::CONDITION_INFORMATION_ITEMS);
            } else {
                $tokens->expectAnyKeyword('NUMBER', 'ROW_COUNT');
            }
        } while ($tokens->trySymbol(','));

        return $tokens->locate(new GenericStatement(StatementKind::Diagnostics, isChecked: true), $start);
    }

}
