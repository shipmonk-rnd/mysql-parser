<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `GET_FORMAT(type, locale)`
 *
 * @api
 */
final class GetFormatExpression extends Expression
{

    public function __construct(
        public readonly GetFormatType $type,
        public readonly Expression $locale,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->locale];
    }

}
