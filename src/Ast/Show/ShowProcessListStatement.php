<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * `SHOW [FULL] PROCESSLIST`
 *
 * @api
 */
final class ShowProcessListStatement extends ShowStatement
{

    public function __construct(
        public readonly bool $full,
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
