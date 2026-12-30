<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\DataTypeAttribute;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function strtoupper;

/**
 * Column data types (`type` of the server grammar).
 *
 * @internal
 */
final class DataTypeParser
{

    private readonly TokenStream $tokens;

    public function __construct(
        private readonly ParserSession $session,
    )
    {
        $this->tokens = $session->tokens;
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseDataType(): DataType
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();
        if ($token->type !== TokenType::Word) {
            throw $tokens->error('expected data type');
        }

        $name = strtoupper($token->text);
        $parameters = [];
        $values = [];
        $attributes = [];
        $charset = null;
        $tokens->next();

        switch ($token->upper) {
            case 'INT':
            case 'TINYINT':
            case 'SMALLINT':
            case 'MEDIUMINT':
            case 'BIGINT':
                $parameters = $this->tryParseLength();
                $attributes = $this->parseNumericAttributes();
                break;

            case 'REAL':
                $parameters = $this->tryParsePrecision(lengthAllowed: false);
                $attributes = $this->parseNumericAttributes();
                break;

            case 'DOUBLE':
                if ($tokens->tryKeyword('PRECISION')) {
                    $name .= ' PRECISION';
                }
                $parameters = $this->tryParsePrecision(lengthAllowed: false);
                $attributes = $this->parseNumericAttributes();
                break;

            case 'FLOAT':
            case 'DECIMAL':
            case 'NUMERIC':
            case 'FIXED':
                $parameters = $this->tryParsePrecision(lengthAllowed: true);
                $attributes = $this->parseNumericAttributes();
                break;

            case 'BIT':
            case 'BLOB':
                $parameters = $this->tryParseLength();
                break;

            case 'BINARY':
                $parameters = $this->tryParseLength();
                break;

            case 'VARBINARY':
                $parameters = $this->parseLength();
                break;

            case 'BOOL':
            case 'BOOLEAN':
            case 'DATE':
            case 'TINYBLOB':
            case 'MEDIUMBLOB':
            case 'LONGBLOB':
            case 'SERIAL':
            case 'JSON':
            case 'GEOMETRY':
            case 'GEOMETRYCOLLECTION':
            case 'POINT':
            case 'MULTIPOINT':
            case 'LINESTRING':
            case 'MULTILINESTRING':
            case 'POLYGON':
            case 'MULTIPOLYGON':
                break;

            case 'YEAR':
                $parameters = $this->tryParseLength();
                $attributes = $this->parseNumericAttributes();
                break;

            case 'TIME':
            case 'TIMESTAMP':
            case 'DATETIME':
                if ($tokens->trySymbol('(')) {
                    $parameters = [$tokens->expectUnsignedInteger('precision')];
                    $tokens->expectSymbol(')');
                }
                break;

            case 'CHAR':
                if ($tokens->tryKeyword('VARYING')) {
                    $name .= ' VARYING';
                    $parameters = $this->parseLength();
                } else {
                    $parameters = $this->tryParseLength();
                }
                [$attributes, $charset] = $this->tryParseCharsetWithBinary();
                break;

            case 'VARCHAR':
                $parameters = $this->parseLength();
                [$attributes, $charset] = $this->tryParseCharsetWithBinary();
                break;

            case 'NCHAR':
                if ($tokens->tryKeyword('VARCHAR')) {
                    $name .= ' VARCHAR';
                    $parameters = $this->parseLength();
                } elseif ($tokens->tryKeyword('VARYING')) {
                    $name .= ' VARYING';
                    $parameters = $this->parseLength();
                } else {
                    $parameters = $this->tryParseLength();
                }
                if ($tokens->tryKeyword('BINARY')) {
                    $attributes[] = DataTypeAttribute::Binary;
                }
                break;

            case 'NATIONAL':
                if ($tokens->tryKeyword('VARCHAR')) {
                    $name .= ' VARCHAR';
                    $parameters = $this->parseLength();
                } else {
                    $tokens->expectKeyword('CHAR');
                    $name .= ' CHAR';
                    if ($tokens->tryKeyword('VARYING')) {
                        $name .= ' VARYING';
                        $parameters = $this->parseLength();
                    } else {
                        $parameters = $this->tryParseLength();
                    }
                }
                if ($tokens->tryKeyword('BINARY')) {
                    $attributes[] = DataTypeAttribute::Binary;
                }
                break;

            case 'NVARCHAR':
                $parameters = $this->parseLength();
                if ($tokens->tryKeyword('BINARY')) {
                    $attributes[] = DataTypeAttribute::Binary;
                }
                break;

            case 'LONG':
                if ($tokens->tryKeyword('VARBINARY')) {
                    $name .= ' VARBINARY';
                    break;
                }
                if ($tokens->tryKeyword('VARCHAR')) {
                    $name .= ' VARCHAR';
                } elseif ($tokens->isKeywords('CHAR', 'VARYING')) {
                    $tokens->skip(2);
                    $name .= ' CHAR VARYING';
                }
                [$attributes, $charset] = $this->tryParseCharsetWithBinary();
                break;

            case 'TINYTEXT':
            case 'MEDIUMTEXT':
            case 'LONGTEXT':
                [$attributes, $charset] = $this->tryParseCharsetWithBinary();
                break;

            case 'TEXT':
                $parameters = $this->tryParseLength();
                [$attributes, $charset] = $this->tryParseCharsetWithBinary();
                break;

            case 'ENUM':
            case 'SET':
                $tokens->expectSymbol('(');
                do {
                    $value = $tokens->peek();
                    if ($value->type !== TokenType::String && $value->type !== TokenType::HexLiteral && $value->type !== TokenType::BitLiteral) {
                        throw $tokens->error('expected string');
                    }
                    if ($value->type === TokenType::String && $tokens->isType(TokenType::String, 1)) {
                        // parseLiteral() joins 'a' 'b', but the server grammar has a single string here
                        $tokens->next();
                        throw $tokens->error("expected ',' or ')'");
                    }
                    $values[] = $this->session->expressions->parseLiteral();
                } while ($tokens->trySymbol(','));
                $tokens->expectSymbol(')');
                [$attributes, $charset] = $this->tryParseCharsetWithBinary();
                break;

            default:
                $tokens->rewind($start);

                throw $tokens->error('expected data type');
        }

        return $tokens->locate(new DataType($name, $parameters, $values, $attributes, $charset), $start);
    }

