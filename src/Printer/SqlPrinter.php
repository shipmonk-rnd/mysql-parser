<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Printer;

use LogicException;
use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddForeignKey;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterConstraint;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ChangeColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ColumnPosition;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ConvertToCharset;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropColumnDefault;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropConstraint;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropForeignKey;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropPrimaryKey;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ModifyColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\OrderBy;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\RenameColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\RenameIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\RenameTable;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetColumnDefault;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetColumnVisibility;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CheckDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnNullability;
use ShipMonk\MySqlParser\Ast\Ddl\CreateIndexStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableLikeStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\DropIndexStatement;
use ShipMonk\MySqlParser\Ast\Ddl\DropTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\ForeignKeyDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\IndexDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\IndexKind;
use ShipMonk\MySqlParser\Ast\Ddl\IndexPart;
use ShipMonk\MySqlParser\Ast\Ddl\KeyColumn;
use ShipMonk\MySqlParser\Ast\Ddl\ReferenceDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\RemovePartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\RenameTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\TableCreationStatement;
use ShipMonk\MySqlParser\Ast\Ddl\TableElement;
use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Ddl\TableOptionValueKind;
use ShipMonk\MySqlParser\Ast\Ddl\TruncateTableStatement;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\Parenthesized;
use ShipMonk\MySqlParser\Ast\Expression\PlainFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\UnaryOperation;
use ShipMonk\MySqlParser\Ast\Expression\UnaryOperator;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\ObjectName;
use ShipMonk\MySqlParser\Ast\Statement\InsertStatement;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Lexer\Keywords;
use ShipMonk\MySqlParser\Lexer\Lexer;
use ShipMonk\MySqlParser\Lexer\Token;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function array_map;
use function array_shift;
use function count;
use function implode;
use function in_array;
use function preg_match;
use function str_contains;
use function str_replace;
use function strlen;
use function strpos;
use function strtoupper;
use function strtr;
use function substr;
use function trim;

/**
 * Writes statements as formatted SQL text.
 *
 * - Table and index definition statements are written from their structure in one canonical form.
 * - Queries keep their text; each clause starts on a new line.
 * - Other statements keep their text on one line.
 *
 * A statement that contains a comment always keeps its text, thus the comment is not lost.
 *
 * The options of the parser decide how the printer writes strings and names, and how it reads the source text again.
 * The printer takes them from the parsed nodes of the statement. It throws LogicException when parsers with different options
 * created these nodes, or when it has other options itself.
 *
 * A table or index statement can be built from parts of parsed statements. The printer throws LogicException for a node
 * that it can write only from its source text when the parser did not create the node.
 *
 * @api
 */
final class SqlPrinter
{

    private const STRING_ESCAPES = [
        '\\' => '\\\\',
        "\x00" => '\0',
        "\x08" => '\b',
        "\n" => '\n',
        "\r" => '\r',
        "\t" => '\t',
        "\x1a" => '\Z',
    ];

    /**
     * Keywords that start a clause of a query on a new line
     */
    private const CLAUSE_KEYWORDS = [
        'SELECT' => true,
        'FROM' => true,
        'WHERE' => true,
        'GROUP' => true,
        'HAVING' => true,
        'WINDOW' => true,
        'ORDER' => true,
        'LIMIT' => true,
        'UNION' => true,
        'EXCEPT' => true,
        'INTERSECT' => true,
    ];

    /**
     * Keywords that start a join operator
     */
    private const JOIN_KEYWORDS = [
        'JOIN' => true,
        'INNER' => true,
        'CROSS' => true,
        'LEFT' => true,
        'RIGHT' => true,
        'NATURAL' => true,
        'STRAIGHT_JOIN' => true,
    ];

    /**
     * Keywords of a join operator after its first keyword
     */
    private const JOIN_CONTINUATION_KEYWORDS = [
        'JOIN' => true,
        'INNER' => true,
        'OUTER' => true,
        'LEFT' => true,
        'RIGHT' => true,
    ];

    /**
     * @param string             $indent  indentation of the lines inside a statement
     * @param ParserOptions|null $options options for a name, a string or a node without a parsed part. A parsed node brings its own options.
     */
    public function __construct(
        private readonly string $indent = '    ',
        private readonly ?ParserOptions $options = null,
    )
    {
    }

    /**
     * @return string the statement without a trailing semicolon
     */
    public function print(Statement $statement): string
    {
        return $this->withOptionsOf($statement)->printStatement($statement);
    }

