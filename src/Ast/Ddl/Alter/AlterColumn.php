<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `ALTER [COLUMN] name {SET DEFAULT value | DROP DEFAULT | SET VISIBLE | SET INVISIBLE}`
 *
 * @api
 */
final class AlterColumn extends AlterAction
{

    /**
     * @param Expression|null $setDefault value of SET DEFAULT
     * @param bool|null       $visible    true for SET VISIBLE, false for SET INVISIBLE, null otherwise
     */
    public function __construct(
        public readonly string $name,
        public readonly ?Expression $setDefault,
        public readonly bool $dropDefault,
        public readonly ?bool $visible,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return $this->setDefault === null ? [] : [$this->setDefault];
    }

}
