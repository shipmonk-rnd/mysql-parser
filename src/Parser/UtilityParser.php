<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use LogicException;
use ShipMonk\MySqlParser\Ast\Expression\DefaultKeyword;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\SystemVariable;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;
use ShipMonk\MySqlParser\Ast\Expression\VariableScope;
use ShipMonk\MySqlParser\Ast\Statement\DeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\ExplainForConnectionStatement;
use ShipMonk\MySqlParser\Ast\Statement\ExplainStatement;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\InsertStatement;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\Statement\UpdateStatement;
use ShipMonk\MySqlParser\Ast\Statement\VariableAssignment;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function implode;
use function in_array;
use function ltrim;
use function strcmp;
use function strlen;
use function strtolower;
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
        'HELP' => StatementKind::Help,
        'HANDLER' => StatementKind::Handler,
        'LOAD' => StatementKind::Load,
        'IMPORT' => StatementKind::ImportTable,
        'XA' => StatementKind::Xa,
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
        'GET' => StatementKind::GetDiagnostics,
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

            case 'SHOW':
                return $this->session->show->parseShow();

            case 'USE':
                $tokens->next();
                $tokens->expectIdentifier('database name');

                return $tokens->locate(new GenericStatement(StatementKind::Use, isChecked: true, parts: [], returnsRowset: false), $start);

            case 'KILL':
                $tokens->next();
                $tokens->tryAnyKeyword('CONNECTION', 'QUERY');
                $id = $this->session->expressions->parseExpression();

                return $tokens->locate(new GenericStatement(StatementKind::Kill, isChecked: true, parts: [$id], returnsRowset: false), $start);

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

                return $tokens->locate(new GenericStatement(StatementKind::StartTransaction, isChecked: true, parts: [], returnsRowset: false), $start);

            case 'BEGIN':
                $tokens->next();
                $tokens->tryKeyword('WORK');

                return $tokens->locate(new GenericStatement(StatementKind::StartTransaction, isChecked: true, parts: [], returnsRowset: false), $start);

            case 'COMMIT':
            case 'ROLLBACK':
                $tokens->next();
                $tokens->tryKeyword('WORK');
                if ($keyword === 'ROLLBACK' && $tokens->tryKeyword('TO')) {
                    $tokens->tryKeyword('SAVEPOINT');
                    $tokens->expectIdentifier('savepoint name');

                    return $tokens->locate(new GenericStatement(StatementKind::RollbackToSavepoint, isChecked: true, parts: [], returnsRowset: false), $start);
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

                return $tokens->locate(new GenericStatement($keyword === 'COMMIT' ? StatementKind::Commit : StatementKind::Rollback, isChecked: true, parts: [], returnsRowset: false), $start);

            case 'SAVEPOINT':
                $tokens->next();
                $tokens->expectIdentifier('savepoint name');

                return $tokens->locate(new GenericStatement(StatementKind::Savepoint, isChecked: true, parts: [], returnsRowset: false), $start);

            case 'RELEASE':
                $tokens->next();
                $tokens->expectKeyword('SAVEPOINT');
                $tokens->expectIdentifier('savepoint name');

                return $tokens->locate(new GenericStatement(StatementKind::ReleaseSavepoint, isChecked: true, parts: [], returnsRowset: false), $start);

            case 'LOCK':
                $tokens->next();
                if ($tokens->tryKeyword('INSTANCE')) {
                    $tokens->expectKeywords('FOR', 'BACKUP');

                    return $tokens->locate(new GenericStatement(StatementKind::LockInstance, isChecked: true, parts: [], returnsRowset: false), $start);
                }
                $tokens->expectAnyKeyword('TABLES', 'TABLE');
                $tables = [];
                do {
                    $tables[] = $this->session->queries->parseTableName();
                    $this->session->queries->tryParseAlias(allowString: false);
                    if ($tokens->tryKeyword('READ')) {
                        $tokens->tryKeyword('LOCAL');
                    } else {
                        $tokens->tryKeyword('LOW_PRIORITY');
                        $tokens->expectKeyword('WRITE');
                    }
                } while ($tokens->trySymbol(','));

                return $tokens->locate(new GenericStatement(StatementKind::LockTables, isChecked: true, parts: $tables, returnsRowset: false), $start);

            case 'UNLOCK':
                $tokens->next();
                if ($tokens->tryKeyword('INSTANCE')) {
                    return $tokens->locate(new GenericStatement(StatementKind::UnlockInstance, isChecked: true, parts: [], returnsRowset: false), $start);
                }
                $tokens->expectAnyKeyword('TABLES', 'TABLE');

                return $tokens->locate(new GenericStatement(StatementKind::UnlockTables, isChecked: true, parts: [], returnsRowset: false), $start);

            case 'PREPARE':
                $tokens->next();
                $tokens->expectIdentifier('statement name');
                $tokens->expectKeyword('FROM');
                if ($tokens->isSingleAt()) {
                    $source = $this->session->expressions->parseUserVariable();
                } elseif ($tokens->isType(TokenType::String)) {
                    $sourceStart = $tokens->getPosition();
                    $source = $tokens->locate(new Literal(LiteralType::String, $tokens->stringValue($tokens->next()), null), $sourceStart);
                } else {
                    throw $tokens->error('expected string or user variable');
                }

                return $tokens->locate(new GenericStatement(StatementKind::Prepare, isChecked: true, parts: [$source], returnsRowset: false), $start);

            case 'EXECUTE':
                $tokens->next();
                $tokens->expectIdentifier('statement name');
                $variables = [];
                if ($tokens->tryKeyword('USING')) {
                    do {
                        $variables[] = $this->session->expressions->parseUserVariable();
                    } while ($tokens->trySymbol(','));
                }

                return $tokens->locate(new GenericStatement(StatementKind::Execute, isChecked: true, parts: $variables, returnsRowset: false), $start);

            case 'DEALLOCATE':
                $tokens->next();
                $tokens->expectKeyword('PREPARE');
                $tokens->expectIdentifier('statement name');

                return $tokens->locate(new GenericStatement(StatementKind::Deallocate, isChecked: true, parts: [], returnsRowset: false), $start);

            case 'ANALYZE':
            case 'CHECK':
            case 'CHECKSUM':
            case 'OPTIMIZE':
            case 'REPAIR':
            case 'CACHE':
                return $this->session->tableMaintenance->parseStatement();

            case 'GRANT':
                return $this->session->accounts->parseGrant();

            case 'REVOKE':
                return $this->session->accounts->parseRevoke();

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
                if ($keyword === 'LOAD' && $tokens->isKeyword('INDEX', 1)) {
                    return $this->session->tableMaintenance->parseLoadIndex();
                }

                $hasArguments = !$tokens->isType(TokenType::End, 1) && !$tokens->isSymbol(';', 1);
                if (!$hasArguments && $keyword !== 'SHUTDOWN' && $keyword !== 'RESTART') {
                    $tokens->next();

                    throw $tokens->error('unexpected end of the statement');
                }

                $returnsRowset = match ($keyword) {
                    'HANDLER' => $tokens->isKeyword('READ', 2),
                    'HELP' => true,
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
        StatementKind $kind,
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
    private function parseSet(): Statement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('SET');

        $isSetPassword = $tokens->isKeyword('PASSWORD') && !$tokens->isSymbol('.', 1);
        $isSetRole = $tokens->isKeyword('ROLE') && !$this->isFollowedByAssignmentOrDot();
        if ($isSetPassword || $isSetRole || $tokens->isKeywords('DEFAULT', 'ROLE')) {
            return $this->session->accounts->parseSet($start);
        }
        if ($tokens->isKeywords('RESOURCE', 'GROUP')) {
            $this->skipToStatementEnd();

            return $tokens->locate(new GenericStatement(StatementKind::SetResourceGroup, isChecked: false, parts: [], returnsRowset: false), $start);
        }

        $transactionAhead = $tokens->isAnyKeyword(...self::VARIABLE_SCOPES) ? 1 : 0;
        if ($tokens->isKeyword('TRANSACTION', $transactionAhead) && !$this->isFollowedByAssignmentOrDot($transactionAhead)) {
            $tokens->skip($transactionAhead + 1);
            $this->parseTransactionCharacteristics();

            return $tokens->locate(new GenericStatement(StatementKind::SetTransaction, isChecked: true, parts: [], returnsRowset: false), $start);
        }

        // a scope keyword stays in effect for the names without a scope that follow it
        $scope = null;
        $parts = [];
        $startsWithNames = $tokens->isKeyword('NAMES');
        do {
            $assignment = $this->parseSetItem($scope);
            if ($assignment !== null) {
                $parts[] = $assignment;
            }
        } while ($tokens->trySymbol(','));

        $kind = match (true) {
            $parts !== [] => StatementKind::SetVariable,
            $startsWithNames => StatementKind::SetNames,
            default => StatementKind::SetCharacterSet,
        };

        return $tokens->locate(new GenericStatement($kind, isChecked: true, parts: $parts, returnsRowset: false), $start);
    }

    /**
     * ROLE, TRANSACTION, NAMES and CHARSET start a form of SET, but they are not reserved, and a variable can have such a name.
     * Then `=`, `:=` or `.` follows the word.
     */
    private function isFollowedByAssignmentOrDot(int $ahead = 0): bool
    {
        $tokens = $this->tokens;

        return $tokens->isSymbol('=', $ahead + 1) || $tokens->isSymbol(':=', $ahead + 1) || $tokens->isSymbol('.', $ahead + 1);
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
     * @param VariableScope|null $scope scope keyword in effect; the method changes it when the assignment has one
     * @return VariableAssignment|null null for SET NAMES and SET CHARACTER SET
     *
     * @throws SqlSyntaxException
     */
    private function parseSetItem(?VariableScope &$scope): ?VariableAssignment
    {
        $tokens = $this->tokens;
        $dataTypes = $this->session->dataTypes;
        $start = $tokens->getPosition();

        if ($tokens->isKeyword('NAMES') && !$this->isFollowedByAssignmentOrDot()) {
            $tokens->next();
            if (!$tokens->tryKeyword('DEFAULT')) {
                $dataTypes->parseCharsetName();
                if ($tokens->tryKeyword('COLLATE')) {
                    $dataTypes->parseCollationName();
                }
            }

            return null;
        }

        if ($dataTypes->isCharacterSetKeyword() && !$this->isFollowedByAssignmentOrDot()) {
            $dataTypes->tryCharacterSetKeyword();
            if (!$tokens->tryKeyword('DEFAULT')) {
                $dataTypes->parseCharsetName();
            }

            return null;
        }

        $target = $this->session->expressions->tryParseVariable(isSetTarget: true);
        if ($target instanceof UserVariable) {
            $this->expectAssignment();

            return $tokens->locate(new VariableAssignment($target, $this->session->expressions->parseExpression()), $start);
        }

        if ($target === null) {
            $targetStart = $tokens->getPosition();
            // the server grammar rejects `SET names = ...`, but not `SET GLOBAL names = ...` and `SET names . name = ...`
            if ($tokens->isKeyword('NAMES') && !$tokens->isSymbol('.', 1)) {
                throw $tokens->error('expected variable name');
            }
            // a scope keyword is not usable as the variable name
            if ($tokens->isAnyKeyword(...self::VARIABLE_SCOPES)) {
                $scope = match ($tokens->next()->upper) {
                    'GLOBAL' => VariableScope::Global,
                    'PERSIST' => VariableScope::Persist,
                    'PERSIST_ONLY' => VariableScope::PersistOnly,
                    default => VariableScope::Session,
                };
            }
            if ($tokens->isAnyKeyword(...self::VARIABLE_SCOPES)) {
                throw $tokens->error('expected variable name');
            }

            // system variable, variable of a stored program, or NEW.column in a trigger
            $parts = [];
            if ($tokens->isKeyword('DEFAULT')) {
                $parts[] = $tokens->next()->text;
                if (!$tokens->isSymbol('.')) {
                    throw $tokens->error("expected '.'");
                }
            } else {
                $name = $tokens->expectIdentifier('variable name');
                $parts[] = $name;
                // the server grammar rejects a scope name as the first part of `name.name`, also a quoted one
                if ($tokens->isSymbol('.') && in_array(strtoupper($name), ['GLOBAL', 'LOCAL', 'SESSION'], true)) {
                    throw $tokens->error('expected variable name');
                }
            }
            if ($tokens->trySymbol('.')) {
                $parts[] = $tokens->expectIdentifierAfterDot();
            }
            $target = $tokens->locate(
                $scope === null ? new Identifier($parts) : new SystemVariable($scope, strtolower(implode('.', $parts))),
                $targetStart,
            );
        }

        $this->expectAssignment();

        // set_expr_or_default: a keyword is the value only at the end of the assignment. BINARY 'a', ROW(1, 2) and DEFAULT(a) are expressions.
        $isKeywordValue = $tokens->isAnyKeyword('DEFAULT', 'ON', 'ALL', 'BINARY', 'ROW', 'SYSTEM')
            && ($tokens->isSymbol(',', 1) || $tokens->isSymbol(';', 1) || $tokens->isType(TokenType::End, 1));
        if ($isKeywordValue) {
            $valueStart = $tokens->getPosition();
            $keyword = $tokens->next()->upper;
            // the server reads the other keywords as a string
            $value = $tokens->locate($keyword === 'DEFAULT' ? new DefaultKeyword() : new Literal(LiteralType::String, $keyword, null), $valueStart);
        } else {
            $value = $this->session->expressions->parseExpression();
        }

        return $tokens->locate(new VariableAssignment($target, $value), $start);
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
            $format = strtoupper($tokens->expectIdentifierOrString('format name'));
        }
        $hasOptions = $analyze || $format !== null;

        if ($tokens->tryKeyword('FOR')) {
            $tokens->expectKeyword('CONNECTION');

            return $tokens->locate(new ExplainForConnectionStatement($analyze, $format, $this->parseConnectionId()), $start);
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

        $parts = [$this->session->queries->parseTableName()];
        // opt_describe_column: a column name, or a string, hexadecimal or bit literal with a pattern
        if ($tokens->isType(TokenType::String) || $tokens->isType(TokenType::HexLiteral) || $tokens->isType(TokenType::BitLiteral)) {
            $parts[] = $this->session->queries->parseTextString();
        } elseif ($tokens->isIdentifier()) {
            $columnStart = $tokens->getPosition();
            $parts[] = $tokens->locate(new Identifier([$tokens->expectIdentifier()]), $columnStart);
        }

        return $tokens->locate(new GenericStatement(StatementKind::Describe, isChecked: true, parts: $parts, returnsRowset: true), $start);
    }

    /**
     * real_ulong_num: an integer up to 2^64 - 1, or a hexadecimal number
     *
     * @throws SqlSyntaxException
     */
    private function parseConnectionId(): Literal
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();

        if ($token->type === TokenType::HexLiteral) {
            $tokens->next();

            return $tokens->locate(new Literal(LiteralType::Hexadecimal, $token->text, null), $start);
        }

        $digits = ltrim($tokens->expectUnsignedInteger('connection id'), '0');
        if (strlen($digits) > 20 || (strlen($digits) === 20 && strcmp($digits, '18446744073709551615') > 0)) {
            $tokens->rewind($start);
            throw $tokens->error('connection id out of range');
        }

        return $tokens->locate(new Literal(LiteralType::Integer, $token->text, null), $start);
    }

}
