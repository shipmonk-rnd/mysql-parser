<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * `SHOW COUNT(*) {WARNINGS | ERRORS}`
 *
 * @api
 */
final class ShowDiagnosticsCountStatement extends ShowStatement
{

    public function __construct(
        public readonly DiagnosticsType $type,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<never>
     */
    public function getChildren(): array
    {
        return [];
    }

}
