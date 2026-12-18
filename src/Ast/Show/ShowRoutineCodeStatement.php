<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\QualifiedName;

/**
 * `SHOW {PROCEDURE | FUNCTION} CODE name`. Only a debug build of the server runs it.
 *
 * @api
 */
final class ShowRoutineCodeStatement extends ShowStatement
{

    public function __construct(
        public readonly RoutineType $routineType,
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
