<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function gc_collect_cycles;
use function gc_disable;
use function gc_enable;
use function gc_enabled;

final class MemoryTest extends TestCase
{

    private const REPETITIONS = 20;

    private bool $isCollectorEnabled;

    protected function setUp(): void
    {
        $this->isCollectorEnabled = gc_enabled();
        gc_disable();
    }

    protected function tearDown(): void
    {
        if ($this->isCollectorEnabled) {
            gc_enable();
        }
    }

    /**
     * A reference cycle keeps the source text and the tokens in memory until the cycle collector of PHP runs.
     */
    #[DataProvider('provideTexts')]
    public function testParserLeavesNoReferenceCycle(
        string $sql,
        bool $isValid,
    ): void
    {
        $parser = TestParser::create();
        gc_collect_cycles();

        $errorCount = 0;
        // Xdebug keeps the last exceptions, and with them the values of their stack frames
        for ($i = 0; $i < self::REPETITIONS; $i++) {
            try {
                $parser->parse($sql);
            } catch (SqlSyntaxException $e) {
                $errorCount++;
                unset($e);
            }
        }

        self::assertSame(0, gc_collect_cycles());
        self::assertSame($isValid ? 0 : self::REPETITIONS, $errorCount);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideTexts(): iterable
    {
        yield 'query' => ['SELECT a, COUNT(*) FROM t WHERE b IN (SELECT 1) GROUP BY a', true];
        yield 'table definition' => ['CREATE TABLE t (id INT PRIMARY KEY, a VARCHAR(5) DEFAULT \'x\', CHECK (a > 1))', true];
        yield 'stored program' => ['CREATE PROCEDURE p(a INT) BEGIN IF a > 1 THEN SELECT 1; END IF; END', true];
        yield 'account and SHOW' => ['GRANT SELECT ON t TO a; SHOW TABLES; SET NAMES utf8mb4', true];
        yield 'error of the lexer' => ['SELECT \'a', false];
        yield 'error of a parser' => ['SELECT a FROM t WHERE (a = ', false];
    }

}
