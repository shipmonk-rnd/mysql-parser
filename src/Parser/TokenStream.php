<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use BackedEnum;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Lexer\Keywords;
use ShipMonk\MySqlParser\Lexer\Token;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function array_column;
use function count;
use function implode;
use function in_array;
use function str_replace;
use function strcspn;
use function strlen;
use function strspn;
use function substr;
use function trim;

/**
 * Cursor over the tokens of one SQL source text.
 *
 * @internal
 */
final class TokenStream
{

    /**
     * Escape sequences in a string literal: \% and \_ keep the backslash, any other escaped character stands for itself
     */
    private const STRING_ESCAPES = [
        '0' => "\0",
        'b' => "\x08",
        'n' => "\n",
        'r' => "\r",
        't' => "\t",
        'Z' => "\x1A",
        '%' => '\\%',
        '_' => '\\_',
    ];

    private const WHITESPACE = " \t\n\r\f\v";

    private int $position = 0;

    private readonly int $lastIndex;

    public readonly ParserOptions $options;

    /**
     * @param list<Token>      $tokens                      the last token is of type End
     * @param array<int, true> $semicolonsInVersionComments the keys are byte offsets
     */
    public function __construct(
        public readonly SourceText $source,
        private readonly array $tokens,
        private readonly array $semicolonsInVersionComments,
    )
    {
        $this->lastIndex = count($tokens) - 1;
        $this->options = $source->options;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * Moves the cursor back to a position that getPosition() returned.
     *
     * @phpstan-impure
     */
    public function rewind(int $position): void
    {
        $this->position = $position;
    }

    /**
     * Consumes tokens whose content the caller has already checked with a lookahead.
     *
     * @phpstan-impure
     */
    public function skip(int $count): void
    {
        $this->position += $count;
    }

    public function peek(int $ahead = 0): Token
    {
        $index = $this->position + $ahead;

        return $this->tokens[$index > $this->lastIndex ? $this->lastIndex : $index];
    }

    /**
     * @phpstan-impure
     */
    public function next(): Token
    {
        $token = $this->tokens[$this->position];
        if ($this->position < $this->lastIndex) {
            $this->position++;
        }

        return $token;
    }

    /**
     * Is the current token a `;` in a version comment that ends after it
     */
    public function isSemicolonInVersionComment(): bool
    {
        return isset($this->semicolonsInVersionComments[$this->tokens[$this->position]->offset]);
    }

    public function isEnd(): bool
    {
        return $this->position >= $this->lastIndex;
    }

    public function isKeyword(
        string $keyword,
        int $ahead = 0,
    ): bool
    {
        $token = $this->peek($ahead);

        return $token->type === TokenType::Word && $token->upper === $keyword;
    }

    public function isAnyKeyword(string ...$keywords): bool
    {
        $token = $this->tokens[$this->position];

        return $token->type === TokenType::Word && in_array($token->upper, $keywords, true);
    }

    public function isKeywords(string ...$keywords): bool
    {
        $ahead = 0;
        foreach ($keywords as $keyword) {
            if (!$this->isKeyword($keyword, $ahead)) {
                return false;
            }
            $ahead++;
        }

        return true;
    }

    /**
     * @phpstan-impure
     */
    public function tryKeyword(string $keyword): bool
    {
        $token = $this->tokens[$this->position];
        if ($token->type === TokenType::Word && $token->upper === $keyword) {
            $this->position++;

            return true;
        }

        return false;
    }

    /**
     * @phpstan-impure
     */
    public function tryKeywords(string ...$keywords): bool
    {
        if (!$this->isKeywords(...$keywords)) {
            return false;
        }

        $this->position += count($keywords);

        return true;
    }

    /**
     * @phpstan-impure
     */
    public function tryAnyKeyword(string ...$keywords): ?string
    {
        $token = $this->tokens[$this->position];
        if ($token->type === TokenType::Word && in_array($token->upper, $keywords, true)) {
            $this->position++;

            return $token->upper;
        }

        return null;
    }

    /**
     * @throws SqlSyntaxException
     * @phpstan-impure
     */
    public function expectKeyword(string $keyword): void
    {
        if (!$this->tryKeyword($keyword)) {
            throw $this->error("expected {$keyword}");
        }
    }

    /**
     * @throws SqlSyntaxException
     * @phpstan-impure
     */
    public function expectKeywords(string ...$keywords): void
    {
        foreach ($keywords as $keyword) {
            $this->expectKeyword($keyword);
        }
    }

    /**
     * @throws SqlSyntaxException
     * @phpstan-impure
     */
    public function expectAnyKeyword(string ...$keywords): string
    {
        $keyword = $this->tryAnyKeyword(...$keywords);
        if ($keyword === null) {
            throw $this->error('expected ' . implode(' or ', $keywords));
        }

        return $keyword;
    }

    /**
     * Reads a keyword that is a value of the enum.
     *
     * @param class-string<T> $enum
     * @return T|null
     *
     * @template T of BackedEnum
     *
     * @phpstan-impure
     */
    public function tryKeywordOf(string $enum): ?BackedEnum
    {
        $token = $this->tokens[$this->position];
        $case = $token->type === TokenType::Word ? $enum::tryFrom($token->upper) : null;
        if ($case !== null) {
            $this->position++;
        }

        return $case;
    }

    /**
     * Reads a keyword that is a value of the enum.
     *
     * @param class-string<T> $enum
     * @return T
     *
     * @template T of BackedEnum
     *
     * @throws SqlSyntaxException
     * @phpstan-impure
     */
    public function expectKeywordOf(string $enum): BackedEnum
    {
        $case = $this->tryKeywordOf($enum);
        if ($case === null) {
            throw $this->error('expected ' . implode(' or ', array_column($enum::cases(), 'value')));
        }

        return $case;
    }

    /**
     * Content of an optimizer hint comment, without `/*+` and the end of the comment
     *
     * @phpstan-impure
     */
    public function tryOptimizerHints(): ?string
    {
        $token = $this->tryType(TokenType::OptimizerHint);

        return $token === null ? null : trim(substr($token->text, strlen('/*+'), -strlen('*/')));
    }

    public function isSymbol(
        string $symbol,
        int $ahead = 0,
    ): bool
    {
        $token = $this->peek($ahead);

        return $token->type === TokenType::Symbol && $token->text === $symbol;
    }

    /**
     * @phpstan-impure
     */
    public function trySymbol(string $symbol): bool
    {
        $token = $this->tokens[$this->position];
        if ($token->type === TokenType::Symbol && $token->text === $symbol) {
            $this->position++;

            return true;
        }

        return false;
    }

    /**
     * @throws SqlSyntaxException
     * @phpstan-impure
     */
    public function expectSymbol(string $symbol): void
    {
        if (!$this->trySymbol($symbol)) {
            throw $this->error("expected '{$symbol}'");
        }
    }

    /**
     * Is the token usable as an identifier: a quoted identifier or a word that is not reserved.
     */
    public function isIdentifier(int $ahead = 0): bool
    {
        $token = $this->peek($ahead);

        if ($token->type === TokenType::QuotedIdentifier) {
            return true;
        }
        if ($token->type !== TokenType::Word || Keywords::isReserved($token->upper)) {
            return false;
        }
        if (Keywords::isCharsetIntroducer($token->text) && !$this->isDirectlyAfterDot($ahead)) {
            return false;
        }
        if (!Keywords::isFunctionOnlyBeforeParenthesis($token->upper)) {
            return true;
        }

        return !$this->isCallParenthesis($ahead + 1);
    }

    /**
     * Is the token a `(` that makes a function call of the built-in function name before it, see Keywords::isFunctionName().
     * It follows the name directly. With IGNORE_SPACE, whitespace can be between them, but not a comment.
     */
    public function isCallParenthesis(int $ahead): bool
    {
        if (!$this->isSymbol('(', $ahead)) {
            return false;
        }

        $name = $this->peek($ahead - 1);
        $nameEnd = $name->offset + strlen($name->text);
        $gapLength = $this->peek($ahead)->offset - $nameEnd;

        return $gapLength === 0
            || ($this->options->ignoreSpace && strspn($this->source->text, self::WHITESPACE, $nameEnd, $gapLength) === $gapLength);
    }

    private function isDirectlyAfterDot(int $ahead): bool
    {
        $previous = $this->tokens[$this->position + $ahead - 1] ?? null;

        return $previous !== null && $previous->type === TokenType::Symbol && $previous->text === '.' && $previous->offset + 1 === $this->peek($ahead)->offset;
    }

    /**
     * @phpstan-impure
     */
    public function tryIdentifier(): ?string
    {
        if (!$this->isIdentifier()) {
            return null;
        }

        return self::identifierName($this->next());
    }

    /**
     * @throws SqlSyntaxException
     * @phpstan-impure
     */
    public function expectIdentifier(string $what = 'identifier'): string
    {
        $name = $this->tryIdentifier();
        if ($name === null) {
            throw $this->error("expected {$what}");
        }

        return $name;
    }

    /**
     * Reads a name after a dot. The lexer does not read a word directly after a dot as a keyword, thus a reserved word is a name there.
     *
     * @throws SqlSyntaxException
     * @phpstan-impure
     */
    public function expectIdentifierAfterDot(): string
    {
        return $this->expectIdentifier();
    }

    /**
     * Reads an identifier or a string literal (ident_or_text of the server grammar).
     *
     * @phpstan-impure
     */
    public function tryIdentifierOrString(): ?string
    {
        if ($this->tokens[$this->position]->type === TokenType::String) {
            return $this->stringValue($this->next());
        }

        return $this->tryIdentifier();
    }

    /**
     * @throws SqlSyntaxException
     * @phpstan-impure
     */
    public function expectIdentifierOrString(string $what = 'identifier or string'): string
    {
        $name = $this->tryIdentifierOrString();
        if ($name === null) {
            throw $this->error("expected {$what}");
        }

        return $name;
    }

    public function isType(
        TokenType $type,
        int $ahead = 0,
    ): bool
    {
        return $this->peek($ahead)->type === $type;
    }

    /**
     * @phpstan-impure
     */
    public function tryType(TokenType $type): ?Token
    {
        if ($this->tokens[$this->position]->type !== $type) {
            return null;
        }

        return $this->next();
    }

    /**
     * @throws SqlSyntaxException
     * @phpstan-impure
     */
    public function expectType(
        TokenType $type,
        string $what,
    ): Token
    {
        $token = $this->tryType($type);
        if ($token === null) {
            throw $this->error("expected {$what}");
        }

        return $token;
    }

    /**
     * @throws SqlSyntaxException
     * @phpstan-impure
     */
    public function expectString(string $what = 'string'): string
    {
        return $this->stringValue($this->expectType(TokenType::String, $what));
    }

    /**
     * @return numeric-string
     *
     * @throws SqlSyntaxException
     *
     * @phpstan-impure
     */
    public function expectUnsignedInteger(string $what = 'integer'): string
    {
        /** @var numeric-string $text */
        $text = $this->expectType(TokenType::Integer, $what)->text;

        return $text;
    }

    public function error(string $problem): SqlSyntaxException
    {
        return SqlSyntaxException::create($problem, $this->source->text, $this->tokens[$this->position]->offset);
    }

    /**
     * Sets the source range of a node: from the token at $startPosition to the last consumed token.
     *
     * @param T $node
     * @return T
     *
     * @template T of Node
     */
    public function locate(
        Node $node,
        int $startPosition,
    ): Node
    {
        $start = $this->tokens[$startPosition]->offset;
        $last = $this->tokens[$this->position > $startPosition ? $this->position - 1 : $startPosition];
        $node->setSource($this->source, $start, $last->offset + strlen($last->text));

        return $node;
    }

    /**
     * Sets the source range of a node: from a byte offset to the last consumed token.
     */
    public function locateFromOffset(
        Node $node,
        int $startOffset,
    ): void
    {
        $last = $this->tokens[$this->position > 0 ? $this->position - 1 : 0];
        $node->setSource($this->source, $startOffset, $last->offset + strlen($last->text));
    }

    /**
     * Is the current token `@` of a user variable or of a host, not the first `@` of `@@`
     */
    public function isSingleAt(int $ahead = 0): bool
    {
        return $this->isSymbol('@', $ahead) && !$this->isDoubleAt($ahead);
    }

    /**
     * Is the current token the first `@` of `@@`, the start of a system variable
     */
    public function isDoubleAt(int $ahead = 0): bool
    {
        return $this->isSymbol('@', $ahead)
            && $this->isSymbol('@', $ahead + 1)
            && $this->peek($ahead + 1)->offset === $this->peek($ahead)->offset + 1;
    }

    /**
     * Reads `@` and the name directly after it: plain, or quoted like a string or an identifier.
     * The name is empty when no name follows directly: the server reads `@ a` as the variable `@` and the alias `a`.
     *
     * @throws SqlSyntaxException
     * @phpstan-impure
     */
    public function expectAtAndName(): string
    {
        $at = $this->peek();
        $this->expectSymbol('@');
        $token = $this->peek();
        if ($token->offset !== $at->offset + 1) {
            return '';
        }

        if ($token->type === TokenType::NameAfterAt) {
            return $this->next()->text;
        }
        if ($token->type === TokenType::String) {
            return $this->stringValue($this->next());
        }
        if ($token->type === TokenType::QuotedIdentifier) {
            return self::identifierName($this->next());
        }

        return '';
    }

    public static function identifierName(Token $token): string
    {
        if ($token->type === TokenType::QuotedIdentifier) {
            $quote = $token->text[0];

            return str_replace($quote . $quote, $quote, substr($token->text, 1, -1));
        }

        return $token->text;
    }

    public function stringValue(Token $token): string
    {
        $text = $token->text;
        $quoteOffset = $text[0] === "'" || $text[0] === '"' ? 0 : 1; // N'string'
        $quote = $text[$quoteOffset];
        $content = substr($text, $quoteOffset + 1, -1);
        if ($this->options->noBackslashEscapes) {
            return str_replace($quote . $quote, $quote, $content);
        }

        $length = strlen($content);
        $specialChars = '\\' . $quote;

        $value = '';
        $position = 0;
        while (($plainLength = strcspn($content, $specialChars, $position)) < $length - $position) {
            $value .= substr($content, $position, $plainLength);
            $position += $plainLength;

            // the lexer puts a character after each backslash and a second quote after each quote
            $next = $content[$position + 1];
            $value .= $content[$position] === '\\' ? self::STRING_ESCAPES[$next] ?? $next : $quote;
            $position += 2;
        }

        return $value . substr($content, $position);
    }

}
