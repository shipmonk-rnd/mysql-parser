<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Statement\AnalyzeTableStatement;
use ShipMonk\MySqlParser\Ast\Statement\ChecksumMethod;
use ShipMonk\MySqlParser\Ast\Statement\ChecksumTableStatement;
use ShipMonk\MySqlParser\Ast\Statement\CheckTableStatement;
use ShipMonk\MySqlParser\Ast\Statement\DropHistogram;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\OptimizeTableStatement;
use ShipMonk\MySqlParser\Ast\Statement\RepairTableStatement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\Statement\TableMaintenanceOption;
use ShipMonk\MySqlParser\Ast\Statement\TableMaintenanceStatement;
use ShipMonk\MySqlParser\Ast\Statement\UpdateHistogram;
use ShipMonk\MySqlParser\Ast\Statement\UpdateHistogramUsingData;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function array_map;

final class TableMaintenanceTest extends TestCase
{

    public function testAnalyze(): void
    {
        $statement = (new MySqlParser())->parseSingleStatement('ANALYZE LOCAL TABLES t, s.u');

        self::assertInstanceOf(AnalyzeTableStatement::class, $statement);
        self::assertSame(['t', 's.u'], self::tableNames($statement));
        self::assertTrue($statement->noWriteToBinlog);
        self::assertNull($statement->histogram);
        self::assertSame(StatementKind::TableMaintenance, $statement->kind);
        self::assertTrue($statement->returnsRowset());
        self::assertFalse($statement->isDdl());
    }

    public function testHistogram(): void
    {
        $parser = new MySqlParser();

        $update = $parser->parseSingleStatement('ANALYZE TABLE t UPDATE HISTOGRAM ON a, `b c` WITH 010 BUCKETS');
        self::assertInstanceOf(AnalyzeTableStatement::class, $update);
        self::assertFalse($update->noWriteToBinlog);
        self::assertInstanceOf(UpdateHistogram::class, $update->histogram);
        self::assertSame(['a', 'b c'], $update->histogram->columns);
        self::assertSame('010', $update->histogram->buckets);
        self::assertSame('UPDATE HISTOGRAM ON a, `b c` WITH 010 BUCKETS', $update->histogram->getSql());
        self::assertSame([$update->tables[0], $update->histogram], $update->getChildren());

        $withoutBuckets = $parser->parseSingleStatement('ANALYZE TABLE t UPDATE HISTOGRAM ON a');
        self::assertInstanceOf(AnalyzeTableStatement::class, $withoutBuckets);
        self::assertInstanceOf(UpdateHistogram::class, $withoutBuckets->histogram);
        self::assertNull($withoutBuckets->histogram->buckets);

        $usingData = $parser->parseSingleStatement("ANALYZE TABLE t UPDATE HISTOGRAM ON a USING DATA '{\"x\": \\'y\\'}'");
        self::assertInstanceOf(AnalyzeTableStatement::class, $usingData);
        self::assertInstanceOf(UpdateHistogramUsingData::class, $usingData->histogram);
        self::assertSame(['a'], $usingData->histogram->columns);
        self::assertSame('{"x": \'y\'}', $usingData->histogram->data);

        $drop = $parser->parseSingleStatement('ANALYZE TABLE t DROP HISTOGRAM ON a, b');
        self::assertInstanceOf(AnalyzeTableStatement::class, $drop);
        self::assertInstanceOf(DropHistogram::class, $drop->histogram);
        self::assertSame(['a', 'b'], $drop->histogram->columns);
        self::assertSame([], $drop->histogram->getChildren());
    }

    public function testCheckAndRepairKeepTheirOptions(): void
    {
        $parser = new MySqlParser();

        $check = $parser->parseSingleStatement('CHECK TABLE t, u FOR UPGRADE QUICK MEDIUM');
        self::assertInstanceOf(CheckTableStatement::class, $check);
        self::assertSame(['t', 'u'], self::tableNames($check));
        self::assertSame([TableMaintenanceOption::ForUpgrade, TableMaintenanceOption::Quick, TableMaintenanceOption::Medium], $check->options);

        $repair = $parser->parseSingleStatement('REPAIR NO_WRITE_TO_BINLOG TABLE t EXTENDED USE_FRM');
        self::assertInstanceOf(RepairTableStatement::class, $repair);
        self::assertTrue($repair->noWriteToBinlog);
        self::assertSame([TableMaintenanceOption::Extended, TableMaintenanceOption::UseFrm], $repair->options);
    }

    public function testChecksumAndOptimize(): void
    {
        $parser = new MySqlParser();

        $checksum = $parser->parseSingleStatement('CHECKSUM TABLE t EXTENDED');
        self::assertInstanceOf(ChecksumTableStatement::class, $checksum);
        self::assertSame(ChecksumMethod::Extended, $checksum->method);

        $plain = $parser->parseSingleStatement('CHECKSUM TABLE t');
        self::assertInstanceOf(ChecksumTableStatement::class, $plain);
        self::assertNull($plain->method);

        $optimize = $parser->parseSingleStatement('OPTIMIZE TABLE s.t');
        self::assertInstanceOf(OptimizeTableStatement::class, $optimize);
        self::assertFalse($optimize->noWriteToBinlog);
        self::assertSame(['s.t'], self::tableNames($optimize));
    }

    public function testKeyCacheStatementsKeepTheirTables(): void
    {
        $parser = new MySqlParser();

        $cache = $parser->parseSingleStatement('CACHE INDEX t KEY (a, PRIMARY), s.u IN hot');
        self::assertInstanceOf(GenericStatement::class, $cache);
        self::assertTrue($cache->isChecked);
        self::assertSame(StatementKind::TableMaintenance, $cache->kind);
        self::assertTrue($cache->returnsRowset());
        self::assertSame(['t', 's.u'], array_map(static fn (QualifiedName $name): string => $name->getFullName(), $cache->find(QualifiedName::class)));

        $load = $parser->parseSingleStatement('LOAD INDEX INTO CACHE t PARTITION (ALL) IGNORE LEAVES');
        self::assertInstanceOf(GenericStatement::class, $load);
        self::assertTrue($load->isChecked);
        self::assertSame(StatementKind::Load, $load->kind);
        self::assertTrue($load->returnsRowset());
        self::assertCount(1, $load->find(QualifiedName::class));
    }

    public function testTooManyBucketsAreRejected(): void
    {
        $this->expectException(SqlSyntaxException::class);
        $this->expectExceptionMessage("near '2147483648 BUCKETS' at line 1, column 44: expected number of buckets.");

        (new MySqlParser())->parse('ANALYZE TABLE t UPDATE HISTOGRAM ON a WITH 2147483648 BUCKETS');
    }

    /**
     * @return list<string>
     */
    private static function tableNames(TableMaintenanceStatement $statement): array
    {
        return array_map(static fn (QualifiedName $name): string => $name->getFullName(), $statement->tables);
    }

}
