<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\AccountName;
use ShipMonk\MySqlParser\Ast\CurrentUserAccount;
use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Ddl\AlterViewStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateViewStatement;
use ShipMonk\MySqlParser\Ast\Ddl\SqlSecurity;
use ShipMonk\MySqlParser\Ast\Ddl\ViewAlgorithm;
use ShipMonk\MySqlParser\Ast\Ddl\ViewCheckOption;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\IntervalUnit;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\StoredProgramName;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function hexdec;
use function intval;
use function preg_match;

/**
 * CREATE, ALTER and DROP of the schema objects other than tables and indexes:
 * databases, views, triggers, stored routines and events.
 * The statements for the other object types (tablespaces, servers, ...) are accepted without a grammar check.
 *
 * @internal
 */
final class SchemaDdlParser
{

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
    public function parseCreate(): Statement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('CREATE');

        $orReplace = $tokens->tryKeywords('OR', 'REPLACE');

        $algorithm = null;
        $definer = null;
        $security = null;
        if ($tokens->tryKeyword('ALGORITHM')) {
            $tokens->expectSymbol('=');
            $algorithm = $tokens->expectKeywordOf(ViewAlgorithm::class);
        }
        if ($tokens->tryKeyword('DEFINER')) {
            $tokens->expectSymbol('=');
            $definer = $this->parseUser();
        }
        if ($tokens->isKeywords('SQL', 'SECURITY')) {
            $tokens->skip(2);
            $security = $tokens->expectKeywordOf(SqlSecurity::class);
        }
        $hasViewPrefix = $algorithm !== null || $security !== null;
        $hasDefiner = $definer !== null;

        if ($tokens->tryKeyword('VIEW')) {
            [$view, $columns, $query, $checkOption] = $this->parseViewTail();

            return $tokens->locate(new CreateViewStatement($orReplace, $algorithm, $definer, $security, $view, $columns, $query, $checkOption), $start);
        }

        if ($orReplace && $tokens->isKeywords('SPATIAL', 'REFERENCE')) {
            return $this->finishUnchecked(StatementKind::CreateSpatialReferenceSystem, $start);
        }

        if ($orReplace || $hasViewPrefix) {
            throw $tokens->error('expected VIEW');
        }

        if ($tokens->tryKeyword('TRIGGER')) {
            $this->session->tableDdl->tryIfNotExists();
            $parts = [...self::collectDefiner($definer), $this->session->queries->parseStoredProgramName('trigger name')];
            $tokens->expectAnyKeyword('BEFORE', 'AFTER');
            $tokens->expectAnyKeyword('INSERT', 'UPDATE', 'DELETE');
            $tokens->expectKeyword('ON');
            $parts[] = $this->session->queries->parseTableName();
            $tokens->expectKeywords('FOR', 'EACH', 'ROW');
            if ($tokens->tryAnyKeyword('FOLLOWS', 'PRECEDES') !== null) {
                $tokens->expectIdentifierOrString('trigger name');
            }
            $parts[] = $this->session->compound->parseBody();

            return $tokens->locate(new GenericStatement(StatementKind::CreateTrigger, isChecked: true, parts: $parts, returnsRowset: false), $start);
        }

        if ($tokens->tryKeyword('PROCEDURE')) {
            $this->session->tableDdl->tryIfNotExists();
            $parts = [...self::collectDefiner($definer), $this->session->queries->parseStoredProgramName('procedure name')];
            $tokens->expectSymbol('(');
            if (!$tokens->isSymbol(')')) {
                do {
                    $tokens->tryAnyKeyword('IN', 'OUT', 'INOUT');
                    $tokens->expectIdentifier('parameter name');
                    $parts[] = $this->parseRoutineType();
                } while ($tokens->trySymbol(','));
            }
            $tokens->expectSymbol(')');
            $this->parseRoutineCharacteristics(create: true);
            $parts[] = $this->session->compound->parseBody();

            return $tokens->locate(new GenericStatement(StatementKind::CreateProcedure, isChecked: true, parts: $parts, returnsRowset: false), $start);
        }

