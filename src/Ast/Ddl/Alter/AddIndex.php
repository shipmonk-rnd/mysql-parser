<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Ddl\IndexDefinition;

/**
 * `ADD [CONSTRAINT [name]] {INDEX | KEY | UNIQUE | PRIMARY KEY | FULLTEXT | SPATIAL} ...`
 *
 * @api
 */
final class AddIndex extends AlterAction
{

    public function __construct(
        public readonly IndexDefinition $index,
    )
    {
    }

    /**
     * @return list<IndexDefinition>
     */
    public function getChildren(): array
    {
        return [$this->index];
    }

}
