<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;

/**
 * Parser for the server version that ServerAgreementTest uses
 */
final class TestParser
{

    public const SERVER_VERSION = '8.0.40';

    public static function create(string $sqlMode = ''): MySqlParser
    {
        return new MySqlParser(self::createOptions($sqlMode));
    }

    public static function createOptions(string $sqlMode = ''): ParserOptions
    {
        return ParserOptions::fromSqlMode(self::SERVER_VERSION, $sqlMode);
    }

}
