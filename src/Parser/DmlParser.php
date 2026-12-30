<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Query\LimitClause;
use ShipMonk\MySqlParser\Ast\Query\NamedTable;
use ShipMonk\MySqlParser\Ast\Query\WithClause;
use ShipMonk\MySqlParser\Ast\Statement\CallStatement;
use ShipMonk\MySqlParser\Ast\Statement\ColumnAssignment;
use ShipMonk\MySqlParser\Ast\Statement\DeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\DmlOption;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\InsertAssignments;
use ShipMonk\MySqlParser\Ast\Statement\InsertQuery;
use ShipMonk\MySqlParser\Ast\Statement\InsertRowAlias;
use ShipMonk\MySqlParser\Ast\Statement\InsertSource;
use ShipMonk\MySqlParser\Ast\Statement\InsertStatement;
use ShipMonk\MySqlParser\Ast\Statement\InsertValues;
use ShipMonk\MySqlParser\Ast\Statement\MultiTableDeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\Ast\Statement\SingleTableDeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\Statement\UpdateStatement;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function count;

/**
 * Data manipulation statements: SELECT, INSERT, REPLACE, UPDATE, DELETE, CALL and DO.
 *
 * @internal
 */
final class DmlParser
{

    private readonly TokenStream $tokens;

    private bool $lastTargetHadWildcard = false;

