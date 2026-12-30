<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Lexer\Lexer;
use ShipMonk\MySqlParser\Parser\ParserSession;
use ShipMonk\MySqlParser\Parser\SourceText;
use ShipMonk\MySqlParser\Parser\TokenStream;
use function count;

/**
 * Parser of MySQL 8.0 statements. ParserOptions give the server version and the sql_mode.
 *
 * - The parser checks these statements against the server grammar: table and index definition, data manipulation,
 *   stored programs, views, events, databases, SET, EXPLAIN, SHOW, table maintenance, accounts and privileges,
 *   transactions, locks and prepared statements.
 * - The parser accepts the other statements by their leading keywords only, for example replication, server
 *   administration and tablespaces. Their GenericStatement::$isChecked is false, and they have no parts.
 * - A `SET sql_mode = ...` in the text does not change how the parser reads the text after it.
 * - The `?` and `:name` placeholders are accepted where the server accepts a parameter marker.
 * - Client commands (DELIMITER) are not SQL and are not accepted.
 *
 * ServerAgreementTest compares the parser with the real server.
 *
 * @api
 */
final class MySqlParser
{

    private readonly Lexer $lexer;

    public function __construct(
        private readonly ParserOptions $options,
    )
    {
        $this->lexer = new Lexer($options);
    }

    /**
     * @return list<Statement> statements of the text; empty statements are left out
     *
     * @throws SqlSyntaxException
     */
    public function parse(string $sql): array
    {
        $source = new SourceText($sql, $this->options);
        $tokens = $this->lexer->tokenize($sql, semicolonsInVersionComments: $semicolonsInVersionComments);
        $session = new ParserSession(new TokenStream($source, $tokens, $semicolonsInVersionComments));

        try {
            return $session->statements->parseStatements();
        } finally {
            $session->close();
        }
    }

    /**
     * @throws SqlSyntaxException when the text is not exactly one statement
     */
    public function parseSingleStatement(string $sql): Statement
    {
        $statements = $this->parse($sql);
        if (count($statements) !== 1) {
            throw SqlSyntaxException::create('expected one statement, got ' . count($statements), $sql, 0);
        }

        return $statements[0];
    }

}
