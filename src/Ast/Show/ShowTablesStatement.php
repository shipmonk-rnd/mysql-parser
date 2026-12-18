<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * `SHOW [EXTENDED] [FULL] TABLES [{FROM | IN} database] [LIKE ... | WHERE ...]`
 *
 * @api
 */
final class ShowTablesStatement extends ShowStatement
{

    public function __construct(
        public readonly bool $extended,
        public readonly bool $full,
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
