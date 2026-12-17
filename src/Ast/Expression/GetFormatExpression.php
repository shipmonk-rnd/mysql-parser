<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `GET_FORMAT(type, format)`, e.g. `GET_FORMAT(DATE, 'EUR')`
 *
 * @api
 */
final class GetFormatExpression extends FunctionCall
{

    public function __construct(
        public readonly GetFormatType $type,
        public readonly Expression $format,
    )
    {
        parent::__construct('GET_FORMAT');
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->format];
    }

}
