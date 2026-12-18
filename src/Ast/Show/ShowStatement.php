<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * A SHOW statement. Each form has a subclass. The server sends a result set for each of them.
 *
 * @api
 */
abstract class ShowStatement extends Statement
{

    public function __construct()
    {
        parent::__construct(StatementKind::Show);
    }

}
