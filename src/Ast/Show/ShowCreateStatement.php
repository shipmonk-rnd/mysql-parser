<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\ObjectName;

/**
 * `SHOW CREATE {TABLE | VIEW | PROCEDURE | FUNCTION | TRIGGER | EVENT} name`. SHOW CREATE DATABASE and SHOW CREATE USER have classes of their own.
 *
 * @api
 */
final class ShowCreateStatement extends ShowStatement
{

    /**
     * @param ObjectName $name a TableName for `TABLE` and `VIEW`; a StoredProgramName for `PROCEDURE`, `FUNCTION`, `TRIGGER` and `EVENT`
     */
    public function __construct(
        public readonly ShowCreateObject $object,
        public readonly ObjectName $name,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<ObjectName>
     */
    public function getChildren(): array
    {
        return [$this->name];
    }

}
