<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use function array_map;

/**
 * `SET column = value, ... [AS alias]` of INSERT and REPLACE. The statement writes one row.
 *
 * @api
 */
final class InsertAssignments extends InsertSource
{

    /**
     * @param non-empty-list<ColumnAssignment> $assignments
     * @param InsertRowAlias|null              $rowAlias    alias of the new row, only in INSERT
     */
    public function __construct(
        public readonly array $assignments,
        public readonly ?InsertRowAlias $rowAlias,
    )
    {
    }

    /**
     * @return non-empty-list<Identifier>
     */
    public function getTargetColumns(): array
    {
        return array_map(static fn (ColumnAssignment $assignment): Identifier => $assignment->column, $this->assignments);
    }

    /**
     * @return list<ColumnAssignment|InsertRowAlias>
     */
    public function getChildren(): array
    {
        return self::collect($this->assignments, $this->rowAlias);
    }

}
