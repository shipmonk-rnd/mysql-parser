<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * `name FOR ORDINALITY`
 *
 * @api
 */
final class JsonOrdinalityColumn extends JsonTableColumn
{

    public function __construct(
        public readonly string $name,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
