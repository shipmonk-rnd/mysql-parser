<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `DECLARE name, ... type [COLLATE collation] [DEFAULT default]`
 *
 * @api
 */
final class VariableDeclaration extends Declaration
{

    /**
     * @param non-empty-list<string> $names   all names have the same type and default value
     * @param Expression|null        $default without DEFAULT, the value is NULL
     */
    public function __construct(
        public readonly array $names,
        public readonly DataType $type,
        public readonly ?string $collation,
        public readonly ?Expression $default,
    )
    {
    }

    /**
     * @return list<DataType|Expression>
     */
    public function getChildren(): array
    {
        return self::collect($this->type, $this->default);
    }

}
