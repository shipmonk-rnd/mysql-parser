<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Ddl\DataType;
use ShipMonk\MySqlParser\Ast\Expression\JsonFallback;
use ShipMonk\MySqlParser\Ast\Expression\Literal;

/**
 * `name type [COLLATE collation] [EXISTS] PATH path [fallback ON EMPTY] [fallback ON ERROR]`
 *
 * @api
 */
final class JsonPathColumn extends JsonTableColumn
{

    /**
     * @param bool $exists true for EXISTS PATH: the column says if the path exists
     */
    public function __construct(
        public readonly string $name,
        public readonly DataType $type,
        public readonly ?string $collation,
        public readonly bool $exists,
        public readonly Literal $path,
        public readonly ?JsonFallback $onEmpty,
        public readonly ?JsonFallback $onError,
    )
    {
    }

    public function getChildren(): array
    {
        return self::collectInSourceOrder($this->type, $this->path, $this->onEmpty, $this->onError);
    }

}
