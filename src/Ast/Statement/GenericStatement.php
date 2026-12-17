<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * Statement that the parser recognizes by its leading keywords.
 * The rest of the statement is not checked against the grammar when $isChecked is false.
 *
 * @api
 */
final class GenericStatement extends Statement
{

    public function __construct(
        StatementKind $kind,
        public readonly bool $isChecked,
        private readonly bool $returnsRowset = false,
    )
    {
        parent::__construct($kind);
    }

    public function getChildren(): array
    {
        return [];
    }

    public function returnsRowset(): bool
    {
        return $this->returnsRowset || parent::returnsRowset();
    }

}
