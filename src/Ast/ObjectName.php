<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast;

/**
 * Name of a schema object: `name` or `schema.name`
 *
 * @api
 */
abstract class ObjectName extends Node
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
