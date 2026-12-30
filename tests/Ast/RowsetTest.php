<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParserTests\TestParser;

final class RowsetTest extends TestCase
{

    #[DataProvider('provideStatements')]
    #[DataProvider('provideStatementsThatServerTestDoesNotRun')]
    public function testReturnsRowset(
        string $sql,
        bool $returnsRowset,
    ): void
    {
        self::assertSame($returnsRowset, TestParser::create()->parseSingleStatement($sql)->returnsRowset());
    }

    /**
     * RowsetAgreementTest runs these statements on the server.
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function provideStatements(): iterable
    {
        yield from self::provide([
            'CREATE USER rowset_b' => false,
            "CREATE USER rowset_b IDENTIFIED BY 'x'" => false,
            'CREATE USER rowset_b IDENTIFIED BY RANDOM PASSWORD' => true,
            "CREATE USER rowset_b IDENTIFIED BY 'x', rowset_c IDENTIFIED BY RANDOM PASSWORD" => true,
            'CREATE USER rowset_b IDENTIFIED WITH caching_sha2_password BY RANDOM PASSWORD' => true,
            'CREATE USER IF NOT EXISTS rowset_b IDENTIFIED BY RANDOM PASSWORD' => true,
            "ALTER USER rowset_a IDENTIFIED BY 'x'" => false,
            'ALTER USER rowset_a ACCOUNT LOCK' => false,
            'ALTER USER rowset_a IDENTIFIED BY RANDOM PASSWORD' => true,
            'ALTER USER rowset_a IDENTIFIED BY RANDOM PASSWORD RETAIN CURRENT PASSWORD' => true,
            'ALTER USER rowset_a IDENTIFIED WITH caching_sha2_password BY RANDOM PASSWORD' => true,
            "ALTER USER rowset_a IDENTIFIED BY 'x', rowset_a2 IDENTIFIED BY RANDOM PASSWORD" => true,
            'ALTER USER IF EXISTS rowset_b IDENTIFIED BY RANDOM PASSWORD' => true,
            "SET PASSWORD FOR rowset_a = 'x'" => false,
            'SET PASSWORD FOR rowset_a TO RANDOM' => true,
            'SET PASSWORD FOR rowset_a TO RANDOM RETAIN CURRENT PASSWORD' => true,
            'ALTER TABLE rowset_t ANALYZE PARTITION p0' => true,
            'ALTER TABLE rowset_t ALGORITHM = DEFAULT, ANALYZE PARTITION LOCAL ALL' => true,
            'ALTER TABLE rowset_t CHECK PARTITION ALL QUICK' => true,
            'ALTER TABLE rowset_t OPTIMIZE PARTITION p0' => true,
            'ALTER TABLE rowset_t REPAIR PARTITION p0, p1' => true,
            'ALTER TABLE rowset_t TRUNCATE PARTITION p0' => false,
            'ALTER TABLE rowset_t REBUILD PARTITION ALL' => false,
            'ALTER TABLE rowset_t DISCARD PARTITION p0 TABLESPACE' => false,
            'ALTER TABLE rowset_t DROP PARTITION p0' => false,
            'ALTER TABLE rowset_t REMOVE PARTITIONING' => false,
            'ALTER TABLE rowset_t FORCE' => false,
            'ALTER TABLE rowset_t' => false,
        ]);
    }

    /**
     * These statements need an authentication plugin or the file of a tablespace.
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function provideStatementsThatServerTestDoesNotRun(): iterable
    {
        yield from self::provide([
            'CREATE USER u IDENTIFIED WITH p AND IDENTIFIED WITH q BY RANDOM PASSWORD' => true,
            "CREATE USER u IDENTIFIED WITH p AND IDENTIFIED WITH q BY 'x'" => false,
            'CREATE USER u IDENTIFIED WITH p INITIAL AUTHENTICATION IDENTIFIED BY RANDOM PASSWORD' => true,
            'ALTER USER u ADD 2 FACTOR IDENTIFIED WITH p BY RANDOM PASSWORD' => true,
            'ALTER USER u MODIFY 2 FACTOR IDENTIFIED WITH p BY RANDOM PASSWORD' => true,
            "ALTER USER u ADD 2 FACTOR IDENTIFIED WITH p BY 'x'" => false,
            'ALTER USER u DROP 2 FACTOR' => false,
            'ALTER TABLE t IMPORT PARTITION ALL TABLESPACE' => false,
            'ALTER USER u 2 FACTOR INITIATE REGISTRATION' => true,
            "ALTER USER u 2 FACTOR FINISH REGISTRATION SET CHALLENGE_RESPONSE AS 'x'" => false,
            'ALTER USER u 2 FACTOR UNREGISTER' => false,
        ]);
    }

    /**
     * @param array<string, bool> $statements
     * @return iterable<string, array{string, bool}>
     */
    private static function provide(array $statements): iterable
    {
        foreach ($statements as $sql => $returnsRowset) {
            yield $sql => [$sql, $returnsRowset];
        }
    }

}