    private function printStatement(Statement $statement): string
    {
        if ($this->hasComment($statement->getSql())) {
            return $this->formatSource($statement->getSql(), breakClauses: false);
        }

        return match (true) {
            $statement instanceof CreateTableStatement => $this->printCreateTable($statement),
            $statement instanceof CreateTableLikeStatement => $this->printTableCreationHead($statement) . ' LIKE ' . $this->printObjectName($statement->likeTable),
            $statement instanceof AlterTableStatement => $this->printAlterTable($statement),
            $statement instanceof CreateIndexStatement => $this->printCreateIndex($statement),
            $statement instanceof DropIndexStatement => $this->printDropIndex($statement),
            $statement instanceof DropTableStatement => $this->printDropTable($statement),
            $statement instanceof RenameTableStatement => $this->printRenameTable($statement),
            $statement instanceof TruncateTableStatement => 'TRUNCATE TABLE ' . $this->printObjectName($statement->table),
            $statement instanceof SelectStatement => $this->printSource($statement, breakClauses: true),
            $statement instanceof InsertStatement && $statement->query !== null => $this->printSource($statement, breakClauses: true),
            default => $this->printSource($statement, breakClauses: false),
        };
    }

    /**
     * The options stay in a new printer, thus they have no effect on the next statement.
     */
    private function withOptionsOf(Node $node): self
    {
        $options = $this->findOptions($node, $this->options);
        if ($options === null) {
            throw new LogicException('Cannot print ' . $node::class . ': the parser created no part of it. Give the printer the options: new SqlPrinter(options: $options).');
        }

        return $options === $this->options ? $this : new self($this->indent, $options);
    }

    /**
     * One parser creates all nodes below a parsed node, thus the search goes only below the nodes that no parser created.
     */
    private function findOptions(
        Node $node,
        ?ParserOptions $knownOptions,
    ): ?ParserOptions
    {
        $options = $node->getParserOptions();
        if ($options === null) {
            foreach ($node->getChildren() as $child) {
                $knownOptions = $this->findOptions($child, $knownOptions);
            }

            return $knownOptions;
        }
        if ($knownOptions === null) {
            return $options;
        }

        $differences = implode(', ', $options->getDifferences($knownOptions));
        if ($differences !== '') {
            throw new LogicException('Cannot print ' . $node::class . ': ' . ($this->options === null
                ? "parsers with different options ({$differences}) created the parts of the statement."
                : "the options of the parser and of the printer are different ({$differences}). The printer needs no options for a parsed node."));
        }

        return $knownOptions;
    }

    private function getOptions(): ParserOptions
    {
        return $this->options ?? throw new LogicException('Cannot print a name or a string without options. Give the printer the options: new SqlPrinter(options: $options).');
    }

    /**
     * Identifier, quoted with backticks when the server needs it. The printer needs options.
     */
    public function printName(string $name): string
    {
        $ignoreSpace = $this->getOptions()->ignoreSpace;
        $isPlain = preg_match('~^[\pL_][\pL\pN_$]*$~Du', $name) === 1
            && !Keywords::isReserved(strtoupper($name))
            && !Keywords::isCharsetIntroducer($name)
            // with IGNORE_SPACE, the server reads a name like `count` before ` (` as a function call
            && !($ignoreSpace && Keywords::isFunctionOnlyBeforeParenthesis(strtoupper($name)));

        return $isPlain ? $name : $this->quoteName($name);
    }

