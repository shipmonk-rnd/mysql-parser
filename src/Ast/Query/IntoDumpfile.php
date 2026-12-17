<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * `INTO DUMPFILE 'file'`
 *
 * @api
 */
final class IntoDumpfile extends IntoClause
{

    public function __construct(
        public readonly string $fileName,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
