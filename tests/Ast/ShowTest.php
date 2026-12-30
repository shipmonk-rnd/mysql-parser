<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Show\ShowStatement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParserTests\TestParser;
use UnitEnum;
use function array_filter;
use function array_map;
use function array_values;
use function implode;
use function is_array;
use function var_export;

final class ShowTest extends TestCase
{

    #[DataProvider('provideStructures')]
    public function testStructure(
        string $sql,
        string $expected,
    ): void
    {
        $statement = TestParser::create()->parseSingleStatement($sql);

        self::assertInstanceOf(ShowStatement::class, $statement);
        self::assertSame(StatementKind::Show, $statement->kind);
        self::assertTrue($statement->returnsRowset());
        self::assertFalse($statement->isDdl());
        self::assertSame($sql, $statement->getSql());
        self::assertSame($expected, self::describe($statement, top: true));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideStructures(): iterable
    {
        yield ['SHOW CREATE TABLE db.t', 'ShowCreateStatement(ShowCreateObject::Table, db.t)'];
        yield ['SHOW CREATE PROCEDURE p', 'ShowCreateStatement(ShowCreateObject::Procedure, p)'];
        yield ['SHOW CREATE SCHEMA IF NOT EXISTS d', "ShowCreateDatabaseStatement(true, 'd')"];
        yield ['SHOW CREATE USER u@localhost', 'ShowCreateUserStatement(u@localhost)'];

        yield ["SHOW VARIABLES LIKE 'a%'", "ShowVariablesStatement(NULL, LIKE 'a%')"];
        yield ["SHOW LOCAL VARIABLES WHERE Value = 'ON'", "ShowVariablesStatement(VariableScope::Session, WHERE Value = 'ON')"];
        yield ['SHOW GLOBAL STATUS', 'ShowStatusStatement(VariableScope::Global, NULL)'];

        yield ['SHOW TABLES', 'ShowTablesStatement(false, false, NULL, NULL)'];
        yield ["SHOW EXTENDED FULL TABLES IN d LIKE 'a'", "ShowTablesStatement(true, true, 'd', LIKE 'a')"];
        yield ['SHOW FULL FIELDS FROM t IN d', "ShowColumnsStatement(false, true, t, 'd', NULL)"];
        yield ['SHOW EXTENDED KEYS IN db.t WHERE Non_unique = 0', 'ShowIndexesStatement(true, db.t, NULL, WHERE Non_unique = 0)'];
        yield ['SHOW INDEX FROM t', 'ShowIndexesStatement(false, t, NULL, NULL)'];

        yield ['SHOW FULL TRIGGERS FROM d', "ShowDatabaseObjectsStatement(ShowDatabaseObjects::Triggers, 'd', NULL)"];
        yield ['SHOW TRIGGERS', 'ShowDatabaseObjectsStatement(ShowDatabaseObjects::Triggers, NULL, NULL)'];
        yield ["SHOW OPEN TABLES LIKE 'a'", "ShowDatabaseObjectsStatement(ShowDatabaseObjects::OpenTables, NULL, LIKE 'a')"];
        yield ['SHOW TABLE STATUS IN d', "ShowDatabaseObjectsStatement(ShowDatabaseObjects::TableStatus, 'd', NULL)"];
        yield ['SHOW EVENTS', 'ShowDatabaseObjectsStatement(ShowDatabaseObjects::Events, NULL, NULL)'];

        yield ['SHOW SCHEMAS', 'ShowServerObjectsStatement(ShowServerObjects::Databases, NULL)'];
        yield ['SHOW CHAR SET', 'ShowServerObjectsStatement(ShowServerObjects::CharacterSets, NULL)'];
        yield ['SHOW CHARACTER SET', 'ShowServerObjectsStatement(ShowServerObjects::CharacterSets, NULL)'];
        yield ['SHOW COLLATION', 'ShowServerObjectsStatement(ShowServerObjects::Collations, NULL)'];
        yield ["SHOW FUNCTION STATUS LIKE 'f'", "ShowServerObjectsStatement(ShowServerObjects::FunctionStatus, LIKE 'f')"];
        yield ['SHOW PROCEDURE STATUS', 'ShowServerObjectsStatement(ShowServerObjects::ProcedureStatus, NULL)'];

        yield ['SHOW GRANTS', 'ShowGrantsStatement(NULL)'];
        yield ["SHOW GRANTS FOR u@h USING r1, 'r2'@'%'", "ShowGrantsStatement(ShowGrantsTarget(u@h, [r1, 'r2'@'%']))"];

        yield ['SHOW ENGINE InnoDB STATUS', "ShowEngineStatement('InnoDB', EngineInformation::Status)"];
        yield ["SHOW ENGINE 'innodb' MUTEX", "ShowEngineStatement('innodb', EngineInformation::Mutex)"];
        yield ['SHOW ENGINE ALL LOGS', 'ShowEngineStatement(NULL, EngineInformation::Logs)'];

        yield ["SHOW BINLOG EVENTS IN 'b.1' FROM 4 LIMIT 1, 2", "ShowBinlogEventsStatement('b.1', '4', LIMIT 1, 2)"];
        yield ['SHOW BINLOG EVENTS', 'ShowBinlogEventsStatement(NULL, NULL, NULL)'];
        yield ["SHOW RELAYLOG EVENTS FROM 4.5 FOR CHANNEL 'c'", "ShowRelaylogEventsStatement(NULL, '4.5', NULL, 'c')"];
        yield ["SHOW SLAVE STATUS FOR CHANNEL 'c'", "ShowReplicaStatusStatement('c')"];
        yield ['SHOW REPLICA STATUS', 'ShowReplicaStatusStatement(NULL)'];

        yield ['SHOW PROFILE', 'ShowProfileStatement([], NULL, NULL)'];
        yield ['SHOW PROFILE CPU, BLOCK IO, CONTEXT SWITCHES, PAGE FAULTS FOR QUERY 7 LIMIT 2', "ShowProfileStatement([ProfileType::Cpu, ProfileType::BlockIo, ProfileType::ContextSwitches, ProfileType::PageFaults], '7', LIMIT 2)"];
        yield ['SHOW PROFILE ALL, IPC, MEMORY, SOURCE, SWAPS', 'ShowProfileStatement([ProfileType::All, ProfileType::Ipc, ProfileType::Memory, ProfileType::Source, ProfileType::Swaps], NULL, NULL)'];
        yield ['SHOW FUNCTION CODE db.f', 'ShowRoutineCodeStatement(RoutineType::Function, db.f)'];
        yield ['SHOW PROCEDURE CODE p', 'ShowRoutineCodeStatement(RoutineType::Procedure, p)'];

        yield ['SHOW WARNINGS LIMIT 10 OFFSET 5', 'ShowDiagnosticsStatement(DiagnosticsType::Warnings, LIMIT 10 OFFSET 5)'];
        yield ['SHOW ERRORS', 'ShowDiagnosticsStatement(DiagnosticsType::Errors, NULL)'];
        yield ['SHOW COUNT(*) ERRORS', 'ShowDiagnosticsCountStatement(DiagnosticsType::Errors)'];
        yield ['SHOW FULL PROCESSLIST', 'ShowProcessListStatement(true)'];
        yield ['SHOW PROCESSLIST', 'ShowProcessListStatement(false)'];

        yield ['SHOW MASTER LOGS', 'ShowServerInformationStatement(ServerInformation::BinaryLogs)'];
        yield ['SHOW BINARY LOGS', 'ShowServerInformationStatement(ServerInformation::BinaryLogs)'];
        yield ['SHOW STORAGE ENGINES', 'ShowServerInformationStatement(ServerInformation::Engines)'];
        yield ['SHOW ENGINES', 'ShowServerInformationStatement(ServerInformation::Engines)'];
        yield ['SHOW MASTER STATUS', 'ShowServerInformationStatement(ServerInformation::MasterStatus)'];
        yield ['SHOW PLUGINS', 'ShowServerInformationStatement(ServerInformation::Plugins)'];
        yield ['SHOW PRIVILEGES', 'ShowServerInformationStatement(ServerInformation::Privileges)'];
        yield ['SHOW PROFILES', 'ShowServerInformationStatement(ServerInformation::Profiles)'];
        yield ['SHOW SLAVE HOSTS', 'ShowServerInformationStatement(ServerInformation::Replicas)'];
        yield ['SHOW REPLICAS', 'ShowServerInformationStatement(ServerInformation::Replicas)'];
    }

    #[DataProvider('providePlaceholders')]
    public function testFindsPlaceholders(
        string $sql,
        int $count,
    ): void
    {
        self::assertCount($count, TestParser::create()->parseSingleStatement($sql)->find(Placeholder::class));
    }

    /**
     * @return iterable<array{string, int}>
     */
    public static function providePlaceholders(): iterable
    {
        yield ['SHOW TABLES WHERE Tables_in_test = ?', 1];
        yield ['SHOW COLUMNS FROM t WHERE Field IN (?, ?)', 2];
        yield ['SHOW INDEX FROM t WHERE Key_name = ?', 1];
        yield ['SHOW WARNINGS LIMIT ?, ?', 2];
        yield ['SHOW BINLOG EVENTS LIMIT ?', 1];
    }

    /**
     * Class name and public properties without the statement kind. A node with less than two properties is its source text.
     */
    private static function describe(
        mixed $value,
        bool $top = false,
    ): string
    {
        if (is_array($value)) {
            return '[' . implode(', ', array_map(static fn (mixed $item): string => self::describe($item), $value)) . ']';
        }
        if ($value instanceof UnitEnum) {
            return (new ReflectionClass($value))->getShortName() . "::{$value->name}";
        }
        if (!$value instanceof Node) {
            return var_export($value, true);
        }

        $class = new ReflectionClass($value);
        $properties = array_values(array_filter(
            $class->getProperties(ReflectionProperty::IS_PUBLIC),
            static fn (ReflectionProperty $property): bool => $property->name !== 'kind',
        ));
        if (!$top && $class->getShortName() !== 'ShowGrantsTarget') {
            return $value->getSql();
        }

        return $class->getShortName() . '(' . implode(', ', array_map(static fn (ReflectionProperty $property): string => self::describe($property->getValue($value)), $properties)) . ')';
    }

}
