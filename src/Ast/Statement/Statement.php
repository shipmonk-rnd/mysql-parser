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
        StatementKind::AnalyzeTable,
        StatementKind::CheckTable,
        StatementKind::ChecksumTable,
        StatementKind::OptimizeTable,
        StatementKind::RepairTable,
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
     * For some statements, only the server knows the answer when it runs them:
     * - The result is false for EXECUTE, but its result set depends on the prepared statement.
     * - The result is true for CALL, but a procedure can also send no result set, or more than one.
     * - The result is true for CREATE USER IF NOT EXISTS with RANDOM PASSWORD, but the server sends no result set when it creates no user.
     */
    public function returnsRowset(): bool
    {
        return in_array($this->kind, self::ROWSET_KINDS, true);
    }

}
