<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\CreateIndexStatement;
use ShipMonk\MySqlParser\Ast\Ddl\IndexDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\IndexKind;
use ShipMonk\MySqlParser\Ast\Ddl\IndexType;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

final class IndexOptionsTest extends TestCase
{

    /**
     * @param array<string, mixed> $expectedOptions
     */
    #[DataProvider('provideOptions')]
    public function testCreateIndexAndIndexDefinitionHaveSameOptions(
        string $kind,
        string $options,
        array $expectedOptions,
        string $printedOptions,
    ): void
    {
        $parser = TestParser::create();
        $create = $parser->parseSingleStatement("CREATE {$kind} INDEX i ON t (a) {$options}");
        $alter = $parser->parseSingleStatement("ALTER TABLE t ADD {$kind} INDEX i (a) {$options}");

        self::assertInstanceOf(CreateIndexStatement::class, $create);
        self::assertSame($expectedOptions, self::getOptions($create));
        self::assertSame($expectedOptions, self::getOptions($alter->find(IndexDefinition::class)[0]));

        self::assertSame("CREATE {$kind} INDEX i ON t (a) {$printedOptions}", (new SqlPrinter())->print($create));
        self::assertSame("ALTER TABLE t\n    ADD {$kind} INDEX i (a) {$printedOptions}", (new SqlPrinter())->print($alter));
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>, string}>
     */
    public static function provideOptions(): iterable
    {
        yield 'all options of a unique index' => [
            'UNIQUE',
            'USING BTREE SECONDARY_ENGINE_ATTRIBUTE = \'{"s": 1}\' ENGINE_ATTRIBUTE \'{"e": 1}\' INVISIBLE COMMENT \'c\' KEY_BLOCK_SIZE = 4 USING HASH',
            [
                'type' => IndexType::Hash,
                'keyBlockSize' => '4',
                'comment' => 'c',
                'visible' => false,
                'parser' => null,
                'engineAttribute' => '{"e": 1}',
                'secondaryEngineAttribute' => '{"s": 1}',
            ],
            'USING HASH KEY_BLOCK_SIZE 4 COMMENT \'c\' INVISIBLE ENGINE_ATTRIBUTE \'{"e": 1}\' SECONDARY_ENGINE_ATTRIBUTE \'{"s": 1}\'',
        ];

        yield 'parser of a fulltext index' => [
            'FULLTEXT',
            'VISIBLE WITH PARSER ngram',
            [
                'type' => null,
                'keyBlockSize' => null,
                'comment' => null,
                'visible' => true,
                'parser' => 'ngram',
                'engineAttribute' => null,
                'secondaryEngineAttribute' => null,
            ],
            'WITH PARSER ngram VISIBLE',
        ];
    }

    #[DataProvider('provideKinds')]
    public function testKindOfCreateIndex(
        string $keyword,
        IndexKind $kind,
    ): void
    {
        $create = TestParser::create()->parseSingleStatement("CREATE {$keyword} i ON t (a)");

        self::assertInstanceOf(CreateIndexStatement::class, $create);
        self::assertSame($kind, $create->indexKind);
        self::assertSame("CREATE {$keyword} i ON t (a)", (new SqlPrinter())->print($create));
    }

    /**
     * @return iterable<array{string, IndexKind}>
     */
    public static function provideKinds(): iterable
    {
        yield ['INDEX', IndexKind::Index];
        yield ['UNIQUE INDEX', IndexKind::Unique];
        yield ['FULLTEXT INDEX', IndexKind::Fulltext];
        yield ['SPATIAL INDEX', IndexKind::Spatial];
    }

    public function testLastTypeOfCreateIndexWins(): void
    {
        $parser = TestParser::create();
        $both = $parser->parseSingleStatement('CREATE INDEX i USING BTREE ON t (a) USING HASH');
        $first = $parser->parseSingleStatement('CREATE INDEX i USING BTREE ON t (a)');

        self::assertInstanceOf(CreateIndexStatement::class, $both);
        self::assertInstanceOf(CreateIndexStatement::class, $first);
        self::assertSame([IndexType::Hash, IndexType::Btree], [$both->type, $first->type]);
    }

    public function testRangesOfCreateIndex(): void
    {
        $create = TestParser::create()->parseSingleStatement('CREATE INDEX i ON db.t (a(5) DESC, (lower(b)) ASC)');

        self::assertSame(
            [['db.t', 18, 22], ['a(5) DESC', 24, 33], ['(lower(b)) ASC', 35, 49]],
            array_map(static fn (Node $node): array => [$node->getSql(), $node->getStartOffset(), $node->getEndOffset()], $create->getChildren()),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function getOptions(CreateIndexStatement|IndexDefinition $index): array
    {
        return [
            'type' => $index->type,
            'keyBlockSize' => $index->keyBlockSize,
            'comment' => $index->comment,
            'visible' => $index->visible,
            'parser' => $index->parser,
            'engineAttribute' => $index->engineAttribute,
            'secondaryEngineAttribute' => $index->secondaryEngineAttribute,
        ];
    }

}
