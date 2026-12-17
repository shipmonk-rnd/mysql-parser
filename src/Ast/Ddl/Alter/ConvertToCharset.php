<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `CONVERT TO CHARACTER SET {name | DEFAULT} [COLLATE name]`
 *
 * @api
 */
final class ConvertToCharset extends AlterAction
{

    /**
     * @param string|null $charset null for DEFAULT
     */
    public function __construct(
        public readonly ?string $charset,
        public readonly ?string $collation,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
