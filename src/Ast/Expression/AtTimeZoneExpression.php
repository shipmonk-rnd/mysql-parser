<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `expression AT TIME ZONE 'zone'` or `expression AT LOCAL` inside CAST
 *
 * @api
 */
final class AtTimeZoneExpression extends Expression
{

    /**
     * @param Literal|null $timeZone null for AT LOCAL. The grammar of MySQL 8.0 has AT LOCAL, but the server does not support it.
     */
    public function __construct(
        public readonly Expression $expression,
        public readonly ?Literal $timeZone,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return self::collect($this->expression, $this->timeZone);
    }

}
