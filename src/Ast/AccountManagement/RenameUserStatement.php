<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `RENAME USER old TO new, ...`
 *
 * @api
 */
final class RenameUserStatement extends Statement
{

    /**
     * @param non-empty-list<AccountRename> $renames
     */
    public function __construct(
        public readonly array $renames,
    )
    {
        parent::__construct(StatementKind::UserManagement);
    }

    /**
     * @return list<AccountRename>
     */
    public function getChildren(): array
    {
        return $this->renames;
    }

}
