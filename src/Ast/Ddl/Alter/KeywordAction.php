<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use function in_array;

/**
 * Action without parameters, e.g. `FORCE` or `DISABLE KEYS`
 *
 * @api
 */
final class KeywordAction extends AlterAction
{

    public function __construct(
        public readonly KeywordActionKind $kind,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

    public function isStandalone(): bool
    {
        return !in_array($this->kind, [KeywordActionKind::Force, KeywordActionKind::EnableKeys, KeywordActionKind::DisableKeys], true);
    }

}
