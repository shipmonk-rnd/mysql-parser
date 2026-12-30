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
     * @param ColumnNullability|null $nullability        NULL and NOT NULL clauses, null when the column has none. See isNullable() for the effect.
     * @param Expression|null        $default            literal, number with a sign, NOW() form, or Parenthesized for `DEFAULT (expression)`
     * @param list<Expression>       $overriddenDefaults values of the other DEFAULT clauses, in source order. The last clause gives $default, but
     *                                                   DEFAULT NULL does not override an expression. The server can still reject the column
     *                                                   because of these clauses, e.g. `DEFAULT (1) DEFAULT 2`.
     * @param Expression|null        $onUpdate           the CURRENT_TIMESTAMP form of ON UPDATE
     * @param bool                   $primaryKey         `PRIMARY KEY` or `KEY`
     * @param bool                   $uniqueKey          `UNIQUE` or `UNIQUE KEY`
     * @param bool|null              $visible            true for VISIBLE, false for INVISIBLE, null when not given
     * @param GeneratedColumn|null   $generated          null for a column that is not generated
     * @param list<CheckDefinition>  $checks
     */
    public function __construct(
        public readonly string $name,
        public readonly DataType $type,
        public readonly ?ColumnNullability $nullability,
        public readonly ?Expression $default,
        public readonly array $overriddenDefaults,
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
        return self::collectInSourceOrder($this->type, $this->generated, $this->default, $this->overriddenDefaults, $this->onUpdate, $this->checks, $this->reference);
    }

    /**
     * Can the column be NULL. A PRIMARY KEY constraint of the table also makes its columns NOT NULL, but the column does not know it.
     */
    public function isNullable(): bool
    {
        return match ($this->nullability) {
            ColumnNullability::Null => true,
            ColumnNullability::NotNull, ColumnNullability::OverriddenNull => false,
            null => !$this->primaryKey && !$this->autoIncrement && !$this->serialDefaultValue && $this->type->name !== 'SERIAL',
        };
    }

    public function hasDefault(): bool
    {
        return $this->default !== null;
    }

}
