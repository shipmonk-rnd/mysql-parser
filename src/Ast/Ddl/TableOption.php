<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * @api
 */
final class TableOption extends Node
{

    public const ENGINE = 'ENGINE';
    public const COMMENT = 'COMMENT';
    public const CHARACTER_SET = 'CHARACTER SET';
    public const COLLATE = 'COLLATE';
    public const AUTO_INCREMENT = 'AUTO_INCREMENT';
    public const ROW_FORMAT = 'ROW_FORMAT';

    /**
     * @param string          $name   upper-case canonical option name, e.g. `ENGINE`, `CHARACTER SET`, `COLLATE`, `COMMENT`, `DATA DIRECTORY`
     * @param string          $value  decoded text for a string and a name, source text for the other kinds, empty for UNION and an option without a value
     * @param list<TableName> $tables tables of the UNION option
     */
    public function __construct(
        public readonly string $name,
        public readonly string $value,
        public readonly TableOptionValueKind $valueKind,
        public readonly array $tables,
    )
    {
    }

    /**
     * @return list<TableName>
     */
    public function getChildren(): array
    {
        return $this->tables;
    }

}
