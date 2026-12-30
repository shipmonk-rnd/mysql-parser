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

    public ExpressionParser $expressions; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

    public QueryParser $queries; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

    public DataTypeParser $dataTypes; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

    public DmlParser $dml; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

    public TableDdlParser $tableDdl; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

    public TableMaintenanceParser $tableMaintenance; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

    public SchemaDdlParser $schemaDdl; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

    public CompoundStatementParser $compound; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

    public UtilityParser $utility; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

    public ShowParser $show; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

    public AccountParser $accounts; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

    public StatementParser $statements; // @phpstan-ignore shipmonk.publicPropertyNotReadonly (see close())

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
     * Breaks the reference cycle. PHP then frees the source text and the tokens immediately, and not in a later run of its cycle collector.
     */
    public function close(): void
    {
        // @phpstan-ignore shipmonk.unsettingClassProperty (null would make each property nullable for the parsers)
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