        if ($tokens->isKeyword('FUNCTION') || $tokens->isKeywords('AGGREGATE', 'FUNCTION')) {
            $isAggregate = $tokens->tryKeyword('AGGREGATE');
            $tokens->next();
            $this->session->tableDdl->tryIfNotExists();
            $parts = [...self::collectDefiner($definer), $this->session->queries->parseStoredProgramName('function name')];

            if (!$hasDefiner && $tokens->tryKeyword('RETURNS')) {
                // loadable function
                $tokens->expectAnyKeyword('STRING', 'INT', 'REAL', 'DECIMAL');
                $tokens->expectKeyword('SONAME');
                $tokens->expectString('library name');

                return $tokens->locate(new GenericStatement(StatementKind::CreateFunction, isChecked: true, parts: $parts, returnsRowset: false), $start);
            }
            if ($isAggregate) {
                throw $tokens->error('expected RETURNS');
            }

            $tokens->expectSymbol('(');
            if (!$tokens->isSymbol(')')) {
                do {
                    $tokens->expectIdentifier('parameter name');
                    $parts[] = $this->parseRoutineType();
                } while ($tokens->trySymbol(','));
            }
            $tokens->expectSymbol(')');
            $tokens->expectKeyword('RETURNS');
            $parts[] = $this->parseRoutineType();
            $this->parseRoutineCharacteristics(create: true);
            $parts[] = $this->session->compound->parseBody();

            return $tokens->locate(new GenericStatement(StatementKind::CreateFunction, isChecked: true, parts: $parts, returnsRowset: false), $start);
        }

        if ($tokens->tryKeyword('EVENT')) {
            $this->session->tableDdl->tryIfNotExists();
            $parts = [...self::collectDefiner($definer), $this->session->queries->parseStoredProgramName('event name')];
            $tokens->expectKeywords('ON', 'SCHEDULE');
            $parts = [...$parts, ...$this->parseEventSchedule()];
            $this->parseEventOptions();
            $tokens->expectKeyword('DO');
            $parts[] = $this->session->compound->parseBody();

            return $tokens->locate(new GenericStatement(StatementKind::CreateEvent, isChecked: true, parts: $parts, returnsRowset: false), $start);
        }

        if ($hasDefiner) {
            throw $tokens->error('expected VIEW, TRIGGER, PROCEDURE, FUNCTION or EVENT');
        }

        if ($tokens->tryKeyword('DATABASE')) {
            $this->session->tableDdl->tryIfNotExists();
            $tokens->expectIdentifier('database name');
            $this->parseDatabaseOptions(alter: false);

            return $tokens->locate(new GenericStatement(StatementKind::CreateDatabase, isChecked: true, parts: [], returnsRowset: false), $start);
        }

        if ($tokens->isAnyKeyword('USER', 'ROLE')) {
            return $this->session->accounts->parseCreate($start);
        }

        $kind = $this->getUncheckedObjectKind('CREATE');
        if ($kind === null) {
            throw $tokens->error('expected object type');
        }

