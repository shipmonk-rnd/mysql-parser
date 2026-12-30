<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

/**
 * Parsers of one source text. They share the token stream and call each other.
 *
 * Each parser holds the session, thus the session and its parsers are a reference cycle. The caller must close() the session after its last use.
 * The properties are not readonly only because close() unsets them.
 *
 * @internal
 */
final class ParserSession
{

    public ExpressionParser $expressions;

    public QueryParser $queries;

    public DataTypeParser $dataTypes;

    public DmlParser $dml;

    public TableDdlParser $tableDdl;

    public TableMaintenanceParser $tableMaintenance;

    public SchemaDdlParser $schemaDdl;

    public CompoundStatementParser $compound;

    public UtilityParser $utility;

    public ShowParser $show;

    public AccountParser $accounts;

    public StatementParser $statements;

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

    /**
     * Breaks the reference cycle. PHP then frees the tokens and the parsers immediately, and not in a later run of its cycle collector.
     * The source text stays in memory as long as a node of the result, because each node refers to it.
     */
    public function close(): void
    {
        unset(
            $this->expressions,
            $this->queries,
            $this->dataTypes,
            $this->dml,
            $this->tableDdl,
            $this->tableMaintenance,
            $this->schemaDdl,
            $this->compound,
            $this->utility,
            $this->show,
            $this->accounts,
            $this->statements,
        );
    }

}
