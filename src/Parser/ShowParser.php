<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\VariableScope;
use ShipMonk\MySqlParser\Ast\Query\LimitClause;
use ShipMonk\MySqlParser\Ast\Show\DiagnosticsType;
use ShipMonk\MySqlParser\Ast\Show\EngineInformation;
use ShipMonk\MySqlParser\Ast\Show\ProfileType;
use ShipMonk\MySqlParser\Ast\Show\RoutineType;
use ShipMonk\MySqlParser\Ast\Show\ServerInformation;
use ShipMonk\MySqlParser\Ast\Show\ShowBinlogEventsStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowColumnsStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowCreateDatabaseStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowCreateObject;
use ShipMonk\MySqlParser\Ast\Show\ShowCreateStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowCreateUserStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowDatabaseObjects;
use ShipMonk\MySqlParser\Ast\Show\ShowDatabaseObjectsStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowDiagnosticsCountStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowDiagnosticsStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowEngineStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowFilter;
use ShipMonk\MySqlParser\Ast\Show\ShowGrantsStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowGrantsTarget;
use ShipMonk\MySqlParser\Ast\Show\ShowIndexesStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowLikeFilter;
use ShipMonk\MySqlParser\Ast\Show\ShowProcessListStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowProfileStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowRelaylogEventsStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowReplicaStatusStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowRoutineCodeStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowServerInformationStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowServerObjects;
use ShipMonk\MySqlParser\Ast\Show\ShowServerObjectsStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowStatusStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowTablesStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowVariablesStatement;
use ShipMonk\MySqlParser\Ast\Show\ShowWhereFilter;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function ltrim;
use function strcmp;
use function strlen;

/**
 * SHOW statements
 *
 * @internal
 */
final class ShowParser
{

    /**
     * The largest number that the server reads as the token NUM, e.g. in `FOR QUERY number`
     */
    private const NUM_MAX = '2147483647';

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
    public function parseShow(): ShowStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('SHOW');

        return $tokens->locate($this->parseShowBody(), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseShowBody(): ShowStatement
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('CREATE')) {
            return $this->parseShowCreate();
        }

        $extended = $tokens->tryKeyword('EXTENDED');
        $full = $tokens->tryKeyword('FULL');

        if ($tokens->tryKeyword('TABLES')) {
            return new ShowTablesStatement($extended, $full, $this->tryParseDatabase(), $this->tryParseFilter());
        }
        if ($tokens->tryKeyword('COLUMNS')) {
            $table = $this->parseTableAfterFromOrIn();

            return new ShowColumnsStatement($extended, $full, $table, $this->tryParseDatabase(), $this->tryParseFilter());
        }
        if (!$full && $tokens->tryAnyKeyword('INDEX', 'INDEXES', 'KEYS') !== null) {
            $table = $this->parseTableAfterFromOrIn();
            $database = $this->tryParseDatabase();
            $filter = $tokens->isKeyword('WHERE') ? $this->parseWhereFilter() : null;

            return new ShowIndexesStatement($extended, $table, $database, $filter);
        }
        if ($extended) {
            throw $tokens->error('expected TABLES, COLUMNS or INDEX');
        }
        if ($full) {
            if ($tokens->tryKeyword('TRIGGERS')) {
                return new ShowDatabaseObjectsStatement(ShowDatabaseObjects::Triggers, $this->tryParseDatabase(), $this->tryParseFilter());
            }
            $tokens->expectKeyword('PROCESSLIST');

            return new ShowProcessListStatement(full: true);
        }

        $scope = match ($tokens->tryAnyKeyword('GLOBAL', 'SESSION', 'LOCAL')) {
            'GLOBAL' => VariableScope::Global,
            'SESSION', 'LOCAL' => VariableScope::Session,
            default => null,
        };
        if ($scope !== null || $tokens->isAnyKeyword('VARIABLES', 'STATUS')) {
            $isStatus = $tokens->expectAnyKeyword('VARIABLES', 'STATUS') === 'STATUS';
            $filter = $this->tryParseFilter();

            return $isStatus ? new ShowStatusStatement($scope, $filter) : new ShowVariablesStatement($scope, $filter);
        }