        return $this->finishUnchecked($kind, $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseAlter(): Statement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('ALTER');

        $algorithm = null;
        $definer = null;
        $security = null;
        if ($tokens->tryKeyword('ALGORITHM')) {
            $tokens->expectSymbol('=');
            $algorithm = $tokens->expectKeywordOf(ViewAlgorithm::class);
        }
        if ($tokens->tryKeyword('DEFINER')) {
            $tokens->expectSymbol('=');
            $definer = $this->parseUser();
        }
        if ($tokens->isKeywords('SQL', 'SECURITY')) {
            $tokens->skip(2);
            $security = $tokens->expectKeywordOf(SqlSecurity::class);
        }
        $hasViewPrefix = $algorithm !== null || $security !== null;
        $hasDefiner = $definer !== null;

        if ($tokens->tryKeyword('VIEW')) {
            [$view, $columns, $query, $checkOption] = $this->parseViewTail();

            return $tokens->locate(new AlterViewStatement($algorithm, $definer, $security, $view, $columns, $query, $checkOption), $start);
        }

        if ($hasViewPrefix) {
            throw $tokens->error('expected VIEW');
        }

        if ($tokens->tryKeyword('EVENT')) {
            $parts = [...self::collectDefiner($definer), $this->session->queries->parseStoredProgramName('event name')];
            $hasSchedule = $tokens->tryKeywords('ON', 'SCHEDULE');
            if ($hasSchedule) {
                $parts = [...$parts, ...$this->parseEventSchedule()];
            }
            $optionsStart = $tokens->getPosition();
            $newName = $this->parseEventOptions(renameAllowed: true);
            if ($newName !== null) {
                $parts[] = $newName;
            }
            $hasOptions = $tokens->getPosition() !== $optionsStart;
            if ($tokens->tryKeyword('DO')) {
                $parts[] = $this->session->compound->parseBody();
            } elseif (!$hasSchedule && !$hasOptions) {
                throw $tokens->error('expected ON SCHEDULE, RENAME, ENABLE, DISABLE, COMMENT or DO');
            }

            return $tokens->locate(new GenericStatement(StatementKind::AlterEvent, isChecked: true, parts: $parts, returnsRowset: false), $start);
        }

        if ($hasDefiner) {
            throw $tokens->error('expected VIEW or EVENT');
        }

        if ($tokens->isAnyKeyword('FUNCTION', 'PROCEDURE')) {
            $kind = $tokens->next()->upper === 'FUNCTION' ? StatementKind::AlterFunction : StatementKind::AlterProcedure;
            $routine = $this->session->queries->parseStoredProgramName('routine name');
            $this->parseRoutineCharacteristics(create: false);

            return $tokens->locate(new GenericStatement($kind, isChecked: true, parts: [$routine], returnsRowset: false), $start);
        }

        if ($tokens->tryKeyword('DATABASE')) {
            // CHARSET and ENCRYPTION are not reserved, thus the server reads them here as the name and not as an option
            $tokens->tryIdentifier();
            $this->parseDatabaseOptions(alter: true);

            return $tokens->locate(new GenericStatement(StatementKind::AlterDatabase, isChecked: true, parts: [], returnsRowset: false), $start);
        }

        if ($tokens->isKeyword('INSTANCE')) {
            return $this->finishUnchecked(StatementKind::AlterInstance, $start);
        }

        if ($tokens->isKeyword('USER')) {
            return $this->session->accounts->parseAlterUser($start);
        }

        $kind = $this->getUncheckedObjectKind('ALTER');
        if ($kind === null) {
            throw $tokens->error('expected object type');
        }

        return $this->finishUnchecked($kind, $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseDrop(): Statement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('DROP');

        if ($tokens->tryKeyword('DATABASE')) {
            $this->session->tableDdl->tryIfExists();
            $tokens->expectIdentifier('database name');

            return $tokens->locate(new GenericStatement(StatementKind::DropDatabase, isChecked: true, parts: [], returnsRowset: false), $start);
        }

        if ($tokens->tryKeyword('VIEW')) {
            $this->session->tableDdl->tryIfExists();
            $views = [];
            do {
                $views[] = $this->session->queries->parseTableName('view name');
            } while ($tokens->trySymbol(','));
            $tokens->tryAnyKeyword('RESTRICT', 'CASCADE');

            return $tokens->locate(new GenericStatement(StatementKind::DropView, isChecked: true, parts: $views, returnsRowset: false), $start);
        }

        $kind = match ($tokens->tryAnyKeyword('TRIGGER', 'FUNCTION', 'PROCEDURE', 'EVENT')) {
            'TRIGGER' => StatementKind::DropTrigger,
            'FUNCTION' => StatementKind::DropFunction,
            'PROCEDURE' => StatementKind::DropProcedure,
            'EVENT' => StatementKind::DropEvent,
            default => null,
        };
        if ($kind !== null) {
            $this->session->tableDdl->tryIfExists();
            $name = $this->session->queries->parseStoredProgramName('name');

            return $tokens->locate(new GenericStatement($kind, isChecked: true, parts: [$name], returnsRowset: false), $start);
        }

        if ($tokens->tryKeyword('PREPARE')) {
            $tokens->expectIdentifier('statement name');

            return $tokens->locate(new GenericStatement(StatementKind::Deallocate, isChecked: true, parts: [], returnsRowset: false), $start);
        }

        if ($tokens->isAnyKeyword('USER', 'ROLE')) {
            return $this->session->accounts->parseDrop($start);
        }

        $kind = $this->getUncheckedObjectKind('DROP');
        if ($kind === null) {
            throw $tokens->error('expected object type');
        }

        return $this->finishUnchecked($kind, $start);
    }

    /**
     * Kind of the object types whose statements the parser does not check
     *
     * @param 'CREATE'|'ALTER'|'DROP' $verb
     */
    private function getUncheckedObjectKind(string $verb): ?StatementKind
    {
        $tokens = $this->tokens;
        $token = $tokens->peek();
        if ($token->type !== TokenType::Word) {
            return null;
        }

        $isTablespace = $token->upper === 'TABLESPACE' || $tokens->isKeywords('UNDO', 'TABLESPACE');

        return match (true) {
            $isTablespace => match ($verb) {
                'CREATE' => StatementKind::CreateTablespace,
                'ALTER' => StatementKind::AlterTablespace,
                'DROP' => StatementKind::DropTablespace,
            },
            $tokens->isKeywords('LOGFILE', 'GROUP') => match ($verb) {
                'CREATE' => StatementKind::CreateLogfileGroup,
                'ALTER' => StatementKind::AlterLogfileGroup,
                'DROP' => StatementKind::DropLogfileGroup,
            },
            $token->upper === 'SERVER' => match ($verb) {
                'CREATE' => StatementKind::CreateServer,
                'ALTER' => StatementKind::AlterServer,
                'DROP' => StatementKind::DropServer,
            },
            $tokens->isKeywords('SPATIAL', 'REFERENCE') => match ($verb) {
                'CREATE' => StatementKind::CreateSpatialReferenceSystem,
                'ALTER' => null, // the server does not have this statement
                'DROP' => StatementKind::DropSpatialReferenceSystem,
            },
            $tokens->isKeywords('RESOURCE', 'GROUP') => match ($verb) {
                'CREATE' => StatementKind::CreateResourceGroup,
                'ALTER' => StatementKind::AlterResourceGroup,
                'DROP' => StatementKind::DropResourceGroup,
            },
            default => null,
        };
    }

    private function finishUnchecked(
        StatementKind $kind,
        int $start,
    ): GenericStatement
    {
        $this->session->utility->skipToStatementEnd();

        return $this->tokens->locate(new GenericStatement($kind, isChecked: false, parts: [], returnsRowset: false), $start);
    }

    /**
     * user: `name[@host]` or CURRENT_USER[()]
     *
     * @throws SqlSyntaxException
     */
    public function parseUser(): Account
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        if ($tokens->tryKeyword('CURRENT_USER')) {
            if ($tokens->trySymbol('(')) {
                $tokens->expectSymbol(')');
            }

            return $tokens->locate(new CurrentUserAccount(), $start);
        }

        $user = $tokens->expectIdentifierOrString('user name');
        $host = $tokens->isSymbol('@') ? $tokens->expectAtAndName() : null;

        return $tokens->locate(new AccountName($user, $host), $start);
    }

