<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use LogicException;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Statement\DeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\ExplainStatement;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\InsertStatement;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\Statement\UpdateStatement;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function in_array;
use function strtoupper;

/**
 * Statements other than data manipulation and schema definition: SET, SHOW, EXPLAIN, transactions, locks, ...
 * The parser checks the common ones against the grammar. It accepts the rest by their leading keyword.
 *
 * @internal
 */
final class UtilityParser
{

    /**
     * Statements that the parser accepts without a grammar check: leading keyword => kind
     */
    private const UNCHECKED_STATEMENTS = [
        'SHOW' => StatementKind::Show,
        'HELP' => StatementKind::Help,
        'HANDLER' => StatementKind::Handler,
        'LOAD' => StatementKind::Load,
        'IMPORT' => StatementKind::ImportTable,
        'XA' => StatementKind::Transaction,
        'ANALYZE' => StatementKind::TableMaintenance,
        'CHECK' => StatementKind::TableMaintenance,
        'CHECKSUM' => StatementKind::TableMaintenance,
        'OPTIMIZE' => StatementKind::TableMaintenance,
        'REPAIR' => StatementKind::TableMaintenance,
        'CACHE' => StatementKind::TableMaintenance,
        'GRANT' => StatementKind::UserManagement,
        'REVOKE' => StatementKind::UserManagement,
        'CHANGE' => StatementKind::Replication,
        'PURGE' => StatementKind::Replication,
        'STOP' => StatementKind::Replication,
        'FLUSH' => StatementKind::ServerAdministration,
        'RESET' => StatementKind::ServerAdministration,
        'INSTALL' => StatementKind::ServerAdministration,
        'UNINSTALL' => StatementKind::ServerAdministration,
        'SHUTDOWN' => StatementKind::ServerAdministration,
        'RESTART' => StatementKind::ServerAdministration,
        'CLONE' => StatementKind::ServerAdministration,
        'BINLOG' => StatementKind::ServerAdministration,
        'GET' => StatementKind::Diagnostics,
    ];

    private const VARIABLE_SCOPES = ['GLOBAL', 'SESSION', 'LOCAL', 'PERSIST', 'PERSIST_ONLY'];

    private readonly TokenStream $tokens;

