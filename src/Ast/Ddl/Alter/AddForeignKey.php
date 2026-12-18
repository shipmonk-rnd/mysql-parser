<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Ddl\ForeignKeyDefinition;

/**
 * `ADD [CONSTRAINT [name]] FOREIGN KEY ...`. An item of the list form `ADD (...)` gives this action too; then its source text is the item, without ADD.
 *
 * @api
 */
final class AddForeignKey extends AlterAction
{

    public function __construct(
        public readonly ForeignKeyDefinition $foreignKey,
    )
    {
    }

    /**
     * @return list<ForeignKeyDefinition>
     */
    public function getChildren(): array
    {
        return [$this->foreignKey];
    }

}
