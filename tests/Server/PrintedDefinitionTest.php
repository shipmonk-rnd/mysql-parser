<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Server;

use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateIndexStatement;
use ShipMonk\MySqlParser\Ast\Ddl\TableCreationStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParserTests\StatementFile;
use function bin2hex;
use function getenv;
use function is_string;
use function random_bytes;

/**
 * Runs the original text and the printed text of each table and index definition on the server.
 * Both must give the same tables, or the same error. A clause that the parser reads and drops gives a difference here.
 */
final class PrintedDefinitionTest extends TestCase
{

    /**
     * Tables that ALTER TABLE and CREATE INDEX change. No single table is good for all statements of accepted.sql.
     */
    private const ALTERED_TABLES = [
        'CREATE TABLE t (id INT NOT NULL)',
        'CREATE TABLE t (id INT, a INT, b INT, c VARCHAR(20), d TEXT, e INT, f INT, g POINT NOT NULL SRID 0, INDEX idx (e), INDEX i (f), INDEX k (e, f), CONSTRAINT chk CHECK (e > 0), CONSTRAINT con CHECK (f > 0))',
        'CREATE TABLE t (id INT NOT NULL, c INT) PARTITION BY RANGE (id) (PARTITION p0 VALUES LESS THAN (1), PARTITION p1 VALUES LESS THAN (5))',
    ];

    private string $schema;

    protected function setUp(): void
    {
        // the server can be shared, thus the test changes only a schema of its own
        $this->schema = 'printed_definition_' . bin2hex(random_bytes(8));
        self::createPdo('')->exec("CREATE DATABASE {$this->schema}");
    }

    protected function tearDown(): void
    {
        self::createPdo('')->exec("DROP DATABASE {$this->schema}");
    }

    public function testPrintedTextGivesSameTables(): void
    {
        $differences = [];
        $executed = 0;

        foreach (StatementFile::provideAccepted() as [$sql, $sqlMode]) {
            $pdo = self::createPdo($sqlMode);
            $statement = (new MySqlParser(ParserOptions::fromSqlMode(self::fetchString($pdo, 'SELECT VERSION()'), $sqlMode)))->parse($sql)[0];
            if (!$statement instanceof TableCreationStatement && !$statement instanceof AlterTableStatement && !$statement instanceof CreateIndexStatement) {
                continue;
            }
            if ($this->usesSchema($statement)) {
                continue;
            }
            $printed = (new SqlPrinter())->print($statement);

            foreach ($statement instanceof TableCreationStatement ? [null] : self::ALTERED_TABLES as $alteredTable) {
                $expected = $this->execute($pdo, $alteredTable, $statement->getSql());
                $actual = $this->execute($pdo, $alteredTable, $printed);

                if ($expected['error'] === null) {
                    $executed++;
                }
                if ($expected !== $actual) {
                    $differences[] = [$sqlMode, $sql, $printed, $expected, $actual];
                }
            }
        }

        self::assertSame([], $differences);
        self::assertGreaterThan(100, $executed, 'Most of the statements must run without an error.');
    }

    /**
     * @return array{error: string|null, tables: list<string>, columns: list<array<mixed>>, indexes: list<array<mixed>>}
     */
    private function execute(
        PDO $pdo,
        ?string $alteredTable,
        string $sql,
    ): array
    {
        $pdo->exec("DROP DATABASE {$this->schema}");
        $pdo->exec("CREATE DATABASE {$this->schema}");
        $pdo->exec("USE {$this->schema}");
        $pdo->exec('CREATE TABLE u (id INT NOT NULL PRIMARY KEY, a INT)');
        if ($alteredTable !== null) {
            $pdo->exec($alteredTable);
        }

        $error = null;
        try {
            self::fetchAll($pdo, $sql);
            $pdo->exec('COMMIT'); // CREATE TABLE ... START TRANSACTION
        } catch (PDOException $e) {
            $error = $e->getMessage();
        }

        $tables = [];
        foreach (self::fetchAll($pdo, 'SHOW TABLES') as [$table]) {
            self::assertIsString($table);
            $tables[] = self::fetchString($pdo, "SHOW CREATE TABLE `{$table}`", 1);
        }

        return [
            'error' => $error,
            'tables' => $tables,
            'columns' => self::fetchAll($pdo, 'SELECT * FROM information_schema.columns WHERE table_schema = DATABASE() ORDER BY table_name, ordinal_position'),
            'indexes' => self::fetchAll($pdo, 'SELECT table_name, index_name, seq_in_index, column_name, non_unique, collation, sub_part, nullable, index_type, index_comment, is_visible, expression FROM information_schema.statistics WHERE table_schema = DATABASE() ORDER BY table_name, index_name, seq_in_index'),
        ];
    }

    /**
     * A table name with a schema can be a table that the test did not create
     */
    private function usesSchema(Statement $statement): bool
    {
        foreach ($statement->find(TableName::class) as $table) {
            if ($table->schema !== null) {
                return true;
            }
        }

        return false;
    }

    private static function createPdo(string $sqlMode): PDO
    {
        $pdo = new PDO(
            self::getEnv('MYSQL_DSN', 'mysql:host=127.0.0.1;port=33080;dbname=test;charset=utf8mb4'),
            self::getEnv('MYSQL_USER', 'root'),
            self::getEnv('MYSQL_PASSWORD', 'root'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $pdo->exec("SET SESSION sql_mode = '{$sqlMode}'");

        return $pdo;
    }

    /**
     * @return list<array<mixed>>
     */
    private static function fetchAll(
        PDO $pdo,
        string $sql,
    ): array
    {
        $statement = $pdo->query($sql);
        self::assertInstanceOf(PDOStatement::class, $statement);

        $rows = [];
        foreach ($statement->columnCount() === 0 ? [] : $statement->fetchAll(PDO::FETCH_NUM) as $row) {
            self::assertIsArray($row);
            $rows[] = $row;
        }

        return $rows;
    }

    private static function fetchString(
        PDO $pdo,
        string $sql,
        int $column = 0,
    ): string
    {
        $value = self::fetchAll($pdo, $sql)[0][$column] ?? null;
        self::assertIsString($value);

        return $value;
    }

    private static function getEnv(
        string $name,
        string $default,
    ): string
    {
        $value = getenv($name);

        return is_string($value) ? $value : $default;
    }

}
