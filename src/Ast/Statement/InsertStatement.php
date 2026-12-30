<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * INSERT or REPLACE. The kind of the statement tells them apart.
 *
 * @api
 */
final class InsertStatement extends Statement
{

    /**
     * @param list<DmlOption>        $options              `LOW_PRIORITY`, `DELAYED`, `HIGH_PRIORITY`, `IGNORE`
     * @param TableName              $table                table that gets the rows
     * @param list<string>           $partitions
     * @param list<ColumnAssignment> $onDuplicateKeyUpdate always empty for REPLACE
     * @param string|null            $optimizerHints       text in the `/*+` comment, e.g. `NO_MERGE(t)`; the parser does not check it
     */
    public function __construct(
        bool $isReplace,
        public readonly array $options,
        public readonly TableName $table,
        public readonly array $partitions,
        public readonly InsertValues|InsertAssignments|InsertQuery $source,
        public readonly array $onDuplicateKeyUpdate,
        public readonly ?string $optimizerHints,
    )
    {
        parent::__construct($isReplace ? StatementKind::Replace : StatementKind::Insert);
    }

    public function getChildren(): array
    {
        return self::collect($this->table, $this->source, $this->onDuplicateKeyUpdate);
    }

}
