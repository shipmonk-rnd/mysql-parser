<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Bare `DEFAULT` as a value in INSERT, UPDATE and SET
 *
 * @api
 */
final class DefaultKeyword extends Expression
{

    public function getChildren(): array
    {
        return [];
    }

}
