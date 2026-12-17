<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `MAXVALUE` as a value of a partition definition
 *
 * @api
 */
final class MaxValueKeyword extends Expression
{

    public function getChildren(): array
    {
        return [];
    }

}
