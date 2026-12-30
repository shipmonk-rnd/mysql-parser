<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\IntervalExpression;
use ShipMonk\MySqlParser\Ast\Expression\JsonFallbackKind;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Expression\UnaryOperation;
use ShipMonk\MySqlParser\Ast\Query\IndexHint;
use ShipMonk\MySqlParser\Ast\Query\IndexHintAction;
use ShipMonk\MySqlParser\Ast\Query\IndexHintScope;
use ShipMonk\MySqlParser\Ast\Query\JsonNestedPath;
use ShipMonk\MySqlParser\Ast\Query\JsonOrdinalityColumn;
use ShipMonk\MySqlParser\Ast\Query\JsonPathColumn;
use ShipMonk\MySqlParser\Ast\Query\JsonTable;
use ShipMonk\MySqlParser\Ast\Query\SelectSpecification;
use ShipMonk\MySqlParser\Ast\Query\WindowFrame;
use ShipMonk\MySqlParser\Ast\Query\WindowFrameBoundType;
use ShipMonk\MySqlParser\Ast\Query\WindowFrameExclusion;
use ShipMonk\MySqlParser\Ast\Query\WindowFrameUnit;
use ShipMonk\MySqlParser\Ast\Query\WindowSpecification;
use ShipMonk\MySqlParser\Ast\Statement\DeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\InsertStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\UpdateStatement;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

final class TableReferenceTest extends TestCase
{

    public function testIndexHints(): void
    {
        $hints = self::parse('SELECT * FROM t AS x USE INDEX () IGNORE KEY FOR JOIN (a, PRIMARY) FORCE INDEX FOR ORDER BY (`b c`) USE INDEX FOR GROUP BY ()')->find(IndexHint::class);

        self::assertSame(
            [
                [IndexHintAction::Use, null, []],
                [IndexHintAction::Ignore, IndexHintScope::Join, ['a', 'PRIMARY']],
                [IndexHintAction::Force, IndexHintScope::OrderBy, ['b c']],
                [IndexHintAction::Use, IndexHintScope::GroupBy, []],
            ],
            array_map(static fn (IndexHint $hint): array => [$hint->action, $hint->scope, $hint->indexes], $hints),
        );
        self::assertSame('IGNORE KEY FOR JOIN (a, PRIMARY)', $hints[1]->getSql());
    }

    /**
     * @param array{WindowFrameBoundType, string|null}      $start
     * @param array{WindowFrameBoundType, string|null}|null $end
     */
    #[DataProvider('provideWindowFrames')]
    public function testWindowFrame(
        string $sql,
        WindowFrameUnit $unit,
        array $start,
        ?array $end,
        ?WindowFrameExclusion $exclusion,
    ): void
    {
        $frames = self::parse("SELECT SUM(a) OVER (ORDER BY b {$sql}) FROM t")->find(WindowFrame::class);

        self::assertCount(1, $frames);
        $frame = $frames[0];
        self::assertSame($sql, $frame->getSql());
        self::assertSame($unit, $frame->unit);
        self::assertSame($start, [$frame->start->type, $frame->start->offset?->getSql()]);
        self::assertSame($end, $frame->end === null ? null : [$frame->end->type, $frame->end->offset?->getSql()]);
        self::assertSame($exclusion, $frame->exclusion);
    }

    /**
     * @return iterable<array{string, WindowFrameUnit, array{WindowFrameBoundType, string|null}, array{WindowFrameBoundType, string|null}|null, WindowFrameExclusion|null}>
     */
    public static function provideWindowFrames(): iterable
    {
        yield ['ROWS UNBOUNDED PRECEDING', WindowFrameUnit::Rows, [WindowFrameBoundType::UnboundedPreceding, null], null, null];
        yield ['RANGE CURRENT ROW EXCLUDE CURRENT ROW', WindowFrameUnit::Range, [WindowFrameBoundType::CurrentRow, null], null, WindowFrameExclusion::CurrentRow];
        yield ['GROUPS 2 PRECEDING EXCLUDE GROUP', WindowFrameUnit::Groups, [WindowFrameBoundType::Preceding, '2'], null, WindowFrameExclusion::Group];
        yield [
            'ROWS BETWEEN 1 FOLLOWING AND UNBOUNDED FOLLOWING EXCLUDE TIES',
            WindowFrameUnit::Rows,
            [WindowFrameBoundType::Following, '1'],
            [WindowFrameBoundType::UnboundedFollowing, null],
            WindowFrameExclusion::Ties,
        ];
        yield [
            'RANGE BETWEEN INTERVAL 1 DAY PRECEDING AND 2.5 FOLLOWING EXCLUDE NO OTHERS',
            WindowFrameUnit::Range,
            [WindowFrameBoundType::Preceding, 'INTERVAL 1 DAY'],
            [WindowFrameBoundType::Following, '2.5'],
            WindowFrameExclusion::NoOthers,
        ];
    }

