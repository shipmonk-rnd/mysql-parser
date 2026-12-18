<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * `SHOW {EVENTS | OPEN TABLES | TABLE STATUS | [FULL] TRIGGERS} [{FROM | IN} database] [LIKE ... | WHERE ...]`
 *
 * @api
 */
final class ShowDatabaseObjectsStatement extends ShowStatement
{

    public function __construct(
        public readonly ShowDatabaseObjects $objects,
        public readonly ?string $database,
        public readonly ?ShowFilter $filter,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<ShowFilter>
     */
    public function getChildren(): array
    {
        return self::collect($this->filter);
    }

}
