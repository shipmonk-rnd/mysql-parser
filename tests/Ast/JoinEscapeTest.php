<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Query\JoinedTable;
use ShipMonk\MySqlParser\Ast\Query\JoinType;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

final class JoinEscapeTest extends TestCase
{

    /**
     * The server resolves `a` in the condition of the escape, thus the join with `a` is the inner one.
     */
    public function testJoinWithoutConditionBeforeEscape(): void
    {
        $joins = TestParser::create()->parseSingleStatement('SELECT * FROM a JOIN {OJ b LEFT JOIN c ON a.x = c.x} WHERE 1')->find(JoinedTable::class);

        self::assertCount(2, $joins);
        self::assertSame(JoinType::Left, $joins[0]->type);
        self::assertSame($joins[1], $joins[0]->left);
        self::assertSame('c', $joins[0]->right->getSql());
        self::assertSame('a JOIN {OJ b LEFT JOIN c ON a.x = c.x}', $joins[0]->getSql());
    }

    /**
     * @param list<string> $texts texts of the joins, the outer one first
     */
    #[DataProvider('provideSourceRanges')]
    public function testSourceRange(
        string $from,
        array $texts,
    ): void
    {
        $joins = TestParser::create()->parseSingleStatement("SELECT * FROM {$from} WHERE 1")->find(JoinedTable::class);

        self::assertSame($texts, array_map(static fn (JoinedTable $join): string => $join->getSql(), $joins));
    }

    /**
     * @return iterable<array{string, list<string>}>
     */
    public static function provideSourceRanges(): iterable
    {
        yield ['a JOIN {OJ b}', ['a JOIN {OJ b}']];
        yield ['a JOIN {OJ b} JOIN c ON 1', ['a JOIN {OJ b} JOIN c ON 1', 'a JOIN {OJ b}']];
        yield ['{OJ a JOIN b}', ['a JOIN b']];
        yield ['{OJ a JOIN b JOIN c ON 1}', ['a JOIN b JOIN c ON 1', 'a JOIN b']];
        yield ['z JOIN {OJ a JOIN {OJ b}} JOIN c ON 1', ['z JOIN {OJ a JOIN {OJ b}} JOIN c ON 1', 'z JOIN {OJ a JOIN {OJ b}}', 'z JOIN {OJ a']];
        // the first table of the escape belongs to the join before it, thus no complete text exists
        yield ['a JOIN {OJ b LEFT JOIN c ON 1}', ['a JOIN {OJ b LEFT JOIN c ON 1}', 'a JOIN {OJ b']];
        yield ['a JOIN {OJ b LEFT JOIN c ON 1} JOIN d ON 2', ['a JOIN {OJ b LEFT JOIN c ON 1} JOIN d ON 2', 'a JOIN {OJ b LEFT JOIN c ON 1}', 'a JOIN {OJ b']];
        yield ['((SELECT 1) x, {OJ a JOIN b})', ['a JOIN b']];
    }

    public function testUsingInEscape(): void
    {
        $joins = TestParser::create()->parseSingleStatement('SELECT * FROM a JOIN {OJ b LEFT JOIN c USING (k, l)}')->find(JoinedTable::class);

        self::assertCount(2, $joins);
        self::assertSame(['k', 'l'], $joins[0]->using);
        self::assertNull($joins[0]->on);
        self::assertSame(JoinType::Join, $joins[1]->type);
        self::assertSame([], $joins[1]->using);
    }

    public function testJoinWithConditionAfterEscape(): void
    {
        $joins = TestParser::create()->parseSingleStatement('SELECT * FROM a LEFT JOIN {OJ b JOIN c ON 1} ON 2')->find(JoinedTable::class);

        self::assertCount(2, $joins);
        self::assertSame($joins[1], $joins[0]->right);
        self::assertSame('2', $joins[0]->on?->getSql());
    }

}