    public function testWindowWithoutFrame(): void
    {
        self::assertNull(self::parse('SELECT SUM(a) OVER (ORDER BY b) FROM t')->find(WindowSpecification::class)[0]->frame);
    }

    public function testPlaceholdersOfWindowFrameAreFound(): void
    {
        $statement = self::parse('SELECT SUM(a) OVER (ORDER BY b RANGE BETWEEN :from PRECEDING AND INTERVAL :to DAY FOLLOWING) FROM t WHERE c = ?');

        self::assertSame(
            ['from', 'to', null],
            array_map(static fn (Placeholder $placeholder): ?string => $placeholder->name, $statement->find(Placeholder::class)),
        );
        self::assertCount(1, $statement->find(IntervalExpression::class));
    }

    public function testJsonTable(): void
    {
        $jsonTable = self::parse(
            "SELECT * FROM JSON_TABLE(doc, '$[*]' COLUMNS (
                n FOR ORDINALITY,
                a VARCHAR(5) COLLATE utf8mb4_bin PATH '$.a' NULL ON ERROR DEFAULT 'x' ON EMPTY,
                b INT EXISTS PATH '$.b',
                NESTED PATH '$.c' COLUMNS (d INT PATH '$.d' DEFAULT -1 ON EMPTY ERROR ON ERROR)
            )) AS j",
        )->find(JsonTable::class)[0];

        self::assertSame('j', $jsonTable->alias);
        self::assertSame('doc', $jsonTable->expression->getSql());
        self::assertSame('$[*]', $jsonTable->path->value);
        self::assertCount(4, $jsonTable->columns);
        [$ordinality, $path, $exists, $nested] = $jsonTable->columns;

        self::assertInstanceOf(JsonOrdinalityColumn::class, $ordinality);
        self::assertSame('n', $ordinality->name);

        self::assertInstanceOf(JsonPathColumn::class, $path);
        self::assertSame('a', $path->name);
        self::assertSame('VARCHAR', $path->type->name);
        self::assertSame('utf8mb4_bin', $path->collation);
        self::assertFalse($path->exists);
        self::assertSame('$.a', $path->path->value);
        self::assertSame(JsonFallbackKind::Default, $path->onEmpty?->kind);
        self::assertInstanceOf(Literal::class, $path->onEmpty->default);
        self::assertSame('x', $path->onEmpty->default->value);
        self::assertSame("DEFAULT 'x' ON EMPTY", $path->onEmpty->getSql());
        self::assertSame(JsonFallbackKind::Null, $path->onError?->kind);
        self::assertNull($path->onError->default);

        self::assertInstanceOf(JsonPathColumn::class, $exists);
        self::assertTrue($exists->exists);
        self::assertNull($exists->collation);
        self::assertNull($exists->onEmpty);
        self::assertNull($exists->onError);

        self::assertInstanceOf(JsonNestedPath::class, $nested);
        self::assertSame('$.c', $nested->path->value);
        self::assertCount(1, $nested->columns);
        $inner = $nested->columns[0];
        self::assertInstanceOf(JsonPathColumn::class, $inner);
        self::assertInstanceOf(UnaryOperation::class, $inner->onEmpty?->default);
        self::assertSame(JsonFallbackKind::Error, $inner->onError?->kind);
    }

    public function testOptimizerHints(): void
    {
        $blocks = self::parse('SELECT /*+ NO_MERGE(t) BKA(t) */ a FROM t UNION SELECT a FROM u')->find(SelectSpecification::class);
        self::assertSame(['NO_MERGE(t) BKA(t)', null], array_map(static fn (SelectSpecification $block): ?string => $block->optimizerHints, $blocks));

        $insert = self::parse('INSERT /*+ SET_VAR(sort_buffer_size = 16M) */ INTO t (a) VALUES (1)');
        self::assertInstanceOf(InsertStatement::class, $insert);
        self::assertSame('SET_VAR(sort_buffer_size = 16M)', $insert->optimizerHints);

        $update = self::parse('UPDATE /*+ BKA(t) */ t SET a = 1');
        self::assertInstanceOf(UpdateStatement::class, $update);
        self::assertSame('BKA(t)', $update->optimizerHints);

        foreach (['DELETE /*+ BKA(t) */ FROM t', 'DELETE /*+ BKA(t) */ FROM t USING t', 'DELETE /*+ BKA(t) */ t FROM t'] as $sql) {
            $delete = self::parse($sql);
            self::assertInstanceOf(DeleteStatement::class, $delete);
            self::assertSame('BKA(t)', $delete->optimizerHints);
        }
    }

    private static function parse(string $sql): Statement
    {
        return TestParser::create()->parseSingleStatement($sql);
    }

}
