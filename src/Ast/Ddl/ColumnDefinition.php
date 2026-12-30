<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * @api
 */
final class ColumnDefinition extends TableElement
{

    /**
     * @param bool|null             $nullable   true for NULL, false for NOT NULL, null when not given. The last clause decides, and
     *                                          AUTO_INCREMENT and SERIAL DEFAULT VALUE include NOT NULL: `NULL AUTO_INCREMENT` gives false,
     *                                          `AUTO_INCREMENT NULL` gives true. A PRIMARY KEY with NULL always gives true, and the server rejects it.
     * @param Expression|null       $default    literal, NOW() form, or Parenthesized for `DEFAULT (expression)`. The last clause wins, but
     *                                          DEFAULT NULL does not remove an expression. The syntax accepts an expression together with
     *                                          another value that is not NULL, but the server does not create such a column.
     * @param Expression|null       $onUpdate   the CURRENT_TIMESTAMP form of ON UPDATE
     * @param bool                  $primaryKey `PRIMARY KEY` or `KEY`
     * @param bool                  $uniqueKey  `UNIQUE` or `UNIQUE KEY`
     * @param bool|null             $visible    true for VISIBLE, false for INVISIBLE, null when not given
     * @param GeneratedColumn|null  $generated  null for a column that is not generated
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
        public readonly bool $primaryKey,
        public readonly bool $uniqueKey,
        public readonly ?string $comment,
        public readonly ?string $collation,
        public readonly ?ColumnFormat $columnFormat,
        public readonly ?ColumnStorage $storage,
        public readonly ?string $srid,
        public readonly ?bool $visible,
        public readonly bool $notSecondary,
        public readonly ?string $engineAttribute,
        public readonly ?string $secondaryEngineAttribute,
        public readonly ?GeneratedColumn $generated,
        public readonly array $checks,
        public readonly ?ReferenceDefinition $reference,
    )
    {
    }

    public function getChildren(): array
    {
        return self::collectInSourceOrder($this->type, $this->generated, $this->default, $this->onUpdate, $this->checks, $this->reference);
    }

    public function hasDefault(): bool
    {
        return $this->default !== null;
    }

}
