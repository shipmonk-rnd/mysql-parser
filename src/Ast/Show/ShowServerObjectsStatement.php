<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * `SHOW {DATABASES | CHARACTER SET | COLLATION | PROCEDURE STATUS | FUNCTION STATUS} [LIKE ... | WHERE ...]`
 *
 * @api
 */
final class ShowServerObjectsStatement extends ShowStatement
{

    public function __construct(
        public readonly ShowServerObjects $objects,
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
