<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Node;
use function array_map;
use function in_array;

/**
 * Type of a column, or the target type of CAST and similar functions.
 * The type `SIGNED` or `UNSIGNED` of CAST has the sign as its name. The optional word `INTEGER` is left out.
 *
 * @api
 */
final class DataType extends Node
{

    /**
     * @param string                  $name       upper-case type name as written, e.g. `VARCHAR`, `INTEGER`, `DOUBLE PRECISION`, `NATIONAL CHAR VARYING`
     * @param list<string>            $parameters length, or precision and scale, as written
     * @param list<Literal>           $values     values of ENUM and SET: string, hexadecimal or bit literals
     * @param list<DataTypeAttribute> $attributes attributes in the source order
     */
    public function __construct(
        public readonly string $name,
        public readonly array $parameters,
        public readonly array $values,
        public readonly array $attributes,
        public readonly ?string $charset,
    )
    {
    }

    /**
     * @return list<Literal>
     */
    public function getChildren(): array
    {
        return $this->values;
    }

    /**
     * @return list<string> text of the ENUM or SET values; a hexadecimal or bit literal gives its source text
     */
    public function getValueTexts(): array
    {
        return array_map(static fn (Literal $value): string => $value->value, $this->values);
    }

    public function isUnsigned(): bool
    {
        return $this->name === 'UNSIGNED' || in_array(DataTypeAttribute::Unsigned, $this->attributes, true);
    }

}