    /**
     * `name [(columns)] AS query [WITH [CASCADED | LOCAL] CHECK OPTION]`
     *
     * @return array{TableName, list<string>, QueryExpression, ViewCheckOption|null}
     *
     * @throws SqlSyntaxException
     */
    private function parseViewTail(): array
    {
        $tokens = $this->tokens;
        $view = $this->session->queries->parseTableName('view name');
        $columns = $tokens->isSymbol('(') ? $this->session->queries->parseIdentifierList() : [];
        $tokens->expectKeyword('AS');
        $query = $this->session->queries->parseQueryExpression();

        $checkOption = null;
        if ($tokens->tryKeyword('WITH')) {
            $checkOption = $tokens->tryKeywordOf(ViewCheckOption::class) ?? ViewCheckOption::Cascaded;
            $tokens->expectKeywords('CHECK', 'OPTION');
        }

        return [$view, $columns, $query, $checkOption];
    }

    /**
     * Type of a routine parameter or of a function result: `type [COLLATE name]`
     *
     * @throws SqlSyntaxException
     */
    private function parseRoutineType(): DataType
    {
        $type = $this->session->dataTypes->parseDataType();
        if ($this->tokens->tryKeyword('COLLATE')) {
            $this->session->dataTypes->parseCollationName();
        }

        return $type;
    }

    /**
     * @param bool $create [NOT] DETERMINISTIC is a characteristic of CREATE only
     *
     * @throws SqlSyntaxException
     */
    private function parseRoutineCharacteristics(bool $create): void
    {
        $tokens = $this->tokens;

        while (true) {
            if ($tokens->tryKeyword('COMMENT')) {
                $tokens->expectString('comment');
            } elseif ($tokens->tryKeyword('LANGUAGE')) {
                $tokens->expectKeyword('SQL');
            } elseif ($tokens->isKeywords('NO', 'SQL') || $tokens->isKeywords('CONTAINS', 'SQL')) {
                $tokens->skip(2);
            } elseif ($tokens->isKeywords('READS', 'SQL') || $tokens->isKeywords('MODIFIES', 'SQL')) {
                $tokens->skip(2);
                $tokens->expectKeyword('DATA');
            } elseif ($tokens->isKeywords('SQL', 'SECURITY')) {
                $tokens->skip(2);
                $tokens->expectAnyKeyword('DEFINER', 'INVOKER');
            } elseif ($create && $tokens->tryKeyword('DETERMINISTIC')) {
                continue;
            } elseif ($create && $tokens->isKeywords('NOT', 'DETERMINISTIC')) {
                $tokens->skip(2);
            } else {
                return;
            }
        }
    }

