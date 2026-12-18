<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Ddl\CheckDefinition;

/**
 * `ADD [CONSTRAINT [name]] CHECK (expression) [[NOT] ENFORCED]`. An item of the list form `ADD (...)` gives this action too; then its source text is the item, without ADD.
 *
 * @api
 */
final class AddCheck extends AlterAction
{

    public function __construct(
        public readonly CheckDefinition $check,
    )
    {
    }

    /**
     * @return list<CheckDefinition>
     */
    public function getChildren(): array
    {
        return [$this->check];
    }

}
