<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `DROP CHECK name`: the server looks for the name only among the check constraints
 *
 * @api
 */
final class DropCheck extends AlterAction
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
