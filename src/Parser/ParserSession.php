<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

/**
 * Parsers of one source text. They share the token stream and call each other.
 *
 * @internal
 */
final class ParserSession
{

    public readonly ExpressionParser $expressions;

    public readonly QueryParser $queries;

    public readonly DataTypeParser $dataTypes;

    public readonly DmlParser $dml;

    public readonly TableDdlParser $tableDdl;

    public readonly TableMaintenanceParser $tableMaintenance;

    public readonly SchemaDdlParser $schemaDdl;

    public readonly CompoundStatementParser $compound;

    public readonly UtilityParser $utility;

    public readonly ShowParser $show;

    public readonly AccountParser $accounts;

    public readonly StatementParser $statements;

    public function __construct(
        public readonly TokenStream $tokens,
    )
    {
        $this->expressions = new ExpressionParser($this);
        $this->queries = new QueryParser($this);
        $this->dataTypes = new DataTypeParser($this);
        $this->dml = new DmlParser($this);
        $this->tableDdl = new TableDdlParser($this);
        $this->tableMaintenance = new TableMaintenanceParser($this);
        $this->schemaDdl = new SchemaDdlParser($this);
        $this->compound = new CompoundStatementParser($this);
        $this->utility = new UtilityParser($this);
        $this->show = new ShowParser($this);
        $this->accounts = new AccountParser($this);
        $this->statements = new StatementParser($this);
    }

}
