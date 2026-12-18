<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `CREATE [OR REPLACE] [ALGORITHM = ...] [DEFINER = user] [SQL SECURITY ...] VIEW name [(columns)] AS query [WITH ... CHECK OPTION]`
 *
 * @api
 */
final class CreateViewStatement extends ViewDefinitionStatement
{

    /**
     * @param list<string> $columns names of the view columns; empty when the statement has no column list
     */
    public function __construct(
        public readonly bool $orReplace,
        ?ViewAlgorithm $algorithm,
        ?Account $definer,
        ?SqlSecurity $security,
        QualifiedName $view,
        array $columns,
        QueryExpression $query,
        ?ViewCheckOption $checkOption,
    )
    {
        parent::__construct(StatementKind::CreateView, $algorithm, $definer, $security, $view, $columns, $query, $checkOption);
    }

}
