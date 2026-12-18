<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\Expression\IntervalUnit;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function hexdec;
use function intval;
use function preg_match;

/**
 * CREATE, ALTER and DROP of the schema objects other than tables and indexes:
 * databases, views, triggers, stored routines and events.
 * The statements for the other object types (users, tablespaces, servers, ...) are accepted without a grammar check.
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
        $hasViewPrefix = false;
        $hasDefiner = false;

        if ($tokens->tryKeyword('ALGORITHM')) {
            $tokens->expectSymbol('=');
            $tokens->expectAnyKeyword('UNDEFINED', 'MERGE', 'TEMPTABLE');
            $hasViewPrefix = true;
        }
        if ($tokens->tryKeyword('DEFINER')) {
            $tokens->expectSymbol('=');
            $this->parseUser();
            $hasDefiner = true;
        }
        if ($tokens->isKeywords('SQL', 'SECURITY')) {
            $tokens->skip(2);
            $tokens->expectAnyKeyword('DEFINER', 'INVOKER');
            $hasViewPrefix = true;
        }

        if ($tokens->tryKeyword('VIEW')) {
            $this->parseViewTail();

            return $tokens->locate(new GenericStatement(StatementKind::CreateView, isChecked: true), $start);
        }

        if ($orReplace && $tokens->isKeywords('SPATIAL', 'REFERENCE')) {
            return $this->finishUnchecked(StatementKind::SpatialReferenceSystem, $start);
        }

        if ($orReplace || $hasViewPrefix) {
            throw $tokens->error('expected VIEW');
        }

        if ($tokens->tryKeyword('TRIGGER')) {
            $this->session->tableDdl->tryIfNotExists();
            $this->session->queries->parseQualifiedName('trigger name');
            $tokens->expectAnyKeyword('BEFORE', 'AFTER');
            $tokens->expectAnyKeyword('INSERT', 'UPDATE', 'DELETE');
            $tokens->expectKeyword('ON');
            $this->session->queries->parseQualifiedName();
            $tokens->expectKeywords('FOR', 'EACH', 'ROW');
            if ($tokens->tryAnyKeyword('FOLLOWS', 'PRECEDES') !== null) {
                $tokens->expectIdentifierOrString('trigger name');
            }
            $this->session->compound->parseBody();

            return $tokens->locate(new GenericStatement(StatementKind::CreateTrigger, isChecked: true), $start);
        }

        if ($tokens->tryKeyword('PROCEDURE')) {
            $this->session->tableDdl->tryIfNotExists();
            $this->session->queries->parseQualifiedName('procedure name');
            $tokens->expectSymbol('(');
            if (!$tokens->isSymbol(')')) {
                do {
                    $tokens->tryAnyKeyword('IN', 'OUT', 'INOUT');
                    $tokens->expectIdentifier('parameter name');
                    $this->parseRoutineType();
                } while ($tokens->trySymbol(','));
            }
            $tokens->expectSymbol(')');
            $this->parseRoutineCharacteristics(create: true);
            $this->session->compound->parseBody();

            return $tokens->locate(new GenericStatement(StatementKind::CreateProcedure, isChecked: true), $start);
        }

        if ($tokens->isKeyword('FUNCTION') || $tokens->isKeywords('AGGREGATE', 'FUNCTION')) {
            $isAggregate = $tokens->tryKeyword('AGGREGATE');
            $tokens->next();
            $this->session->tableDdl->tryIfNotExists();
            $this->session->queries->parseQualifiedName('function name');

            if (!$hasDefiner && $tokens->tryKeyword('RETURNS')) {
                // loadable function
                $tokens->expectAnyKeyword('STRING', 'INT', 'REAL', 'DECIMAL');
                $tokens->expectKeyword('SONAME');
                $tokens->expectString('library name');

                return $tokens->locate(new GenericStatement(StatementKind::CreateFunction, isChecked: true), $start);
            }
            if ($isAggregate) {
                throw $tokens->error('expected RETURNS');
            }

            $tokens->expectSymbol('(');
            if (!$tokens->isSymbol(')')) {
                do {
                    $tokens->expectIdentifier('parameter name');
                    $this->parseRoutineType();
                } while ($tokens->trySymbol(','));
            }
            $tokens->expectSymbol(')');
            $tokens->expectKeyword('RETURNS');
            $this->parseRoutineType();
            $this->parseRoutineCharacteristics(create: true);
            $this->session->compound->parseBody();

            return $tokens->locate(new GenericStatement(StatementKind::CreateFunction, isChecked: true), $start);
        }

        if ($tokens->tryKeyword('EVENT')) {
            $this->session->tableDdl->tryIfNotExists();
            $this->session->queries->parseQualifiedName('event name');
            $tokens->expectKeywords('ON', 'SCHEDULE');
            $this->parseEventSchedule();
            $this->parseEventOptions();
            $tokens->expectKeyword('DO');
            $this->session->compound->parseBody();

            return $tokens->locate(new GenericStatement(StatementKind::CreateEvent, isChecked: true), $start);
        }

        if ($hasDefiner) {
            throw $tokens->error('expected VIEW, TRIGGER, PROCEDURE, FUNCTION or EVENT');
        }

        if ($tokens->tryKeyword('DATABASE')) {
            $this->session->tableDdl->tryIfNotExists();
            $tokens->expectIdentifier('database name');
            $this->parseDatabaseOptions(alter: false);

            return $tokens->locate(new GenericStatement(StatementKind::CreateDatabase, isChecked: true), $start);
        }

        $kind = $this->getUncheckedObjectKind();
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

        $hasViewPrefix = false;
        $hasDefiner = false;
        if ($tokens->tryKeyword('ALGORITHM')) {
            $tokens->expectSymbol('=');
            $tokens->expectAnyKeyword('UNDEFINED', 'MERGE', 'TEMPTABLE');
            $hasViewPrefix = true;
        }
        if ($tokens->tryKeyword('DEFINER')) {
            $tokens->expectSymbol('=');
            $this->parseUser();
            $hasDefiner = true;
        }
        if ($tokens->isKeywords('SQL', 'SECURITY')) {
            $tokens->skip(2);
            $tokens->expectAnyKeyword('DEFINER', 'INVOKER');
            $hasViewPrefix = true;
        }

        if ($tokens->tryKeyword('VIEW')) {
            $this->parseViewTail();

            return $tokens->locate(new GenericStatement(StatementKind::AlterView, isChecked: true), $start);
        }

        if ($hasViewPrefix) {
            throw $tokens->error('expected VIEW');
        }

        if ($tokens->tryKeyword('EVENT')) {
            $this->session->queries->parseQualifiedName('event name');
            if ($tokens->tryKeywords('ON', 'SCHEDULE')) {
                $this->parseEventSchedule();
            }
            $this->parseEventOptions(renameAllowed: true);
            if ($tokens->tryKeyword('DO')) {
                $this->session->compound->parseBody();
            }

            return $tokens->locate(new GenericStatement(StatementKind::AlterEvent, isChecked: true), $start);
        }

        if ($hasDefiner) {
            throw $tokens->error('expected VIEW or EVENT');
        }

        if ($tokens->isAnyKeyword('FUNCTION', 'PROCEDURE')) {
            $kind = $tokens->next()->upper === 'FUNCTION' ? StatementKind::AlterFunction : StatementKind::AlterProcedure;
            $this->session->queries->parseQualifiedName('routine name');
            $this->parseRoutineCharacteristics(create: false);

            return $tokens->locate(new GenericStatement($kind, isChecked: true), $start);
        }

        if ($tokens->tryKeyword('DATABASE')) {
            if ($tokens->isIdentifier() && !$this->isDatabaseOptionStart()) {
                $tokens->next();
            }
            $this->parseDatabaseOptions(alter: true);

            return $tokens->locate(new GenericStatement(StatementKind::AlterDatabase, isChecked: true), $start);
        }

        if ($tokens->isKeyword('INSTANCE')) {
            return $this->finishUnchecked(StatementKind::AlterInstance, $start);
        }

        $kind = $this->getUncheckedObjectKind();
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

            return $tokens->locate(new GenericStatement(StatementKind::DropDatabase, isChecked: true), $start);
        }

        if ($tokens->tryKeyword('VIEW')) {
            $this->session->tableDdl->tryIfExists();
            do {
                $this->session->queries->parseQualifiedName('view name');
            } while ($tokens->trySymbol(','));
            $tokens->tryAnyKeyword('RESTRICT', 'CASCADE');

            return $tokens->locate(new GenericStatement(StatementKind::DropView, isChecked: true), $start);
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
            $this->session->queries->parseQualifiedName('name');

            return $tokens->locate(new GenericStatement($kind, isChecked: true), $start);
        }

        if ($tokens->tryKeyword('PREPARE')) {
            $tokens->expectIdentifier('statement name');

            return $tokens->locate(new GenericStatement(StatementKind::Prepared, isChecked: true), $start);
        }

        $kind = $this->getUncheckedObjectKind();
        if ($kind === null) {
            throw $tokens->error('expected object type');
        }

        return $this->finishUnchecked($kind, $start);
    }

    /**
     * Kind of the object types whose statements the parser does not check
     */
    private function getUncheckedObjectKind(): ?StatementKind
    {
        $tokens = $this->tokens;
        $token = $tokens->peek();
        if ($token->type !== TokenType::Word) {
            return null;
        }

        return match ($token->upper) {
            'USER', 'ROLE' => StatementKind::UserManagement,
            'TABLESPACE' => StatementKind::Tablespace,
            'UNDO' => $tokens->isKeyword('TABLESPACE', 1) ? StatementKind::Tablespace : null,
            'LOGFILE' => $tokens->isKeyword('GROUP', 1) ? StatementKind::LogfileGroup : null,
            'SERVER' => StatementKind::Server,
            'SPATIAL' => $tokens->isKeyword('REFERENCE', 1) ? StatementKind::SpatialReferenceSystem : null,
            'RESOURCE' => $tokens->isKeyword('GROUP', 1) ? StatementKind::ServerAdministration : null,
            default => null,
        };
    }

    private function finishUnchecked(
        StatementKind $kind,
        int $start,
    ): GenericStatement
    {
        $this->session->utility->skipToStatementEnd();

        return $this->tokens->locate(new GenericStatement($kind, isChecked: false), $start);
    }

    /**
     * user: `name[@host]` or CURRENT_USER[()]
     *
     * @throws SqlSyntaxException
     */
    public function parseUser(): void
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('CURRENT_USER')) {
            if ($tokens->trySymbol('(')) {
                $tokens->expectSymbol(')');
            }

            return;
        }

        $tokens->expectIdentifierOrString('user name');
        // the lexer reads @host as a user variable token
        $tokens->tryType(TokenType::UserVariable);
    }

    /**
     * `name [(columns)] AS query [WITH [CASCADED | LOCAL] CHECK OPTION]`
     *
     * @throws SqlSyntaxException
     */
    private function parseViewTail(): void
    {
        $tokens = $this->tokens;
        $this->session->queries->parseQualifiedName('view name');
        if ($tokens->isSymbol('(')) {
            $this->session->queries->parseIdentifierList();
        }
        $tokens->expectKeyword('AS');
        $this->session->queries->parseQueryExpression();

        if ($tokens->tryKeyword('WITH')) {
            $tokens->tryAnyKeyword('CASCADED', 'LOCAL');
            $tokens->expectKeywords('CHECK', 'OPTION');
        }
    }

    /**
     * Type of a routine parameter or of a function result: `type [COLLATE name]`
     *
     * @throws SqlSyntaxException
     */
    private function parseRoutineType(): void
    {
        $this->session->dataTypes->parseDataType();
        if ($this->tokens->tryKeyword('COLLATE')) {
            $this->session->dataTypes->parseCollationName();
        }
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
     * @throws SqlSyntaxException
     */
    private function parseEventSchedule(): void
    {
        $tokens = $this->tokens;
        $expressions = $this->session->expressions;

        if ($tokens->tryKeyword('AT')) {
            $expressions->parseExpression();

            return;
        }

        $tokens->expectKeyword('EVERY');
        $expressions->parseExpression();
        if ($tokens->tryKeywordOf(IntervalUnit::class) === null) {
            throw $tokens->error('expected interval unit');
        }
        if ($tokens->tryKeyword('STARTS')) {
            $expressions->parseExpression();
        }
        if ($tokens->tryKeyword('ENDS')) {
            $expressions->parseExpression();
        }
    }

    /**
     * `[ON COMPLETION [NOT] PRESERVE] [RENAME TO name] [ENABLE | DISABLE [ON {SLAVE | REPLICA}]] [COMMENT string]`
     *
     * @throws SqlSyntaxException
     */
    private function parseEventOptions(bool $renameAllowed = false): void
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeywords('ON', 'COMPLETION')) {
            $tokens->tryKeyword('NOT');
            $tokens->expectKeyword('PRESERVE');
        }
        if ($renameAllowed && $tokens->tryKeywords('RENAME', 'TO')) {
            $this->session->queries->parseQualifiedName('event name');
        }
        if (!$tokens->tryKeyword('ENABLE') && $tokens->tryKeyword('DISABLE') && $tokens->tryKeyword('ON')) {
            $tokens->expectAnyKeyword('SLAVE', 'REPLICA');
        }
        if ($tokens->tryKeyword('COMMENT')) {
            $tokens->expectString('comment');
        }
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