    public function __construct(
        private readonly ParserSession $session,
    )
    {
        $this->tokens = $session->tokens;
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseStatement(): Statement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();
        $keyword = $token->upper;

        switch ($keyword) {
            case 'SET':
                return $this->parseSet();

            case 'EXPLAIN':
            case 'DESC':
                return $this->parseExplain();

            case 'USE':
                $tokens->next();
                $tokens->expectIdentifier('database name');

                return $tokens->locate(new GenericStatement(StatementKind::Use, isChecked: true, parts: []), $start);

            case 'KILL':
                $tokens->next();
                $tokens->tryAnyKeyword('CONNECTION', 'QUERY');
                $id = $this->session->expressions->parseExpression();

                return $tokens->locate(new GenericStatement(StatementKind::Kill, isChecked: true, parts: [$id]), $start);

            case 'START':
                if (!$tokens->isKeyword('TRANSACTION', 1)) {
                    if (!$tokens->isKeyword('SLAVE', 1) && !$tokens->isKeyword('REPLICA', 1) && !$tokens->isKeyword('GROUP_REPLICATION', 1)) {
                        $tokens->next();

                        throw $tokens->error('expected TRANSACTION, REPLICA or GROUP_REPLICATION');
                    }

                    return $this->parseUnchecked(StatementKind::Replication);
                }
                $tokens->skip(2);
                if ($tokens->isAnyKeyword('WITH', 'READ')) {
                    $hasAccessMode = false;
                    do {
                        if ($tokens->tryKeyword('WITH')) {
                            $tokens->expectKeywords('CONSISTENT', 'SNAPSHOT');
                            continue;
                        }
                        if ($hasAccessMode) {
                            throw $tokens->error('the access mode is given twice');
                        }
                        $tokens->expectKeyword('READ');
                        $tokens->expectAnyKeyword('ONLY', 'WRITE');
                        $hasAccessMode = true;
                    } while ($tokens->trySymbol(','));
                }

                return $tokens->locate(new GenericStatement(StatementKind::Transaction, isChecked: true, parts: []), $start);

            case 'BEGIN':
                $tokens->next();
                $tokens->tryKeyword('WORK');

                return $tokens->locate(new GenericStatement(StatementKind::Transaction, isChecked: true, parts: []), $start);

            case 'COMMIT':
            case 'ROLLBACK':
                $tokens->next();
                $tokens->tryKeyword('WORK');
                if ($keyword === 'ROLLBACK' && $tokens->tryKeyword('TO')) {
                    $tokens->tryKeyword('SAVEPOINT');
                    $tokens->expectIdentifier('savepoint name');

                    return $tokens->locate(new GenericStatement(StatementKind::Transaction, isChecked: true, parts: []), $start);
                }
                $hasChain = false;
                if ($tokens->tryKeyword('AND')) {
                    $hasChain = !$tokens->tryKeyword('NO');
                    $tokens->expectKeyword('CHAIN');
                }
                if ($tokens->tryKeyword('NO')) {
                    $tokens->expectKeyword('RELEASE');
                } elseif ($tokens->isKeyword('RELEASE')) {
                    if ($hasChain) {
                        throw $tokens->error('CHAIN and RELEASE exclude each other');
                    }
                    $tokens->next();
                }

                return $tokens->locate(new GenericStatement(StatementKind::Transaction, isChecked: true, parts: []), $start);

            case 'SAVEPOINT':
                $tokens->next();
                $tokens->expectIdentifier('savepoint name');

                return $tokens->locate(new GenericStatement(StatementKind::Transaction, isChecked: true, parts: []), $start);

            case 'RELEASE':
                $tokens->next();
                $tokens->expectKeyword('SAVEPOINT');
                $tokens->expectIdentifier('savepoint name');

                return $tokens->locate(new GenericStatement(StatementKind::Transaction, isChecked: true, parts: []), $start);

            case 'LOCK':
                $tokens->next();
                if ($tokens->tryKeyword('INSTANCE')) {
                    $tokens->expectKeywords('FOR', 'BACKUP');

                    return $tokens->locate(new GenericStatement(StatementKind::LockInstance, isChecked: true, parts: []), $start);
                }
                $tokens->expectAnyKeyword('TABLES', 'TABLE');
                $tables = [];
                do {
                    $tables[] = $this->session->queries->parseQualifiedName();
                    $this->session->queries->tryParseAlias(allowString: false);
                    if ($tokens->tryKeyword('READ')) {
                        $tokens->tryKeyword('LOCAL');
                    } else {
                        $tokens->tryKeyword('LOW_PRIORITY');
                        $tokens->expectKeyword('WRITE');
                    }
                } while ($tokens->trySymbol(','));

                return $tokens->locate(new GenericStatement(StatementKind::LockTables, isChecked: true, parts: $tables), $start);

            case 'UNLOCK':
                $tokens->next();
                if ($tokens->tryKeyword('INSTANCE')) {
                    return $tokens->locate(new GenericStatement(StatementKind::LockInstance, isChecked: true, parts: []), $start);
                }
                $tokens->expectAnyKeyword('TABLES', 'TABLE');

                return $tokens->locate(new GenericStatement(StatementKind::UnlockTables, isChecked: true, parts: []), $start);

            case 'PREPARE':
                $tokens->next();
                $tokens->expectIdentifier('statement name');
                $tokens->expectKeyword('FROM');
                if ($tokens->tryType(TokenType::String) === null && $tokens->tryType(TokenType::UserVariable) === null) {
                    throw $tokens->error('expected string or user variable');
                }

                return $tokens->locate(new GenericStatement(StatementKind::Prepared, isChecked: true, parts: []), $start);

            case 'EXECUTE':
                $tokens->next();
                $tokens->expectIdentifier('statement name');
                if ($tokens->tryKeyword('USING')) {
                    do {
                        $tokens->expectType(TokenType::UserVariable, 'user variable');
                    } while ($tokens->trySymbol(','));
                }

                return $tokens->locate(new GenericStatement(StatementKind::Prepared, isChecked: true, parts: []), $start);

            case 'DEALLOCATE':
                $tokens->next();
                $tokens->expectKeyword('PREPARE');
                $tokens->expectIdentifier('statement name');

                return $tokens->locate(new GenericStatement(StatementKind::Prepared, isChecked: true, parts: []), $start);

            case 'SIGNAL':
            case 'RESIGNAL':
                return $this->session->compound->parseSignal();

            default:
                if (!isset(self::UNCHECKED_STATEMENTS[$keyword])) {
                    throw $tokens->error('expected statement');
                }
                if ($keyword === 'GET') {
                    return $this->session->compound->parseGetDiagnostics();
                }

                $hasArguments = !$tokens->isType(TokenType::End, 1) && !$tokens->isSymbol(';', 1);
                if (!$hasArguments && $keyword !== 'SHUTDOWN' && $keyword !== 'RESTART') {
                    $tokens->next();

                    throw $tokens->error('unexpected end of the statement');
                }

                $returnsRowset = match ($keyword) {
                    'HANDLER' => $tokens->isKeyword('READ', 2),
                    'LOAD' => $tokens->isKeyword('INDEX', 1),
                    'XA' => $tokens->isKeyword('RECOVER', 1),
                    default => false,
                };

                return $this->parseUnchecked(self::UNCHECKED_STATEMENTS[$keyword], $returnsRowset);
        }
    }