    private function quoteName(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    /**
     * String literal in single quotes. The printer needs options.
     */
    public function printString(string $value): string
    {
        $escaped = $this->getOptions()->noBackslashEscapes ? $value : strtr($value, self::STRING_ESCAPES);

        return "'" . str_replace("'", "''", $escaped) . "'";
    }

    /**
     * Name of a table, a view or a stored program, each part quoted like in printName()
     */
    public function printObjectName(ObjectName $name): string
    {
        $printer = $this->withOptionsOf($name);

        return $name->schema === null
            ? $printer->printName($name->name)
            : $printer->printName($name->schema) . '.' . $printer->printName($name->name);
    }

    /**
     * `CREATE [TEMPORARY] TABLE [IF NOT EXISTS] name`
     */
    private function printTableCreationHead(TableCreationStatement $statement): string
    {
        $result = 'CREATE ';
        if ($statement->temporary) {
            $result .= 'TEMPORARY ';
        }
        $result .= 'TABLE ';
        if ($statement->ifNotExists) {
            $result .= 'IF NOT EXISTS ';
        }

        return $result . $this->printObjectName($statement->table);
    }

    private function printCreateTable(CreateTableStatement $statement): string
    {
        $result = $this->printTableCreationHead($statement);

        if ($statement->elements !== []) {
            $elements = array_map($this->printTableElement(...), $statement->elements);
            $result .= " (\n" . $this->indent . implode(",\n" . $this->indent, $elements) . "\n)";
        }

        if ($statement->options !== []) {
            $result .= ' ' . implode(', ', array_map($this->printTableOption(...), $statement->options));
        }

        if ($statement->partitioning !== null) {
            $result .= ' ' . $this->printFragment($statement->partitioning);
        }

        if ($statement->asQuery !== null) {
            if ($statement->asQuery->duplicateHandling !== null) {
                $result .= "\n" . $statement->asQuery->duplicateHandling->value;
            }
            $result .= "\nAS " . $this->printSource($statement->asQuery->query, breakClauses: true);
        }

        return $result;
    }

    private function printTableElement(TableElement $element): string
    {
        return match (true) {
            $element instanceof ColumnDefinition => $this->printColumnDefinition($element),
            $element instanceof IndexDefinition => $this->printIndexDefinition($element),
            $element instanceof ForeignKeyDefinition => $this->printForeignKeyDefinition($element),
            $element instanceof CheckDefinition => $this->printCheckDefinition($element),
            default => throw new LogicException('Unknown table element ' . $element::class),
        };
    }

    public function printColumnDefinition(ColumnDefinition $column): string
    {
        return $this->withOptionsOf($column)->printColumn($column);
    }

    /**
     * Column definition of CHANGE COLUMN and MODIFY COLUMN
     */
    private function printChangedColumn(ColumnDefinition $column): string
    {
        if ($column->reference !== null) {
            throw new LogicException('CHANGE COLUMN and MODIFY COLUMN cannot have REFERENCES. Use AddForeignKey.');
        }

        return $this->printColumnDefinition($column);
    }

    private function printColumn(ColumnDefinition $column): string
    {
        $result = $this->printName($column->name) . ' ' . $this->printDataType($column->type);

        if ($column->collation !== null) {
            $result .= ' COLLATE ' . $this->printName($column->collation);
        }
        if ($column->generated !== null) {
            $result .= ' GENERATED ALWAYS AS (' . $this->printExpression($column->generated->expression) . ')';
            if ($column->generated->storage !== null) {
                $result .= ' ' . $column->generated->storage->value;
            }
        }

        if ($column->srid !== null) {
            $result .= ' SRID ' . $column->srid;
        }

        // AUTO_INCREMENT and SERIAL DEFAULT VALUE make the column NOT NULL, unless NULL follows
        $hasImpliedNotNull = $column->autoIncrement || $column->serialDefaultValue;
        $isNullLast = $column->nullability === ColumnNullability::Null && $hasImpliedNotNull;
        if (!$isNullLast) {
            $result .= match ($column->nullability) {
                ColumnNullability::Null => ' NULL',
                ColumnNullability::NotNull => ' NOT NULL',
                ColumnNullability::OverriddenNull => $hasImpliedNotNull ? ' NULL' : ' NULL NOT NULL',
                null => '',
            };
        }
        if ($column->notSecondary) {
            $result .= ' NOT SECONDARY';
        }
        foreach ($column->overriddenDefaults as $value) {
            $result .= $this->printColumnDefault($value);
        }
        if ($column->default !== null) {
            $result .= $this->printColumnDefault($column->default);
        }
        if ($column->serialDefaultValue) {
            $result .= ' SERIAL DEFAULT VALUE';
        }
        if ($column->visible !== null) {
            $result .= $column->visible ? ' VISIBLE' : ' INVISIBLE';
        }
        if ($column->autoIncrement) {
            $result .= ' AUTO_INCREMENT';
        }
        if ($isNullLast) {
            $result .= ' NULL';
        }
        if ($column->onUpdate !== null) {
            $result .= ' ON UPDATE ' . $this->printExpression($column->onUpdate);
        }
        if ($column->columnFormat !== null) {
            $result .= ' COLUMN_FORMAT ' . $column->columnFormat->value;
        }
        if ($column->primaryKey) {
            $result .= ' PRIMARY KEY';
        }
        if ($column->uniqueKey) {
            $result .= ' UNIQUE';
        }
        if ($column->comment !== null) {
            $result .= ' COMMENT ' . $this->printString($column->comment);
        }
        if ($column->engineAttribute !== null) {
            $result .= ' ENGINE_ATTRIBUTE ' . $this->printString($column->engineAttribute);
        }
        if ($column->secondaryEngineAttribute !== null) {
            $result .= ' SECONDARY_ENGINE_ATTRIBUTE ' . $this->printString($column->secondaryEngineAttribute);
        }
        if ($column->storage !== null) {
            $result .= ' STORAGE ' . $column->storage->value;
        }
        foreach ($column->checks as $check) {
            $result .= ' ' . $this->printCheckDefinition($check);
        }
        // the server accepts REFERENCES only after all other column attributes
        if ($column->reference !== null) {
            $result .= ' ' . $this->printReference($column->reference);
        }

        return $result;
    }

    private function printDataType(DataType $type): string
    {
        $result = $type->name;

        if ($type->parameters !== []) {
            $result .= '(' . implode(', ', $type->parameters) . ')';
        } elseif ($type->values !== []) {
            $result .= '(' . implode(', ', array_map($this->printExpression(...), $type->values)) . ')';
        }

        foreach ($type->attributes as $attribute) {
            $result .= ' ' . $attribute->value;
        }

        if ($type->charset !== null) {
            $result .= ' CHARACTER SET ' . $this->printName($type->charset);
        }

        return $result;
    }

    private function printIndexDefinition(IndexDefinition $index): string
    {
        return $this->printConstraintName($index->constraintName) . $this->printIndexHead($index) . ' ' . $this->printIndexTail($index);
    }

    /**
     * `CONSTRAINT` without a name has no effect on the server, thus the printer leaves it out
     */
    private function printConstraintName(?string $name): string
    {
        return $name === null ? '' : 'CONSTRAINT ' . $this->printName($name) . ' ';
    }

    /**
     * Kind and name of an index: `UNIQUE INDEX name`, `PRIMARY KEY`
     */
    private function printIndexHead(IndexDefinition $index): string
    {
        $result = match ($index->kind) {
            IndexKind::Index => 'INDEX',
            IndexKind::Unique => 'UNIQUE INDEX',
            IndexKind::PrimaryKey => 'PRIMARY KEY',
            IndexKind::Fulltext => 'FULLTEXT INDEX',
            IndexKind::Spatial => 'SPATIAL INDEX',
        };

        if ($index->name !== null) {
            $result .= ' ' . $this->printName($index->name);
        }

        return $result;
    }

    /**
     * Parts and options of an index: `(column, column) USING BTREE COMMENT '...'`
     */
    private function printIndexTail(IndexDefinition $index): string
    {
        $result = '(' . implode(', ', array_map($this->printIndexPart(...), $index->parts)) . ')';

        if ($index->type !== null) {
            $result .= ' USING ' . $index->type->value;
        }
        if ($index->keyBlockSize !== null) {
            $result .= ' KEY_BLOCK_SIZE ' . $index->keyBlockSize;
        }
        if ($index->parser !== null) {
            $result .= ' WITH PARSER ' . $this->printName($index->parser);
        }
        if ($index->comment !== null) {
            $result .= ' COMMENT ' . $this->printString($index->comment);
        }
        if ($index->visible !== null) {
            $result .= $index->visible ? ' VISIBLE' : ' INVISIBLE';
        }
        if ($index->engineAttribute !== null) {
            $result .= ' ENGINE_ATTRIBUTE ' . $this->printString($index->engineAttribute);
        }
        if ($index->secondaryEngineAttribute !== null) {
            $result .= ' SECONDARY_ENGINE_ATTRIBUTE ' . $this->printString($index->secondaryEngineAttribute);
        }

        return $result;
    }

    private function printIndexPart(IndexPart $part): string
    {
        if ($part->expression === null) {
            return $part->column === null
                ? throw new LogicException('Index part has neither a column nor an expression.')
                : $this->printKeyColumn(new KeyColumn($part->column, $part->length, $part->direction));
        }
        if ($part->length !== null) {
            throw new LogicException('An index part with an expression has no prefix length.');
        }

        return '(' . $this->printExpression($part->expression) . ')' . ($part->direction === null ? '' : " {$part->direction->value}");
    }

    private function printKeyColumn(KeyColumn $column): string
    {
        // the server reads a name like `count` directly before `(` as a function call
        $result = $column->prefixLength !== null && Keywords::isFunctionOnlyBeforeParenthesis(strtoupper($column->name))
            ? $this->quoteName($column->name)
            : $this->printName($column->name);

        if ($column->prefixLength !== null) {
            $result .= '(' . $column->prefixLength . ')';
        }
        if ($column->direction !== null) {
            $result .= ' ' . $column->direction->value;
        }

        return $result;
    }

    private function printForeignKeyDefinition(ForeignKeyDefinition $foreignKey): string
    {
        $result = $this->printConstraintName($foreignKey->constraintName) . 'FOREIGN KEY';
        if ($foreignKey->indexName !== null) {
            $result .= ' ' . $this->printName($foreignKey->indexName);
        }

        return $result . ' (' . implode(', ', array_map($this->printKeyColumn(...), $foreignKey->columns)) . ') ' . $this->printReference($foreignKey->reference);
    }

    private function printReference(ReferenceDefinition $reference): string
    {
        $result = 'REFERENCES ' . $this->printObjectName($reference->table);

        if ($reference->columns !== []) {
            $result .= ' (' . $this->printNames($reference->columns) . ')';
        }
        if ($reference->match !== null) {
            $result .= ' MATCH ' . $reference->match->value;
        }
        if ($reference->onDelete !== null) {
            $result .= ' ON DELETE ' . $reference->onDelete->value;
        }
        if ($reference->onUpdate !== null) {
            $result .= ' ON UPDATE ' . $reference->onUpdate->value;
        }

        return $result;
    }

    private function printCheckDefinition(CheckDefinition $check): string
    {
        $result = $this->printConstraintName($check->constraintName) . 'CHECK (' . $this->printExpression($check->expression) . ')';

        if ($check->enforced !== null) {
            $result .= ' ' . $this->printEnforcement($check->enforced);
        }

        return $result;
    }

    private function printEnforcement(bool $enforced): string
    {
        if (!$enforced && $this->getOptions()->highNotPrecedence) {
            throw new LogicException('MySQL 8.0 does not accept NOT ENFORCED with HIGH_NOT_PRECEDENCE.');
        }

        return $enforced ? 'ENFORCED' : 'NOT ENFORCED';
    }

    private function printTableOption(TableOption $option): string
    {
        return match ($option->valueKind) {
            TableOptionValueKind::None => $option->name,
            TableOptionValueKind::String => $option->name . ' ' . $this->printString($option->value),
            TableOptionValueKind::TableList => $option->name . ' (' . implode(', ', array_map($this->printObjectName(...), $option->tables)) . ')',
            TableOptionValueKind::Name => $option->name . ' ' . $this->printName($option->value),
            TableOptionValueKind::Number, TableOptionValueKind::Keyword => $option->name . ' ' . $option->value,
        };
    }

    private function printAlterTable(AlterTableStatement $statement): string
    {
        $lines = [];
        $orderBy = null;
        $hasStandaloneAction = false;
        $pendingOptions = $statement->options;
        foreach ($statement->actions as $action) {
            // the order matters: CONVERT TO CHARACTER SET and a table CHARACTER SET or COLLATE option set the same value
            while ($pendingOptions !== [] && $this->isBeforeInSource($pendingOptions[0], $action)) {
                $lines[] = $this->printTableOption(array_shift($pendingOptions));
            }
            if ($action instanceof OrderBy) {
                $orderBy = $this->printAlterAction($action);
                continue;
            }
            $hasStandaloneAction = $hasStandaloneAction || $action->isStandalone();
            $lines[] = $this->printAlterAction($action);
        }

        foreach ($pendingOptions as $option) {
            $lines[] = $this->printTableOption($option);
        }

        $modifiers = [];
        if ($statement->algorithm !== null) {
            $modifiers[] = 'ALGORITHM ' . $statement->algorithm->value;
        }
        if ($statement->lock !== null) {
            $modifiers[] = 'LOCK ' . $statement->lock->value;
        }
        if ($statement->validation !== null) {
            $modifiers[] = $statement->validation ? 'WITH VALIDATION' : 'WITHOUT VALIDATION';
        }

        // the server accepts the modifiers only before a partition or tablespace action
        $lines = $hasStandaloneAction ? [...$modifiers, ...$lines] : [...$lines, ...$modifiers];

        if ($orderBy !== null) {
            // the server reads every item after ORDER BY as a sort column, thus it must be the last item
            $lines[] = $orderBy;
        }

        $result = 'ALTER TABLE ' . $this->printObjectName($statement->table);
        if ($lines !== []) {
            $result .= "\n" . $this->indent . implode(",\n" . $this->indent, $lines);
        }

        if ($statement->partitioning instanceof RemovePartitioning) {
            $result .= "\nREMOVE PARTITIONING";
        } elseif ($statement->partitioning !== null) {
            $result .= "\n" . $this->printFragment($statement->partitioning);
        }

        return $result;
    }

    /**
     * A node that the parser did not create has no source position. Then the result is false.
     */
    private function isBeforeInSource(
        Node $node,
        Node $other,
    ): bool
    {
        return $node->getEndOffset() > 0
            && $other->getEndOffset() > 0
            && $node->getStartOffset() < $other->getStartOffset();
    }

    private function printAlterAction(AlterAction $action): string
    {
        return match (true) {
            $action instanceof AddColumn => 'ADD COLUMN ' . $this->printColumnDefinition($action->column) . $this->printPosition($action->position),
            $action instanceof AddIndex => 'ADD ' . $this->printIndexDefinition($action->index),
            $action instanceof AddForeignKey => 'ADD ' . $this->printForeignKeyDefinition($action->foreignKey),
            $action instanceof AddCheck => 'ADD ' . $this->printCheckDefinition($action->check),
            $action instanceof ChangeColumn => 'CHANGE COLUMN ' . $this->printName($action->oldName) . ' ' . $this->printChangedColumn($action->column) . $this->printPosition($action->position),
            $action instanceof ModifyColumn => 'MODIFY COLUMN ' . $this->printChangedColumn($action->column) . $this->printPosition($action->position),
            $action instanceof DropColumn => 'DROP COLUMN ' . $this->printName($action->name),
            $action instanceof DropForeignKey => 'DROP FOREIGN KEY ' . $this->printName($action->name),
            $action instanceof DropPrimaryKey => 'DROP PRIMARY KEY',
            $action instanceof DropIndex => 'DROP INDEX ' . $this->printName($action->name),
            $action instanceof DropCheck => 'DROP CHECK ' . $this->printName($action->name),
            $action instanceof DropConstraint => 'DROP CONSTRAINT ' . $this->printName($action->name),
            $action instanceof SetColumnDefault => 'ALTER COLUMN ' . $this->printName($action->name) . ' SET DEFAULT ' . $this->printColumnDefaultValue($action->value),
            $action instanceof DropColumnDefault => 'ALTER COLUMN ' . $this->printName($action->name) . ' DROP DEFAULT',
            $action instanceof SetColumnVisibility => 'ALTER COLUMN ' . $this->printName($action->name) . ($action->visible ? ' SET VISIBLE' : ' SET INVISIBLE'),
            $action instanceof AlterIndex => 'ALTER INDEX ' . $this->printName($action->name) . ($action->visible ? ' VISIBLE' : ' INVISIBLE'),
            $action instanceof AlterCheck => 'ALTER CHECK ' . $this->printName($action->name) . ' ' . $this->printEnforcement($action->enforced),
            $action instanceof AlterConstraint => 'ALTER CONSTRAINT ' . $this->printName($action->name) . ' ' . $this->printEnforcement($action->enforced),
            $action instanceof RenameTable => 'RENAME TO ' . $this->printObjectName($action->newName),
            $action instanceof RenameIndex => 'RENAME INDEX ' . $this->printName($action->oldName) . ' TO ' . $this->printName($action->newName),
            $action instanceof RenameColumn => 'RENAME COLUMN ' . $this->printName($action->oldName) . ' TO ' . $this->printName($action->newName),
            $action instanceof ConvertToCharset => 'CONVERT TO CHARACTER SET '
                . ($action->charset === null ? 'DEFAULT' : $this->printName($action->charset))
                . ($action->collation === null ? '' : ' COLLATE ' . $this->printName($action->collation)),
            default => $this->printFragment($action),
        };
    }

    private function printPosition(?ColumnPosition $position): string
    {
        if ($position === null) {
            return '';
        }

        return $position->after === null ? ' FIRST' : ' AFTER ' . $this->printName($position->after);
    }

    private function printCreateIndex(CreateIndexStatement $statement): string
    {
        if ($statement->index->kind === IndexKind::PrimaryKey) {
            throw new LogicException('CREATE INDEX cannot create a primary key.');
        }
        if ($statement->index->name === null) {
            throw new LogicException('CREATE INDEX needs an index name.');
        }

        $result = 'CREATE ' . $this->printIndexHead($statement->index)
            . ' ON ' . $this->printObjectName($statement->table)
            . ' ' . $this->printIndexTail($statement->index);

        if ($statement->algorithm !== null) {
            $result .= ' ALGORITHM ' . $statement->algorithm->value;
        }
        if ($statement->lock !== null) {
            $result .= ' LOCK ' . $statement->lock->value;
        }

        return $result;
    }

    private function printDropIndex(DropIndexStatement $statement): string
    {
        $result = 'DROP INDEX ' . $this->printName($statement->index) . ' ON ' . $this->printObjectName($statement->table);

        if ($statement->algorithm !== null) {
            $result .= ' ALGORITHM ' . $statement->algorithm->value;
        }
        if ($statement->lock !== null) {
            $result .= ' LOCK ' . $statement->lock->value;
        }

        return $result;
    }

    private function printDropTable(DropTableStatement $statement): string
    {
        $result = 'DROP ';
        if ($statement->temporary) {
            $result .= 'TEMPORARY ';
        }
        $result .= 'TABLE ';
        if ($statement->ifExists) {
            $result .= 'IF EXISTS ';
        }
        $result .= implode(', ', array_map($this->printObjectName(...), $statement->tables));

        if ($statement->behavior !== null) {
            $result .= ' ' . $statement->behavior->value;
        }

        return $result;
    }

    private function printRenameTable(RenameTableStatement $statement): string
    {
        $renames = [];
        foreach ($statement->renames as $rename) {
            $renames[] = $this->printObjectName($rename->oldName) . ' TO ' . $this->printObjectName($rename->newName);
        }

        return 'RENAME TABLE ' . implode(', ', $renames);
    }

    /**
     * @param list<string> $names
     */
    private function printNames(array $names): string
    {
        return implode(', ', array_map($this->printName(...), $names));
    }

    private function printExpression(Expression $expression): string
    {
        if ($expression instanceof Literal && $expression->type === LiteralType::String && !$this->hasCharsetIntroducer($expression)) {
            return $this->printString($expression->value);
        }

        if ($expression instanceof Literal && $expression->getSql() === '') {
            return $this->printHandBuiltLiteral($expression);
        }

        return $this->printFragment($expression);
    }

    private function printColumnDefault(Expression $value): string
    {
        return ' DEFAULT ' . ($this->isCurrentTimestamp($value) ? $this->printExpression($value) : $this->printColumnDefaultValue($value));
    }

    /**
     * The grammar of DEFAULT accepts a literal, a decimal number with a sign, or an expression in parentheses
     */
    private function printColumnDefaultValue(Expression $value): string
    {
        $needsNoParentheses = $value instanceof Literal
            || $value instanceof Parenthesized
            || ($value instanceof UnaryOperation && ($value->operator === UnaryOperator::Minus || $value->operator === UnaryOperator::Plus) && $this->isDecimalNumber($value->operand));

        return $needsNoParentheses ? $this->printExpression($value) : '(' . $this->printExpression($value) . ')';
    }

    private function isDecimalNumber(Expression $expression): bool
    {
        return $expression instanceof Literal
            && ($expression->type === LiteralType::Integer || $expression->type === LiteralType::Decimal || $expression->type === LiteralType::Float);
    }

    /**
     * NOW() and its synonyms, which a column definition accepts after DEFAULT without parentheses
     */
    private function isCurrentTimestamp(Expression $expression): bool
    {
        return $expression instanceof PlainFunctionCall
            && $expression->schema === null
            && in_array($expression->name, ['NOW', 'CURRENT_TIMESTAMP', 'LOCALTIME', 'LOCALTIMESTAMP'], true);
    }

    private function printHandBuiltLiteral(Literal $literal): string
    {
        $value = match ($literal->type) {
            LiteralType::String => $this->printString($literal->value),
            LiteralType::Date => 'DATE ' . $this->printString($literal->value),
            LiteralType::Time => 'TIME ' . $this->printString($literal->value),
            LiteralType::Timestamp => 'TIMESTAMP ' . $this->printString($literal->value),
            LiteralType::Integer,
            LiteralType::Decimal,
            LiteralType::Float,
            LiteralType::Hexadecimal,
            LiteralType::Bit,
            LiteralType::Null,
            LiteralType::Boolean => $literal->value,
        };
        if ($value === '') {
            throw new LogicException('Cannot print ' . $literal::class . ' without a value.');
        }

        return $literal->charset === null ? $value : "_{$literal->charset} {$value}";
    }

    private function hasCharsetIntroducer(Literal $literal): bool
    {
        return $literal->charset !== null;
    }

    /**
     * Source text of a node on one line
     */
    private function printFragment(Node $node): string
    {
        return $this->printSource($node, breakClauses: false);
    }

    private function printSource(
        Node $node,
        bool $breakClauses,
    ): string
    {
        $sql = $node->getSql();
        if ($sql === '') {
            throw new LogicException('Cannot print ' . $node::class . ' that the parser did not create.');
        }

        return $this->formatSource($this->completeVersionComments($sql), $breakClauses);
    }

    /**
     * A version comment can start inside a node and end after it, e.g. the expression in `CHECK (1 /*!80000 + 1 *\/)`.
     * It can also start before a node and end inside it. The missing start or end is added.
     */
    private function completeVersionComments(string $sql): string
    {
        if (!str_contains($sql, '/*!') && !str_contains($sql, '*/')) {
            return $sql;
        }

        $tokenCount = count($this->tokenize($sql, isFragment: true));

        // a comment end that closes nothing is the tokens `*` and `/`
        if (count($this->tokenize("/*! {$sql}", isFragment: true)) < $tokenCount) {
            $sql = "/*! {$sql}";
            $tokenCount -= 2;
        }

        return count($this->tokenize("{$sql} */", isFragment: true)) === $tokenCount ? "{$sql} */" : $sql;
    }

    private function hasComment(string $sql): bool
    {
        foreach ($this->getGaps($sql) as $gap) {
            if (trim($gap) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Texts between the tokens: whitespace and comments
     *
     * @return list<string> one more item than the token count: the text before each token and the text after the last one
     */
    private function getGaps(string $sql): array
    {
        $gaps = [];
        $position = 0;
        foreach ($this->tokenize($sql) as $token) {
            $gaps[] = substr($sql, $position, $token->offset - $position);
            $position = $token->offset + strlen($token->text);
        }

        return $gaps;
    }

    /**
     * @return list<Token>
     */
    private function tokenize(
        string $sql,
        bool $isFragment = false,
    ): array
    {
        try {
            return (new Lexer($this->getOptions()))->tokenize($sql, $isFragment);
        } catch (SqlSyntaxException $e) {
            throw new LogicException('Text of a parsed statement must be valid: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * Writes source text with each run of whitespace replaced by one space, or by a line break before a clause.
     * Tokens and comments keep their text.
     */
    private function formatSource(
        string $sql,
        bool $breakClauses,
    ): string
    {
        $tokens = $this->tokenize($sql);
        $tokenCount = count($tokens) - 1;
        $result = '';
        $position = 0;
        $depth = 0;
        // STRAIGHT_JOIN is also an option after SELECT, thus a join operator can start only after FROM
        $isInFromClause = false;

        for ($i = 0; $i < $tokenCount; $i++) {
            $token = $tokens[$i];
            $rawGap = substr($sql, $position, $token->offset - $position);
            $gap = trim($rawGap);
            $hadSpace = $token->offset > $position;
            $position = $token->offset + strlen($token->text);

            $separator = $hadSpace && $i > 0 ? ' ' : '';
            // the server reads a keyword after a dot as a name only when no whitespace is between them
            $isAfterDot = $i > 0 && $tokens[$i - 1]->type === TokenType::Symbol && $tokens[$i - 1]->text === '.';
            if ($breakClauses && $depth === 0 && $i > 0 && $token->type === TokenType::Word && !$isAfterDot) {
                if ($this->isClauseStart($tokens, $i)) {
                    $separator = "\n";
                    $isInFromClause = $token->upper === 'FROM';
                } elseif ($isInFromClause && $this->isJoinStart($tokens, $i)) {
                    $separator = "\n" . $this->indent;
                }
            }

            if ($gap !== '') {
                $result .= ($i > 0 ? ' ' : '') . $gap;
                $separator = $separator === '' ? ' ' : $separator;
                if ($this->endsWithLineComment($rawGap)) {
                    $separator = "\n";
                }
            }

            $result .= $separator . $token->text;

            if ($token->type === TokenType::Symbol) {
                if ($token->text === '(') {
                    $depth++;
                } elseif ($token->text === ')') {
                    $depth--;
                }
            }
        }

        $trailing = trim(substr($sql, $position));

        return $trailing === '' ? $result : $result . ' ' . $trailing;
    }

    /**
     * A `#` or `-- ` comment ends at the end of its line. Thus the next token must start on a new line.
     *
     * @param string $gap text between two tokens: whitespace, comments, and the start or the end of version comments
     */
    private function endsWithLineComment(string $gap): bool
    {
        $length = strlen($gap);
        $position = 0;
        $endsWithLineComment = false;

        while ($position < $length) {
            $char = $gap[$position];
            $twoChars = substr($gap, $position, 2);

            if (str_contains(" \n\t\r\f\v", $char)) {
                $position++;
            } elseif ($char === '#' || $twoChars === '--') {
                $lineEnd = strpos($gap, "\n", $position);
                $position = $lineEnd === false ? $length : $lineEnd + 1;
                $endsWithLineComment = true;
            } elseif ($twoChars === '/*' && substr($gap, $position + 2, 1) !== '!') {
                $commentEnd = strpos($gap, '*/', $position + 2);
                $position = $commentEnd === false ? $length : $commentEnd + 2;
                $endsWithLineComment = false;
            } else {
                $position += $twoChars === '/*' || $twoChars === '*/' ? 2 : 1;
                $endsWithLineComment = false;
            }
        }

        return $endsWithLineComment;
    }

    /**
     * @param list<Token> $tokens
     */
    private function isClauseStart(
        array $tokens,
        int $index,
    ): bool
    {
        $token = $tokens[$index];
        if (!isset(self::CLAUSE_KEYWORDS[$token->upper])) {
            return false;
        }

        $previous = $tokens[$index - 1];
        $next = $tokens[$index + 1];

        return match ($token->upper) {
            // UNION ALL SELECT keeps SELECT on the line of UNION
            'SELECT' => !($previous->type === TokenType::Word && ($previous->upper === 'UNION' || $previous->upper === 'EXCEPT' || $previous->upper === 'INTERSECT' || $previous->upper === 'ALL' || $previous->upper === 'DISTINCT')),
            'GROUP', 'ORDER' => $next->type === TokenType::Word && $next->upper === 'BY',
            default => true,
        };
    }

    /**
     * @param list<Token> $tokens
     */
    private function isJoinStart(
        array $tokens,
        int $index,
    ): bool
    {
        $token = $tokens[$index];
        if (!isset(self::JOIN_KEYWORDS[$token->upper])) {
            return false;
        }

        $previous = $tokens[$index - 1];
        if ($previous->type === TokenType::Word && (isset(self::JOIN_CONTINUATION_KEYWORDS[$previous->upper]) || $previous->upper === 'NATURAL' || $previous->upper === 'CROSS')) {
            return false;
        }

        // LEFT(...) and RIGHT(...) are functions
        $next = $tokens[$index + 1];

        return !($next->type === TokenType::Symbol && $next->text === '(');
    }

}
