<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * Statement without a class of its own. $kind tells what it does.
 * When $isChecked is true, the parser checked the statement against the grammar, and $parts holds the nodes that it parsed:
 * expressions, queries, names of tables and routines, data types, accounts, the assignments of SET, and the statement that is the body of a stored program.
 * When $isChecked is false, the parser recognized only the leading keywords, and $parts is empty.
 *
 * The content and the order of $parts are not a part of the API: a new version can add parts, or give a statement a class of its own.
 * Find a part with find(), or with getChildren() and instanceof, not by its position.
 *
 * @api
 */
final class GenericStatement extends Statement
{

    /**
     * @param list<Node> $parts         parsed parts in the source order
     * @param bool       $returnsRowset does the server send a result set for the statement. The caller must give the right value, because $kind does not override it.
     */
    public function __construct(
        StatementKind $kind,
        public readonly bool $isChecked,
        public readonly array $parts,
        private readonly bool $returnsRowset,
    )
    {
        parent::__construct($kind);
    }

    /**
     * @return list<Node>
     */
    public function getChildren(): array
    {
        return $this->parts;
    }

    public function returnsRowset(): bool
    {
        return $this->returnsRowset;
    }

}
