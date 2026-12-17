<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * @api
 */
final class ColumnDefinition extends TableElement
{

    /**
     * @param bool|null             $nullable         true for NULL, false for NOT NULL, null when not given
     * @param Expression|null       $default          literal, NOW() form, or Parenthesized for `DEFAULT (expression)`
     * @param Expression|null       $onUpdate         the CURRENT_TIMESTAMP form of ON UPDATE
     * @param string|null           $primaryKey       `PRIMARY KEY` or `KEY`, null when not given
     * @param string|null           $uniqueKey        `UNIQUE` or `UNIQUE KEY`, null when not given
     * @param string|null           $columnFormat     `DEFAULT`, `FIXED` or `DYNAMIC`
     * @param string|null           $storage          `DEFAULT`, `DISK` or `MEMORY`
     * @param bool|null             $visible          true for VISIBLE, false for INVISIBLE, null when not given
     * @param Expression|null       $generatedAs      expression of a generated column
     * @param string|null           $generatedStorage `VIRTUAL` or `STORED`
     * @param list<CheckDefinition> $checks
     */
    public function __construct(
        public readonly string $name,
        public readonly DataType $type,
        public readonly ?bool $nullable,
        public readonly ?Expression $default,
        public readonly ?Expression $onUpdate,
        public readonly bool $autoIncrement,
        public readonly bool $serialDefaultValue,
        public readonly ?string $primaryKey,
        public readonly ?string $uniqueKey,
        public readonly ?string $comment,
        public readonly ?string $collation,
        public readonly ?string $columnFormat,
        public readonly ?string $storage,
        public readonly ?string $srid,
        public readonly ?bool $visible,
        public readonly bool $notSecondary,
        public readonly ?string $engineAttribute,
        public readonly ?string $secondaryEngineAttribute,
        public readonly ?Expression $generatedAs,
        public readonly bool $generatedAlways,
        public readonly ?string $generatedStorage,
        public readonly array $checks,
        public readonly ?ReferenceDefinition $reference,
    )
    {
    }

    public function hasDefault(): bool
    {
        return $this->default !== null;
    }

}