    /**
     * opt_charset_with_opt_binary of the server grammar
     *
     * @return array{list<DataTypeAttribute>, string|null} attributes and character set name
     *
     * @throws SqlSyntaxException
     */
    public function tryParseCharsetWithBinary(): array
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('BYTE')) {
            return [[DataTypeAttribute::Byte], null];
        }

        if ($tokens->isAnyKeyword('ASCII', 'UNICODE')) {
            $attributes = [DataTypeAttribute::from($tokens->next()->upper)];
            if ($tokens->tryKeyword('BINARY')) {
                $attributes[] = DataTypeAttribute::Binary;
            }

            return [$attributes, null];
        }

        if ($tokens->tryKeyword('BINARY')) {
            if ($tokens->isAnyKeyword('ASCII', 'UNICODE')) {
                return [[DataTypeAttribute::Binary, DataTypeAttribute::from($tokens->next()->upper)], null];
            }
            if ($this->tryCharacterSetKeyword()) {
                return [[DataTypeAttribute::Binary], $this->parseCharsetName()];
            }

            return [[DataTypeAttribute::Binary], null];
        }

        if ($this->tryCharacterSetKeyword()) {
            $charset = $this->parseCharsetName();

            return [$tokens->tryKeyword('BINARY') ? [DataTypeAttribute::Binary] : [], $charset];
        }

        return [[], null];
    }

    /**
     * `CHARACTER SET`, `CHAR SET` or `CHARSET`
     */
    public function tryCharacterSetKeyword(): bool
    {
        return $this->tokens->tryKeyword('CHARSET') || $this->tokens->tryKeywords('CHAR', 'SET');
    }

    public function isCharacterSetKeyword(): bool
    {
        return $this->tokens->isKeyword('CHARSET') || $this->tokens->isKeywords('CHAR', 'SET');
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseCharsetName(): string
    {
        if ($this->tokens->tryKeyword('BINARY')) {
            return 'binary';
        }

        return $this->tokens->expectIdentifierOrString('character set name');
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseCollationName(): string
    {
        if ($this->tokens->tryKeyword('BINARY')) {
            return 'binary';
        }

        return $this->tokens->expectIdentifierOrString('collation name');
    }

    /**
     * @return list<string>
     *
     * @throws SqlSyntaxException
     */
    private function tryParseLength(): array
    {
        return $this->tokens->isSymbol('(') ? $this->parseLength() : [];
    }

    /**
     * @return list<string>
     *
     * @throws SqlSyntaxException
     */
    private function parseLength(): array
    {
        $tokens = $this->tokens;
        $tokens->expectSymbol('(');
        $token = $tokens->peek();
        if ($token->type !== TokenType::Integer && $token->type !== TokenType::Decimal) {
            throw $tokens->error('expected length');
        }
        $tokens->next();
        $tokens->expectSymbol(')');

        return [$token->text];
    }

    /**
     * `(precision, scale)`, or `(length)` when allowed
     *
     * @return list<string>
     *
     * @throws SqlSyntaxException
     */
    private function tryParsePrecision(bool $lengthAllowed): array
    {
        $tokens = $this->tokens;
        if (!$tokens->isSymbol('(')) {
            return [];
        }

        if ($lengthAllowed && $tokens->isSymbol(')', 2)) {
            return $this->parseLength();
        }

        $tokens->expectSymbol('(');
        $precision = $tokens->expectUnsignedInteger('precision');
        $tokens->expectSymbol(',');
        $scale = $tokens->expectUnsignedInteger('scale');
        $tokens->expectSymbol(')');

        return [$precision, $scale];
    }

    /**
     * @return list<DataTypeAttribute>
     */
    private function parseNumericAttributes(): array
    {
        $attributes = [];
        while (true) {
            $attribute = $this->tokens->tryAnyKeyword('SIGNED', 'UNSIGNED', 'ZEROFILL');
            if ($attribute === null) {
                return $attributes;
            }
            $attributes[] = DataTypeAttribute::from($attribute);
        }
    }

}