        $keyword = $tokens->peek()->type === TokenType::Word ? $tokens->peek()->upper : '';

        switch ($keyword) {
            case 'EVENTS':
            case 'TRIGGERS':
                $tokens->next();
                $objects = $keyword === 'EVENTS' ? ShowDatabaseObjects::Events : ShowDatabaseObjects::Triggers;

                return new ShowDatabaseObjectsStatement($objects, $this->tryParseDatabase(), $this->tryParseFilter());

            case 'OPEN':
                $tokens->next();
                $tokens->expectKeyword('TABLES');

                return new ShowDatabaseObjectsStatement(ShowDatabaseObjects::OpenTables, $this->tryParseDatabase(), $this->tryParseFilter());

            case 'TABLE':
                $tokens->next();
                $tokens->expectKeyword('STATUS');

                return new ShowDatabaseObjectsStatement(ShowDatabaseObjects::TableStatus, $this->tryParseDatabase(), $this->tryParseFilter());

            case 'DATABASES':
                $tokens->next();

                return new ShowServerObjectsStatement(ShowServerObjects::Databases, $this->tryParseFilter());

            case 'COLLATION':
                $tokens->next();

                return new ShowServerObjectsStatement(ShowServerObjects::Collations, $this->tryParseFilter());

            case 'CHARSET':
            case 'CHAR':
                $tokens->next();
                if ($keyword === 'CHAR') {
                    $tokens->expectKeyword('SET');
                }

                return new ShowServerObjectsStatement(ShowServerObjects::CharacterSets, $this->tryParseFilter());

            case 'PROCEDURE':
            case 'FUNCTION':
                $tokens->next();
                if ($tokens->tryKeyword('CODE')) {
                    $routineType = $keyword === 'PROCEDURE' ? RoutineType::Procedure : RoutineType::Function;

                    return new ShowRoutineCodeStatement($routineType, $this->session->queries->parseStoredProgramName('routine name'));
                }
                $tokens->expectKeyword('STATUS');
                $objects = $keyword === 'PROCEDURE' ? ShowServerObjects::ProcedureStatus : ShowServerObjects::FunctionStatus;

                return new ShowServerObjectsStatement($objects, $this->tryParseFilter());

            case 'GRANTS':
                $tokens->next();

                return new ShowGrantsStatement($tokens->isKeyword('FOR') ? $this->parseGrantsTarget() : null);

            case 'ENGINE':
                $tokens->next();
                $engine = $tokens->tryKeyword('ALL') ? null : $tokens->expectIdentifierOrString('engine name');

                return new ShowEngineStatement($engine, $tokens->expectKeywordOf(EngineInformation::class));

            case 'STORAGE':
                $tokens->next();
                $tokens->expectKeyword('ENGINES');

                return new ShowServerInformationStatement(ServerInformation::Engines);

            case 'ENGINES':
                $tokens->next();

                return new ShowServerInformationStatement(ServerInformation::Engines);

            case 'MASTER':
                $tokens->next();
                if ($tokens->tryKeyword('STATUS')) {
                    return new ShowServerInformationStatement(ServerInformation::MasterStatus);
                }
                $tokens->expectKeyword('LOGS');

                return new ShowServerInformationStatement(ServerInformation::BinaryLogs);

            case 'BINARY':
                $tokens->next();
                $tokens->expectKeyword('LOGS');

                return new ShowServerInformationStatement(ServerInformation::BinaryLogs);

            case 'SLAVE':
                $tokens->next();
                if ($tokens->tryKeyword('HOSTS')) {
                    return new ShowServerInformationStatement(ServerInformation::Replicas);
                }
                $tokens->expectKeyword('STATUS');

                return new ShowReplicaStatusStatement($this->tryParseChannel());

            case 'REPLICA':
                $tokens->next();
                $tokens->expectKeyword('STATUS');

                return new ShowReplicaStatusStatement($this->tryParseChannel());

            case 'REPLICAS':
                $tokens->next();

                return new ShowServerInformationStatement(ServerInformation::Replicas);

            case 'BINLOG':
            case 'RELAYLOG':
                return $this->parseLogEvents($keyword === 'RELAYLOG');

            case 'WARNINGS':
            case 'ERRORS':
                $tokens->next();
                $type = $keyword === 'WARNINGS' ? DiagnosticsType::Warnings : DiagnosticsType::Errors;

                return new ShowDiagnosticsStatement($type, $this->tryParseLimit());

            case 'COUNT':
                $count = $tokens->next();
                // COUNT is a keyword only when `(` follows it directly, or after whitespace with IGNORE_SPACE
                if ($tokens->peek()->offset !== $count->offset + strlen($count->text) && !$tokens->isCallParenthesis(0)) {
                    throw $tokens->error("expected '(' directly after COUNT");
                }
                $tokens->expectSymbol('(');
                $tokens->expectSymbol('*');
                $tokens->expectSymbol(')');

                return new ShowDiagnosticsCountStatement($tokens->expectKeywordOf(DiagnosticsType::class));

            case 'PROCESSLIST':
                $tokens->next();

                return new ShowProcessListStatement(full: false);

            case 'PLUGINS':
                $tokens->next();

                return new ShowServerInformationStatement(ServerInformation::Plugins);

            case 'PRIVILEGES':
                $tokens->next();

                return new ShowServerInformationStatement(ServerInformation::Privileges);

            case 'PROFILES':
                $tokens->next();

                return new ShowServerInformationStatement(ServerInformation::Profiles);

            case 'PROFILE':
                $tokens->next();

                return $this->parseProfile();

            default:
                throw $tokens->error('expected SHOW statement');
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseShowCreate(): ShowStatement
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('DATABASE')) {
            $ifNotExists = $tokens->tryKeywords('IF', 'NOT', 'EXISTS');

            return new ShowCreateDatabaseStatement($ifNotExists, $tokens->expectIdentifier('database name'));
        }
        if ($tokens->tryKeyword('USER')) {
            return new ShowCreateUserStatement($this->session->schemaDdl->parseUser());
        }

