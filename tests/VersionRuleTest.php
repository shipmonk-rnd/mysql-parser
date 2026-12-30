<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function preg_quote;

/**
 * Syntax that is not the same in all supported versions. ServerAgreementTest compares the verdicts with the server.
 */
final class VersionRuleTest extends TestCase
{

    #[DataProvider('provideSubqueriesInPartitioning')]
    public function testSubqueryInPartitioningIsAcceptedBeforeVersion8037(string $sql): void
    {
        self::assertCount(1, (new MySqlParser(new ParserOptions('8.0.36')))->parse($sql));
    }

    #[DataProvider('provideSubqueriesInPartitioning')]
    public function testSubqueryInPartitioningIsRejectedFromVersion8037(
        string $sql,
        string $nearText,
    ): void
    {
        $this->expectException(SqlSyntaxException::class);
        $this->expectExceptionMessageMatches('~^Syntax error near \'' . preg_quote($nearText, '~') . '.*: a partitioning expression has no subquery\\.$~');

        (new MySqlParser(new ParserOptions('8.0.37')))->parse($sql);
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideSubqueriesInPartitioning(): iterable
    {
        yield ['CREATE TABLE t (a INT) PARTITION BY HASH ((SELECT 1))', '(SELECT 1)'];
        yield ['CREATE TABLE t (a INT) PARTITION BY LINEAR HASH (a + (SELECT 2))', '(SELECT 2)'];
        yield ['CREATE TABLE t (a INT) PARTITION BY HASH (EXISTS (SELECT 3))', '(SELECT 3)'];
        yield ['CREATE TABLE t (a INT) PARTITION BY RANGE (ABS((SELECT 4))) (PARTITION p VALUES LESS THAN (1))', '(SELECT 4)'];
        yield ['CREATE TABLE t (a INT) PARTITION BY LIST ((a IN (SELECT 5))) (PARTITION p VALUES IN (1))', '(SELECT 5)'];
        yield ['ALTER TABLE t PARTITION BY HASH ((SELECT 6))', '(SELECT 6)'];
        yield ['CREATE PROCEDURE p() CREATE TABLE t (a INT) PARTITION BY HASH ((SELECT 7))', '(SELECT 7)'];
    }

}
