<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function rtrim;
use function strlen;
use function strspn;
use function substr;

/**
 * Splits the token stream to statements and gives each one to its parser.
 *
 * @internal
 */
final class StatementParser
{

    private const WHITESPACE = " \t\n\r\f\v";

    /**
     * The lexer accepts a NUL byte only at the end of the text. It is not a part of a statement.
     */
    private const WHITESPACE_AT_END = self::WHITESPACE . "\0";

    private readonly TokenStream $tokens;

    public function __construct(
        private readonly ParserSession $session,
    )
    {
        $this->tokens = $session->tokens;
    }

    /**
     * @return list<Statement>
     *
     * @throws SqlSyntaxException
     */
    public function parseStatements(): array
    {
        $tokens = $this->tokens;
        $source = $tokens->source;
        $text = $source->text;
        $statements = [];
        $startOffset = 0;

        while (!$tokens->isEnd()) {
            if ($tokens->isSymbol(';')) {
                if ($tokens->isInVersionComment()) {
                    $this->skipSemicolonInVersionComment();
                    continue;
                }
                $startOffset = $tokens->next()->offset + 1;
                continue;
            }

            $statement = $this->parseStatement();

            $terminator = $tokens->peek();
            if ($terminator->type !== TokenType::End && !($terminator->type === TokenType::Symbol && $terminator->text === ';')) {
                throw $tokens->error('unexpected input after the statement');
            }
            if ($tokens->isInVersionComment()) {
                $this->skipSemicolonInVersionComment();
                $terminator = $tokens->peek();
            }

            // The text of a top level statement goes from delimiter to delimiter. Thus it keeps
            // its comments and a version comment at its start or end stays complete.
            // A `;` in a version comment is a part of the text, because the comment ends after it.
            $startOffset += strspn($text, self::WHITESPACE, $startOffset);
            $endOffset = $startOffset + strlen(rtrim(substr($text, $startOffset, $terminator->offset - $startOffset), self::WHITESPACE_AT_END));
            $statement->setSource($source, $startOffset, $endOffset);
            $statements[] = $statement;
        }

        return $statements;
    }

    /**
     * The server accepts `/*!80000 SELECT 1; *\/` as one statement, but no statement after that semicolon.
     * With several statements in one query, it forgets the open comment at the semicolon. It then runs the first statement and rejects the end of
     * the comment. It accepts the text only if a second start of a comment follows, as in `/*!80000 SELECT 1; /*!80000 SELECT 2 *\/`. The parser
     * rejects this text too, as PREPARE does.
     *
     * @throws SqlSyntaxException
     */
    private function skipSemicolonInVersionComment(): void
    {
        $tokens = $this->tokens;
        $tokens->next();
        if (!$tokens->isEnd() && (!$tokens->isSymbol(';') || $tokens->isInVersionComment())) {
            throw $tokens->error('unexpected input after a semicolon in a version comment');
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseStatement(): Statement
    {
        $tokens = $this->tokens;
        $session = $this->session;
        $token = $tokens->peek();

        if ($token->type === TokenType::Symbol && $token->text === '(') {
            return $session->dml->parseSelect();
        }

        if ($token->type !== TokenType::Word) {
            throw $tokens->error('expected statement');
        }

        return match ($token->upper) {
            'SELECT', 'TABLE', 'VALUES' => $session->dml->parseSelect(),
            'WITH' => $session->dml->parseWith(),
            'INSERT', 'REPLACE' => $session->dml->parseInsert(),
            'UPDATE' => $session->dml->parseUpdate(),
            'DELETE' => $session->dml->parseDelete(),
            'CALL' => $session->dml->parseCall(),
            'DO' => $session->dml->parseDo(),
            'CREATE' => $this->parseCreate(),
            'ALTER' => $this->parseAlter(),
            'DROP' => $this->parseDrop(),
            'RENAME' => $tokens->isKeyword('USER', 1) ? $session->accounts->parseRenameUser() : $session->tableDdl->parseRenameTable(),
            'TRUNCATE' => $session->tableDdl->parseTruncateTable(),
            default => $session->utility->parseStatement(),
        };
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseCreate(): Statement
    {
        $tokens = $this->tokens;

        if ($tokens->isKeyword('TABLE', 1) || $tokens->isKeywords('CREATE', 'TEMPORARY', 'TABLE')) {
            return $this->session->tableDdl->parseCreateTable();
        }

        $isIndex = $tokens->isKeyword('INDEX', 1)
            || ($tokens->isKeyword('INDEX', 2) && ($tokens->isKeyword('UNIQUE', 1) || $tokens->isKeyword('FULLTEXT', 1) || $tokens->isKeyword('SPATIAL', 1)));
        if ($isIndex) {
            return $this->session->tableDdl->parseCreateIndex();
        }

        return $this->session->schemaDdl->parseCreate();
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseAlter(): Statement
    {
        if ($this->tokens->isKeyword('TABLE', 1)) {
            return $this->session->tableDdl->parseAlterTable();
        }

        return $this->session->schemaDdl->parseAlter();
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseDrop(): Statement
    {
        $tokens = $this->tokens;

        if ($tokens->isKeyword('TABLE', 1) || $tokens->isKeyword('TABLES', 1) || $tokens->isKeywords('DROP', 'TEMPORARY')) {
            return $this->session->tableDdl->parseDropTable();
        }
        if ($tokens->isKeyword('INDEX', 1)) {
            return $this->session->tableDdl->parseDropIndex();
        }

        return $this->session->schemaDdl->parseDrop();
    }

}
