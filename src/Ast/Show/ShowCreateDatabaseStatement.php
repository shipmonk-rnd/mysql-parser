<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * `SHOW CREATE {DATABASE | SCHEMA} [IF NOT EXISTS] name`
 *
 * @api
 */
final class ShowCreateDatabaseStatement extends ShowStatement
{

    public function __construct(
        public readonly bool $ifNotExists,
        public readonly string $database,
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