    /**
     * Accepts the rest of the statement without a grammar check.
     */
    public function parseUnchecked(
        StatementKind $kind = StatementKind::UserManagement,
        bool $returnsRowset = false,
    ): GenericStatement
    {
        $start = $this->tokens->getPosition();
        $this->skipToStatementEnd();

        return $this->tokens->locate(new GenericStatement($kind, isChecked: false, parts: [], returnsRowset: $returnsRowset), $start);
    }

    public function skipToStatementEnd(): void
    {
        $tokens = $this->tokens;
        while (!$tokens->isEnd() && !$tokens->isSymbol(';')) {
            $tokens->next();
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseSet(): GenericStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('SET');

        $isUnchecked = $tokens->isKeyword('PASSWORD')
            || $tokens->isKeyword('ROLE')
            || $tokens->isKeywords('DEFAULT', 'ROLE')
            || $tokens->isKeywords('RESOURCE', 'GROUP');
        if ($isUnchecked) {
            $this->skipToStatementEnd();

            return $tokens->locate(new GenericStatement(StatementKind::Set, isChecked: false, parts: []), $start);
        }

        $hasScope = $tokens->isAnyKeyword(...self::VARIABLE_SCOPES);
        $firstScope = $hasScope ? $tokens->peek()->upper : null;

        if ($tokens->isKeyword('TRANSACTION', $hasScope ? 1 : 0) && ($firstScope === null || $firstScope === 'GLOBAL' || $firstScope === 'SESSION' || $firstScope === 'LOCAL')) {
            $tokens->skip($hasScope ? 2 : 1);
            $this->parseTransactionCharacteristics();

            return $tokens->locate(new GenericStatement(StatementKind::Set, isChecked: true, parts: []), $start);
        }

        $values = [];
        do {
            $value = $this->parseSetItem();
            if ($value !== null) {
                $values[] = $value;
            }
        } while ($tokens->trySymbol(','));

        return $tokens->locate(new GenericStatement(StatementKind::Set, isChecked: true, parts: $values), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseTransactionCharacteristics(): void
    {
        $tokens = $this->tokens;

        $hasIsolationLevel = false;
        $hasAccessMode = false;

        do {
            if ($tokens->isKeyword('ISOLATION') ? $hasIsolationLevel : $hasAccessMode) {
                throw $tokens->error('the characteristic is given twice');
            }

            if ($tokens->tryKeyword('ISOLATION')) {
                $hasIsolationLevel = true;
                $tokens->expectKeyword('LEVEL');
                if ($tokens->tryKeyword('READ')) {
                    $tokens->expectAnyKeyword('UNCOMMITTED', 'COMMITTED');
                } elseif ($tokens->tryKeyword('REPEATABLE')) {
                    $tokens->expectKeyword('READ');
                } else {
                    $tokens->expectKeyword('SERIALIZABLE');
                }
            } else {
                $hasAccessMode = true;
                $tokens->expectKeyword('READ');
                $tokens->expectAnyKeyword('ONLY', 'WRITE');
            }
        } while ($tokens->trySymbol(','));
    }

    /**
     * One assignment of a SET statement
     *
     * @return Expression|null the value, null for a keyword value and for SET NAMES and SET CHARACTER SET
     *
     * @throws SqlSyntaxException
     */
    private function parseSetItem(): ?Expression
    {
        $tokens = $this->tokens;
        $dataTypes = $this->session->dataTypes;

        if ($tokens->isKeyword('NAMES') && !$tokens->isSymbol('=', 1) && !$tokens->isSymbol(':=', 1)) {
            $tokens->next();
            if (!$tokens->tryKeyword('DEFAULT')) {
                $dataTypes->parseCharsetName();
                if ($tokens->tryKeyword('COLLATE')) {
                    $dataTypes->parseCollationName();
                }
            }

            return null;
        }

        if ($dataTypes->isCharacterSetKeyword() && !$tokens->isSymbol('=', 1) && !$tokens->isSymbol(':=', 1)) {
            $dataTypes->tryCharacterSetKeyword();
            if (!$tokens->tryKeyword('DEFAULT')) {
                $dataTypes->parseCharsetName();
            }

            return null;
        }

        if ($tokens->tryType(TokenType::UserVariable) !== null) {
            $this->expectAssignment();

            return $this->session->expressions->parseExpression();
        }

        if ($tokens->tryType(TokenType::SystemVariable) === null) {
            // a scope keyword is not usable as the variable name
            $tokens->tryAnyKeyword(...self::VARIABLE_SCOPES);
            if ($tokens->isAnyKeyword('NAMES', ...self::VARIABLE_SCOPES)) {
                throw $tokens->error('expected variable name');
            }

            // system variable, variable of a stored program, or NEW.column in a trigger
            if (!$tokens->tryKeyword('DEFAULT')) {
                $name = $tokens->expectIdentifier('variable name');
                // the server grammar rejects a scope name as the first part of `name.name`, also a quoted one
                if ($tokens->isSymbol('.') && in_array(strtoupper($name), ['GLOBAL', 'LOCAL', 'SESSION'], true)) {
                    throw $tokens->error('expected variable name');
                }
            } elseif (!$tokens->isSymbol('.')) {
                throw $tokens->error("expected '.'");
            }
            if ($tokens->trySymbol('.')) {
                $tokens->expectIdentifierAfterDot();
            }
        }

        $this->expectAssignment();

        // set_expr_or_default: a keyword is the value only at the end of the assignment. BINARY 'a', ROW(1, 2) and DEFAULT(a) are expressions.
        $isKeywordValue = $tokens->isAnyKeyword('DEFAULT', 'ON', 'ALL', 'BINARY', 'ROW', 'SYSTEM')
            && ($tokens->isSymbol(',', 1) || $tokens->isSymbol(';', 1) || $tokens->isType(TokenType::End, 1));
        if ($isKeywordValue) {
            $tokens->next();

            return null;
        }

        return $this->session->expressions->parseExpression();
    }

    /**
     * @throws SqlSyntaxException
     */
    private function expectAssignment(): void
    {
        if (!$this->tokens->trySymbol('=') && !$this->tokens->trySymbol(':=')) {
            throw $this->tokens->error("expected '='");
        }
    }

    /**
     * EXPLAIN, DESCRIBE and DESC: description of a table, or the execution plan of a statement
     *
     * @throws SqlSyntaxException
     */
    private function parseExplain(): Statement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->next();

        $analyze = false;
        $format = null;
        if ($tokens->isKeyword('ANALYZE') && !$tokens->isType(TokenType::End, 1) && !$tokens->isSymbol(';', 1)) {
            $tokens->next();
            $analyze = true;
        }
        if ($tokens->isKeyword('FORMAT') && $tokens->isSymbol('=', 1)) {
            $tokens->skip(2);
            $format = $tokens->expectIdentifierOrString('format name');
        }
        $hasOptions = $analyze || $format !== null;

        if ($tokens->tryKeyword('FOR')) {
            $tokens->expectKeyword('CONNECTION');
            $tokens->expectUnsignedInteger('connection id');

            return $tokens->locate(new GenericStatement(StatementKind::Explain, isChecked: true, parts: []), $start);
        }

        $isExplainable = $tokens->isAnyKeyword('SELECT', 'WITH', 'TABLE', 'INSERT', 'REPLACE', 'UPDATE', 'DELETE')
            || $tokens->isSymbol('(')
            || ($tokens->isKeyword('VALUES') && $tokens->isKeyword('ROW', 1));

        if ($isExplainable) {
            if ($tokens->isKeyword('TABLE') && !$hasOptions && !$tokens->isIdentifier(1)) {
                $isExplainable = false;
            }
        }

        if ($isExplainable) {
            $statement = $this->session->statements->parseStatement();
            if (!$statement instanceof SelectStatement && !$statement instanceof InsertStatement && !$statement instanceof UpdateStatement && !$statement instanceof DeleteStatement) {
                throw new LogicException('Unexpected explained statement ' . $statement::class);
            }

            return $tokens->locate(new ExplainStatement($analyze, $format, $statement), $start);
        }

        if ($hasOptions) {
            throw $tokens->error('expected statement');
        }

        $table = $this->session->queries->parseQualifiedName();
        if ($tokens->tryType(TokenType::String) === null) {
            $tokens->tryIdentifier();
        }

        return $tokens->locate(new GenericStatement(StatementKind::Describe, isChecked: true, parts: [$table]), $start);
    }

}
