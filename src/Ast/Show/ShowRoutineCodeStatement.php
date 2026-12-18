<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\StoredProgramName;

/**
 * `SHOW {PROCEDURE | FUNCTION} CODE name`. Only a debug build of the server runs it.
 *
 * @api
 */
final class ShowRoutineCodeStatement extends ShowStatement
{

    public function __construct(
        public readonly RoutineType $routineType,
        public readonly StoredProgramName $name,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<StoredProgramName>
     */
    public function getChildren(): array
    {
        return [$this->name];
    }

}