        $object = $tokens->expectKeywordOf(ShowCreateObject::class);
        $name = $object === ShowCreateObject::Table || $object === ShowCreateObject::View
            ? $this->session->queries->parseTableName()
            : $this->session->queries->parseStoredProgramName('name');

        return new ShowCreateStatement($object, $name);
    }

    /**
     * `FOR account [USING role, ...]`
     *
     * @throws SqlSyntaxException
     */
    private function parseGrantsTarget(): ShowGrantsTarget
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('FOR');
        $schemaDdl = $this->session->schemaDdl;
        $account = $schemaDdl->parseUser();

        $roles = [];
        if ($tokens->tryKeyword('USING')) {
            do {
                $roles[] = $schemaDdl->parseUser();
            } while ($tokens->trySymbol(','));
        }

        return $tokens->locate(new ShowGrantsTarget($account, $roles), $start);
    }

    /**
     * `{BINLOG | RELAYLOG} EVENTS [IN 'log'] [FROM position] [LIMIT ...]`, and `[FOR CHANNEL 'channel']` for RELAYLOG
     *
     * @throws SqlSyntaxException
     */
    private function parseLogEvents(bool $relay): ShowStatement
    {
        $tokens = $this->tokens;
        $tokens->next();
        $tokens->expectKeyword('EVENTS');

        $logName = $tokens->tryKeyword('IN') ? $tokens->expectString('log name') : null;
        $position = null;
        if ($tokens->tryKeyword('FROM')) {
            $token = $tokens->peek();
            if ($token->type !== TokenType::Integer && $token->type !== TokenType::Decimal && $token->type !== TokenType::Float) {
                throw $tokens->error('expected position');
            }
            /** @var numeric-string $position */
            $position = $tokens->next()->text;
        }
        $limit = $this->tryParseLimit();

        if ($relay) {
            return new ShowRelaylogEventsStatement($logName, $position, $limit, $this->tryParseChannel());
        }

        return new ShowBinlogEventsStatement($logName, $position, $limit);
    }

    /**
     * `PROFILE [type, ...] [FOR QUERY number] [LIMIT ...]`
     *
     * @throws SqlSyntaxException
     */
    private function parseProfile(): ShowProfileStatement
    {
        $tokens = $this->tokens;

        $types = [];
        if ($tokens->isAnyKeyword('ALL', 'BLOCK', 'CONTEXT', 'CPU', 'IPC', 'MEMORY', 'PAGE', 'SOURCE', 'SWAPS')) {
            do {
                $types[] = $this->parseProfileType();
            } while ($tokens->trySymbol(','));
        }

        $query = null;
        if ($tokens->tryKeyword('FOR')) {
            $tokens->expectKeyword('QUERY');
            $position = $tokens->getPosition();
            $query = $tokens->expectUnsignedInteger('query number');
            $digits = ltrim($query, '0');
            if (strlen($digits) > strlen(self::NUM_MAX) || (strlen($digits) === strlen(self::NUM_MAX) && strcmp($digits, self::NUM_MAX) > 0)) {
                $tokens->rewind($position);

                throw $tokens->error('expected a smaller query number');
            }
        }

        return new ShowProfileStatement($types, $query, $this->tryParseLimit());
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseProfileType(): ProfileType
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('BLOCK')) {
            $tokens->expectKeyword('IO');

            return ProfileType::BlockIo;
        }
        if ($tokens->tryKeyword('CONTEXT')) {
            $tokens->expectKeyword('SWITCHES');

            return ProfileType::ContextSwitches;
        }
        if ($tokens->tryKeyword('PAGE')) {
            $tokens->expectKeyword('FAULTS');

            return ProfileType::PageFaults;
        }

        return match ($tokens->expectAnyKeyword('ALL', 'CPU', 'IPC', 'MEMORY', 'SOURCE', 'SWAPS')) {
            'ALL' => ProfileType::All,
            'CPU' => ProfileType::Cpu,
            'IPC' => ProfileType::Ipc,
            'MEMORY' => ProfileType::Memory,
            'SOURCE' => ProfileType::Source,
            default => ProfileType::Swaps,
        };
    }

    /**
     * `{FROM | IN} table`
     *
     * @throws SqlSyntaxException
     */
    private function parseTableAfterFromOrIn(): TableName
    {
        $this->tokens->expectAnyKeyword('FROM', 'IN');

        return $this->session->queries->parseTableName();
    }

    /**
     * opt_db: `{FROM | IN} database`
     *
     * @throws SqlSyntaxException
     */
    private function tryParseDatabase(): ?string
    {
        if ($this->tokens->tryAnyKeyword('FROM', 'IN') === null) {
            return null;
        }

        return $this->tokens->expectIdentifier('database name');
    }

    /**
     * opt_wild_or_where: `LIKE 'pattern'` or `WHERE condition`
     *
     * @throws SqlSyntaxException
     */
    private function tryParseFilter(): ?ShowFilter
    {
        $tokens = $this->tokens;

        if ($tokens->isKeyword('WHERE')) {
            return $this->parseWhereFilter();
        }
        if (!$tokens->isKeyword('LIKE')) {
            return null;
        }

        $start = $tokens->getPosition();
        $tokens->next();
        $patternStart = $tokens->getPosition();
        $pattern = $tokens->locate(new Literal(LiteralType::String, $tokens->expectString('pattern'), null), $patternStart);

        return $tokens->locate(new ShowLikeFilter($pattern), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseWhereFilter(): ShowWhereFilter
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('WHERE');

        return $tokens->locate(new ShowWhereFilter($this->session->expressions->parseExpression()), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function tryParseLimit(): ?LimitClause
    {
        return $this->tokens->isKeyword('LIMIT') ? $this->session->queries->parseLimit() : null;
    }

    /**
     * opt_channel: `FOR CHANNEL 'channel'`
     *
     * @throws SqlSyntaxException
     */
    private function tryParseChannel(): ?string
    {
        if (!$this->tokens->tryKeywords('FOR', 'CHANNEL')) {
            return null;
        }

        return $this->tokens->expectString('channel name');
    }

}