    /**
     * `AT timestamp` or `EVERY interval [STARTS timestamp] [ENDS timestamp]`
     *
     * @return non-empty-list<Expression>
     *
     * @throws SqlSyntaxException
     */
    private function parseEventSchedule(): array
    {
        $tokens = $this->tokens;
        $expressions = $this->session->expressions;

        if ($tokens->tryKeyword('AT')) {
            return [$expressions->parseExpression()];
        }

        $tokens->expectKeyword('EVERY');
        $schedule = [$expressions->parseExpression()];
        if ($tokens->tryKeywordOf(IntervalUnit::class) === null) {
            throw $tokens->error('expected interval unit');
        }
        if ($tokens->tryKeyword('STARTS')) {
            $schedule[] = $expressions->parseExpression();
        }
        if ($tokens->tryKeyword('ENDS')) {
            $schedule[] = $expressions->parseExpression();
        }

        return $schedule;
    }

    /**
     * @return list<Account>
     */
    private static function collectDefiner(?Account $definer): array
    {
        return $definer === null ? [] : [$definer];
    }

    /**
     * `[ON COMPLETION [NOT] PRESERVE] [RENAME TO name] [ENABLE | DISABLE [ON SLAVE]] [COMMENT string]`
     *
     * @return StoredProgramName|null the new name of RENAME TO
     *
     * @throws SqlSyntaxException
     */
    private function parseEventOptions(bool $renameAllowed = false): ?StoredProgramName
    {
        $tokens = $this->tokens;
        $newName = null;

        if ($tokens->tryKeywords('ON', 'COMPLETION')) {
            if (!$tokens->options->highNotPrecedence) { // the server grammar does not accept its NOT here
                $tokens->tryKeyword('NOT');
            }
            $tokens->expectKeyword('PRESERVE');
        }
        if ($renameAllowed && $tokens->tryKeywords('RENAME', 'TO')) {
            $newName = $this->session->queries->parseStoredProgramName('event name');
        }
        if (!$tokens->tryKeyword('ENABLE') && $tokens->tryKeyword('DISABLE') && $tokens->tryKeyword('ON')) {
            // MySQL 8.0 does not know the newer word REPLICA here
            $tokens->expectKeyword('SLAVE');
        }
        if ($tokens->tryKeyword('COMMENT')) {
            $tokens->expectString('comment');
        }

        return $newName;
    }

    private function isDatabaseOptionStart(): bool
    {
        $tokens = $this->tokens;
        $ahead = $tokens->isKeyword('DEFAULT') ? 1 : 0;

        return $tokens->isKeyword('COLLATE', $ahead)
            || $tokens->isKeyword('CHARSET', $ahead)
            || $tokens->isKeyword('ENCRYPTION', $ahead)
            || ($tokens->isKeyword('CHAR', $ahead) && $tokens->isKeyword('SET', $ahead + 1))
            || ($ahead === 0 && $tokens->isKeywords('READ', 'ONLY'));
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseDatabaseOptions(bool $alter): void
    {
        $tokens = $this->tokens;
        $dataTypes = $this->session->dataTypes;
        $count = 0;

        while ($this->isDatabaseOptionStart()) {
            $count++;
            if ($alter && $tokens->tryKeywords('READ', 'ONLY')) {
                $tokens->trySymbol('=');
                if (!$tokens->tryKeyword('DEFAULT')) {
                    $position = $tokens->getPosition();
                    $number = $this->session->tableDdl->parseNumber();
                    $value = preg_match("~^(?:0x|x')([0-9a-f]+)'?$~Di", $number, $matches) === 1 ? hexdec($matches[1]) : intval($number);
                    if ($value !== 0 && $value !== 1) {
                        $tokens->rewind($position);
                        throw $tokens->error('expected 0, 1 or DEFAULT');
                    }
                }
                continue;
            }

            $tokens->tryKeyword('DEFAULT');
            if ($tokens->tryKeyword('COLLATE')) {
                $tokens->trySymbol('=');
                $dataTypes->parseCollationName();
            } elseif ($tokens->tryKeyword('ENCRYPTION')) {
                $tokens->trySymbol('=');
                $tokens->expectString('encryption');
            } else {
                $dataTypes->tryCharacterSetKeyword();
                $tokens->trySymbol('=');
                $dataTypes->parseCharsetName();
            }
        }

        if ($alter && $count === 0) {
            throw $tokens->error('expected database option');
        }
    }

}
