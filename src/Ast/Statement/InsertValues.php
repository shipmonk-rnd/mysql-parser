<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use function array_merge;

/**
 * `[(column, ...)] {VALUES | VALUE} (value, ...), ... [AS alias]` of INSERT and REPLACE.
 * `VALUES ROW(...)` is a query on the server, thus it is an InsertQuery with a TableValueConstructor.
 *
 * @api
 */
final class InsertValues extends InsertSource
{

    /**
     * @param list<Identifier>                 $columns  empty without a column list and for `()`, which are the same on the server
     * @param non-empty-list<list<Expression>> $rows     a row is empty for `()`: each column gets its default value
     * @param InsertRowAlias|null              $rowAlias alias of the new row, only in INSERT
     */
    public function __construct(
        public readonly array $columns,
        public readonly array $rows,
        public readonly ?InsertRowAlias $rowAlias,
    )
    {
    }

    public function getTargetColumns(): array
    {
        return $this->columns;
    }

    public function getChildren(): array
    {
        return self::collect($this->columns, array_merge(...$this->rows), $this->rowAlias);
    }

}
