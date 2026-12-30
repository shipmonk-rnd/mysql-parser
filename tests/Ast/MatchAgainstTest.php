<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\FulltextSearchMode;
use ShipMonk\MySqlParser\Ast\Expression\MatchAgainst;
use ShipMonk\MySqlParserTests\TestParser;

final class MatchAgainstTest extends TestCase
{

    #[DataProvider('provideModes')]
    public function testMode(
        string $modifier,
        ?FulltextSearchMode $mode,
    ): void
    {
        $matches = TestParser::create()->parseSingleStatement("SELECT MATCH(a, b) AGAINST('x'{$modifier})")->find(MatchAgainst::class);

        self::assertCount(1, $matches);
        self::assertSame($mode, $matches[0]->mode);
    }

    /**
     * @return iterable<string, array{string, FulltextSearchMode|null}>
     */
    public static function provideModes(): iterable
    {
        yield 'not given' => ['', null];
        yield 'natural language' => [' IN NATURAL LANGUAGE MODE', FulltextSearchMode::NaturalLanguage];
        yield 'query expansion' => [' WITH QUERY EXPANSION', FulltextSearchMode::QueryExpansion];
        yield 'natural language with query expansion' => [' IN NATURAL LANGUAGE MODE WITH QUERY EXPANSION', FulltextSearchMode::QueryExpansion];
        yield 'boolean' => [' in boolean mode', FulltextSearchMode::Boolean];
    }

}
