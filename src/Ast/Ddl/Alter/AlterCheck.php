<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `ALTER CHECK name [NOT] ENFORCED`: the server looks for the name only among the check constraints
 *
 * @api
 */
final class AlterCheck extends AlterAction
{

    public function __construct(
        public readonly string $name,
        public readonly bool $enforced,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
