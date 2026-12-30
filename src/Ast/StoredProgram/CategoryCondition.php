<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

/**
 * `SQLWARNING`, `NOT FOUND` or `SQLEXCEPTION` in a HandlerDeclaration
 *
 * @api
 */
final class CategoryCondition extends ConditionValue
{

    public function __construct(
        public readonly ConditionCategory $category,
    )
    {
    }

}
