<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Query\JoinedTable;
use ShipMonk\MySqlParser\Ast\Query\JoinType;
use ShipMonk\MySqlParserTests\TestParser;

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

    public function testJoinWithConditionAfterEscape(): void
    {
        $joins = TestParser::create()->parseSingleStatement('SELECT * FROM a LEFT JOIN {OJ b JOIN c ON 1} ON 2')->find(JoinedTable::class);

        self::assertCount(2, $joins);
        self::assertSame($joins[1], $joins[0]->right);
        self::assertSame('2', $joins[0]->on?->getSql());
    }

}
