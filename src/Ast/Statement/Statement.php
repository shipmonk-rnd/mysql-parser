<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Node;
use function in_array;

/**
 * @api
 */
abstract class Statement extends Node
{

    private const ROWSET_KINDS = [
        StatementKind::Show,
        StatementKind::Call,
        StatementKind::Explain,
        StatementKind::Describe,
        StatementKind::Help,
        StatementKind::AnalyzeTable,
        StatementKind::CheckTable,
        StatementKind::ChecksumTable,
        StatementKind::OptimizeTable,
        StatementKind::RepairTable,
        StatementKind::CacheIndex,
    ];

    public function __construct(
        public readonly StatementKind $kind,
    )
    {
    }

    /**
     * Does the statement change schema objects? See StatementKind::isDdl().
     */
    public function isDdl(): bool
    {
        return $this->kind->isDdl();
    }

    /**
     * Does the server send a result set for the statement.
     * The result is false for EXECUTE: its result set depends on the prepared statement.
     */
    public function returnsRowset(): bool
    {
        return in_array($this->kind, self::ROWSET_KINDS, true);
    }

}