    public function __construct(
        private readonly ParserSession $session,
    )
    {
        $this->tokens = $session->tokens;
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseSelect(): SelectStatement
    {
        $start = $this->tokens->getPosition();
        $query = $this->session->queries->parseQueryExpression(topLevel: true);

        return $this->tokens->locate(new SelectStatement($query), $start);
    }

    /**
     * Statement that starts with a WITH clause: SELECT, UPDATE or DELETE
     *
     * @throws SqlSyntaxException
     */
    public function parseWith(): Statement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $with = $this->session->queries->parseWithClause();

        if ($tokens->isKeyword('UPDATE')) {
            return $this->parseUpdate($with, $start);
        }
        if ($tokens->isKeyword('DELETE')) {
            return $this->parseDelete($with, $start);
        }

        $tokens->rewind($start);

        return $this->parseSelect();
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseInsert(): InsertStatement
    {
        $tokens = $this->tokens;
        $queries = $this->session->queries;
        $start = $tokens->getPosition();
        $isReplace = $tokens->expectAnyKeyword('INSERT', 'REPLACE') === 'REPLACE';
        $optimizerHints = $tokens->tryOptimizerHints();

        $options = [];
        $priority = $isReplace
            ? $tokens->tryAnyKeyword('LOW_PRIORITY', 'DELAYED')
            : $tokens->tryAnyKeyword('LOW_PRIORITY', 'DELAYED', 'HIGH_PRIORITY');
        if ($priority !== null) {
            $options[] = DmlOption::from($priority);
        }
        if (!$isReplace && $tokens->tryKeyword('IGNORE')) {
            $options[] = DmlOption::Ignore;
        }
        $tokens->tryKeyword('INTO');

        $table = $queries->parseTableName();
        $partitions = $tokens->tryKeyword('PARTITION') ? $queries->parseIdentifierList() : [];

        $source = $this->parseInsertSource($isReplace);

        $onDuplicateKeyUpdate = [];
        if (!$isReplace && $tokens->tryKeyword('ON')) {
            $tokens->expectKeywords('DUPLICATE', 'KEY', 'UPDATE');
            $onDuplicateKeyUpdate = $this->parseAssignments();
        }

        return $tokens->locate(new InsertStatement($isReplace, $options, $table, $partitions, $source, $onDuplicateKeyUpdate, $optimizerHints), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseInsertSource(bool $isReplace): InsertSource
    {
        $tokens = $this->tokens;
        $queries = $this->session->queries;
        $start = $tokens->getPosition();

        if ($tokens->tryKeyword('SET')) {
            $assignments = $this->parseAssignments();

            return $tokens->locate(new InsertAssignments($assignments, $isReplace ? null : $this->tryParseRowAlias()), $start);
        }

        $columns = [];
        if ($tokens->isSymbol('(') && !$this->isParenthesizedQueryStart()) {
            $tokens->next();
            if (!$tokens->isSymbol(')')) {
                do {
                    $columns[] = $this->parseColumnReference();
                } while ($tokens->trySymbol(','));
            }
            $tokens->expectSymbol(')');
        }

        if ($tokens->isAnyKeyword('VALUES', 'VALUE') && !$tokens->isKeyword('ROW', 1)) {
            $tokens->next();
            $rows = [];
            do {
                $rows[] = $queries->parseValuesRow();
            } while ($tokens->trySymbol(','));

            return $tokens->locate(new InsertValues($columns, $rows, $isReplace ? null : $this->tryParseRowAlias()), $start);
        }

        return $tokens->locate(new InsertQuery($columns, $queries->parseQueryExpression()), $start);
    }

    /**
     * `AS alias [(column, ...)]`
     *
     * @throws SqlSyntaxException
     */
    private function tryParseRowAlias(): ?InsertRowAlias
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        if (!$tokens->tryKeyword('AS')) {
            return null;
        }
        $name = $tokens->expectIdentifier('alias');
        $columns = $tokens->isSymbol('(') ? $this->session->queries->parseIdentifierList() : [];

        return $tokens->locate(new InsertRowAlias($name, $columns), $start);
    }

    /**
     * Is `(` the start of a query in parentheses and not of a column list
     */
    private function isParenthesizedQueryStart(): bool
    {
        $depth = 1;
        while ($this->tokens->isSymbol('(', $depth)) {
            $depth++;
        }

        return $this->session->queries->isQueryStart($depth);
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseUpdate(
        ?WithClause $with = null,
        ?int $start = null,
    ): UpdateStatement
    {
        $tokens = $this->tokens;
        $start ??= $tokens->getPosition();
        $tokens->expectKeyword('UPDATE');
        $optimizerHints = $tokens->tryOptimizerHints();

        $options = [];
        if ($tokens->tryKeyword('LOW_PRIORITY')) {
            $options[] = DmlOption::LowPriority;
        }
        if ($tokens->tryKeyword('IGNORE')) {
            $options[] = DmlOption::Ignore;
        }

        $tables = $this->session->queries->parseTableReferenceList();
        $tokens->expectKeyword('SET');
        $assignments = $this->parseAssignments();
        $where = $tokens->tryKeyword('WHERE') ? $this->session->expressions->parseExpression() : null;

        $orderBy = [];
        if ($tokens->tryKeyword('ORDER')) {
            $tokens->expectKeyword('BY');
            $orderBy = $this->session->queries->parseOrderList();
        }

        $limit = $tokens->isKeyword('LIMIT') ? $this->parseSimpleLimit() : null;

        return $tokens->locate(new UpdateStatement($with, $options, $tables, $assignments, $where, $orderBy, $limit, $optimizerHints), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseDelete(
        ?WithClause $with = null,
        ?int $start = null,
    ): DeleteStatement
    {
        $tokens = $this->tokens;
        $queries = $this->session->queries;
        $start ??= $tokens->getPosition();
        $tokens->expectKeyword('DELETE');
        $optimizerHints = $tokens->tryOptimizerHints();

        $options = [];
        while (true) {
            $option = $tokens->tryAnyKeyword('QUICK', 'LOW_PRIORITY', 'IGNORE');
            if ($option === null) {
                break;
            }
            $options[] = DmlOption::from($option);
        }

        if (!$tokens->tryKeyword('FROM')) {
            // DELETE t1, t2 FROM table_references
            $targets = $this->parseDeleteTargets();
            $tokens->expectKeyword('FROM');

            return $this->parseMultiTableDelete($with, $options, $targets, $optimizerHints, $start);
        }

        $tableStart = $tokens->getPosition();
        $targets = $this->parseDeleteTargets();

        if ($tokens->tryKeyword('USING')) {
            // DELETE FROM t1, t2 USING table_references
            return $this->parseMultiTableDelete($with, $options, $targets, $optimizerHints, $start);
        }

        if (count($targets) > 1 || $this->lastTargetHadWildcard) {
            throw $tokens->error('expected USING');
        }

        $alias = $queries->tryParseAlias(allowString: false);
        $partitions = $tokens->tryKeyword('PARTITION') ? $queries->parseIdentifierList() : [];
        $table = $tokens->locate(new NamedTable($targets[0], $alias, $partitions, indexHints: []), $tableStart);

        $where = $tokens->tryKeyword('WHERE') ? $this->session->expressions->parseExpression() : null;

        $orderBy = [];
        if ($tokens->tryKeyword('ORDER')) {
            $tokens->expectKeyword('BY');
            $orderBy = $queries->parseOrderList();
        }

        $limit = $tokens->isKeyword('LIMIT') ? $this->parseSimpleLimit() : null;

        return $tokens->locate(new SingleTableDeleteStatement($with, $options, $table, $where, $orderBy, $limit, $optimizerHints), $start);
    }

    /**
     * `table_references [WHERE ...]` after FROM or USING
     *
     * @param list<DmlOption>           $options
     * @param non-empty-list<TableName> $targets
     *
     * @throws SqlSyntaxException
     */
    private function parseMultiTableDelete(
        ?WithClause $with,
        array $options,
        array $targets,
        ?string $optimizerHints,
        int $start,
    ): MultiTableDeleteStatement
    {
        $tokens = $this->tokens;
        $tables = $this->session->queries->parseTableReferenceList();
        $where = $tokens->tryKeyword('WHERE') ? $this->session->expressions->parseExpression() : null;

        return $tokens->locate(new MultiTableDeleteStatement($with, $options, $targets, $tables, $where, $optimizerHints), $start);
    }

    /**
     * table_alias_ref_list: `table[.*], schema.table[.*], ...`
     *
     * @return non-empty-list<TableName>
     *
     * @throws SqlSyntaxException
     */
    private function parseDeleteTargets(): array
    {
        $tokens = $this->tokens;
        $targets = [];
        $this->lastTargetHadWildcard = false;

        do {
            [$targets[], $hasWildcard] = $this->session->queries->parseTableNameWithOptionalWildcard();
            $this->lastTargetHadWildcard = $this->lastTargetHadWildcard || $hasWildcard;
        } while ($tokens->trySymbol(','));

        return $targets;
    }

    /**
     * `LIMIT count` of UPDATE and DELETE
     *
     * @throws SqlSyntaxException
     */
    private function parseSimpleLimit(): LimitClause
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('LIMIT');
        $count = $this->session->queries->parseLimitOption();

        return $tokens->locate(new LimitClause($count, offset: null), $start);
    }

    /**
     * update_list: `column = value, ...`
     *
     * @return non-empty-list<ColumnAssignment>
     *
     * @throws SqlSyntaxException
     */
    public function parseAssignments(): array
    {
        $tokens = $this->tokens;
        $assignments = [];

        do {
            $start = $tokens->getPosition();
            $column = $this->parseColumnReference();
            if (!$tokens->trySymbol('=') && !$tokens->trySymbol(':=')) {
                throw $tokens->error("expected '='");
            }
            $value = $this->session->queries->parseExpressionOrDefault();
            $assignments[] = $tokens->locate(new ColumnAssignment($column, $value), $start);
        } while ($tokens->trySymbol(','));

        return $assignments;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseColumnReference(): Identifier
    {
        return $this->session->expressions->parseIdentifier(allowJsonOperator: false);
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseCall(): CallStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('CALL');
        $procedure = $this->session->queries->parseStoredProgramName('procedure name');

        $arguments = [];
        if ($tokens->trySymbol('(')) {
            if (!$tokens->isSymbol(')')) {
                $arguments = $this->session->expressions->parseExpressionList();
            }
            $tokens->expectSymbol(')');
        }

        return $tokens->locate(new CallStatement($procedure, $arguments), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseDo(): GenericStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('DO');

        // the same list as after SELECT, also with `*`, `t.*` and aliases
        $items = $this->session->queries->parseSelectItemList();

        return $tokens->locate(new GenericStatement(StatementKind::Do, isChecked: true, parts: $items, returnsRowset: false), $start);
    }

}
