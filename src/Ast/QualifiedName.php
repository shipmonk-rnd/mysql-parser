<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast;

/**
 * Name of a schema object that is not a table or a view, for example a procedure, a function, an event or a trigger: `name` or `schema.name`
 *
 * @api
 */
final class QualifiedName extends Node
{

    public function __construct(
        public readonly ?string $schema,
        public readonly string $name,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

    public function getFullName(): string
    {
        return $this->schema === null ? $this->name : "{$this->schema}.{$this->name}";
    }

}
