<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * CREATE VIEW or ALTER VIEW: the statements that define the query of a view
 *
 * @api
 */
abstract class ViewDefinitionStatement extends Statement
{

    /**
     * @param list<string> $columns names of the view columns; empty when the statement has no column list
     */
    public function __construct(
        StatementKind $kind,
        public readonly ?ViewAlgorithm $algorithm,
        public readonly ?Account $definer,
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
     * @return list<Account|QualifiedName|QueryExpression>
     */
    public function getChildren(): array
    {
        return self::collect($this->definer, $this->view, $this->query);
    }

}
