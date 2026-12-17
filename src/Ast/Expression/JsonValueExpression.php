<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\DataType;

/**
 * `JSON_VALUE(document, path [RETURNING type] [... ON EMPTY] [... ON ERROR])`
 *
 * @api
 */
final class JsonValueExpression extends FunctionCall
{

    public function __construct(
        public readonly Expression $document,
        public readonly Literal $path,
        public readonly ?DataType $returning,
        public readonly ?JsonFallback $onEmpty,
        public readonly ?JsonFallback $onError,
    )
    {
        parent::__construct('JSON_VALUE');
    }

    /**
     * @return list<Expression|DataType|JsonFallback>
     */
    public function getChildren(): array
    {
        return self::collect($this->document, $this->path, $this->returning, $this->onEmpty, $this->onError);
    }

}
