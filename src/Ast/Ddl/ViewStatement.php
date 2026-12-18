<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * CREATE VIEW or ALTER VIEW
 *
 * @api
 */
abstract class ViewStatement extends Statement
{

    /**
     * @param string|null  $definer user after DEFINER =, as written, e.g. `'app'@'%'` or `CURRENT_USER`
     * @param list<string> $columns names of the view columns; empty when the statement has no column list
     */
    public function __construct(
        StatementKind $kind,
        public readonly ?ViewAlgorithm $algorithm,
        public readonly ?string $definer,
        public readonly ?SqlSecurity $security,
        public readonly QualifiedName $view,
        public readonly array $columns,
        public readonly QueryExpression $query,
        public readonly ?ViewCheckOption $checkOption,
    )
    {
        parent::__construct($kind);
    }

    /**
     * @return list<QualifiedName|QueryExpression>
     */
    public function getChildren(): array
    {
        return [$this->view, $this->query];
    }

}
