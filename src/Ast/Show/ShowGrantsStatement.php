<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * `SHOW GRANTS [FOR account [USING role, ...]]`
 *
 * @api
 */
final class ShowGrantsStatement extends ShowStatement
{

    /**
     * @param ShowGrantsTarget|null $target null for the form without FOR, which shows the grants of the current user
     */
    public function __construct(
        public readonly ?ShowGrantsTarget $target,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<ShowGrantsTarget>
     */
    public function getChildren(): array
    {
        return self::collect($this->target);
    }

}
