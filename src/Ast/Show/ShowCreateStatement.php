<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\QualifiedName;

/**
 * `SHOW CREATE {TABLE | VIEW | PROCEDURE | FUNCTION | TRIGGER | EVENT} name`. SHOW CREATE DATABASE and SHOW CREATE USER have classes of their own.
 *
 * @api
 */
final class ShowCreateStatement extends ShowStatement
{

    public function __construct(
        public readonly ShowCreateObject $object,
        public readonly QualifiedName $name,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<QualifiedName>
     */
    public function getChildren(): array
    {
        return [$this->name];
    }

}
