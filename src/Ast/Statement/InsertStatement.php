<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;
use function array_merge;

/**
 * INSERT or REPLACE
 *
 * @api
 */
final class InsertStatement extends Statement
{

    /**
     * @param list<DmlOption>        $options              `LOW_PRIORITY`, `DELAYED`, `HIGH_PRIORITY`, `IGNORE`
     * @param list<string>           $partitions
     * @param list<Identifier>|null  $columns              null when the statement has no column list
     * @param list<list<Expression>> $rows                 rows of the VALUES form
     * @param list<ColumnAssignment> $assignments          assignments of the SET form
     * @param QueryExpression|null   $query                source of the INSERT ... SELECT form
     * @param InsertRowAlias|null    $rowAlias             alias of the new row in the VALUES form and the SET form
     * @param list<ColumnAssignment> $onDuplicateKeyUpdate
     */
    public function __construct(
        public readonly bool $isReplace,
        public readonly array $options,
        public readonly QualifiedName $table,
        public readonly array $partitions,
        public readonly ?array $columns,
        public readonly array $rows,
        public readonly array $assignments,
        public readonly ?QueryExpression $query,
        public readonly ?InsertRowAlias $rowAlias,
        public readonly array $onDuplicateKeyUpdate,
    )
    {
        parent::__construct($isReplace ? StatementKind::Replace : StatementKind::Insert);
    }

    public function getChildren(): array
    {
        return self::collect($this->table, $this->columns, array_merge(...$this->rows), $this->assignments, $this->query, $this->rowAlias, $this->onDuplicateKeyUpdate);
    }

}
