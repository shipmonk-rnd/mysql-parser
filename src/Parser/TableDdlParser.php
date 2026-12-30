<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use BackedEnum;
use LogicException;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddForeignKey;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddPartitions;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddPartitionsByCount;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterConstraint;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ChangeColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\CoalescePartitions;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ColumnPosition;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ConvertToCharset;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropColumnDefault;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropConstraint;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropForeignKey;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropPartitions;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropPrimaryKey;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ExchangePartition;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\KeywordAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\KeywordActionKind;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ModifyColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\OrderBy;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\PartitionAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\PartitionOperation;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\PartitionOperationKind;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\RenameColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\RenameIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\RenameTable;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ReorganizePartitions;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ReorganizePartitionsWithoutInto;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetColumnDefault;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetColumnVisibility;
use ShipMonk\MySqlParser\Ast\Ddl\AlterAlgorithm;
use ShipMonk\MySqlParser\Ast\Ddl\AlterLock;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CheckDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnFormat;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnNullability;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnStorage;
use ShipMonk\MySqlParser\Ast\Ddl\CreateIndexStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableAsQuery;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableLikeStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\DropBehavior;
use ShipMonk\MySqlParser\Ast\Ddl\DropIndexStatement;
use ShipMonk\MySqlParser\Ast\Ddl\DropTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\DuplicateHandling;
use ShipMonk\MySqlParser\Ast\Ddl\ForeignKeyDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\GeneratedColumn;
use ShipMonk\MySqlParser\Ast\Ddl\GeneratedColumnStorage;
use ShipMonk\MySqlParser\Ast\Ddl\IndexDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\IndexKind;
use ShipMonk\MySqlParser\Ast\Ddl\IndexPart;
use ShipMonk\MySqlParser\Ast\Ddl\IndexType;
use ShipMonk\MySqlParser\Ast\Ddl\KeyColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\HashPartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\KeyPartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\ListPartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitionDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitionValues;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitionValuesIn;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitionValuesLessThan;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\RangePartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\SubpartitionDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\PartitioningClause;
use ShipMonk\MySqlParser\Ast\Ddl\ReferenceAction;
use ShipMonk\MySqlParser\Ast\Ddl\ReferenceDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\ReferenceMatch;
use ShipMonk\MySqlParser\Ast\Ddl\RemovePartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\RenameTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\TableCreationStatement;
use ShipMonk\MySqlParser\Ast\Ddl\TableElement;
use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Ddl\TableOptionValueKind;
use ShipMonk\MySqlParser\Ast\Ddl\TableRename;
use ShipMonk\MySqlParser\Ast\Ddl\TruncateTableStatement;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\MaxValueKeyword;
use ShipMonk\MySqlParser\Ast\Expression\Parenthesized;
use ShipMonk\MySqlParser\Ast\Expression\Subquery;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\OrderByItem;
use ShipMonk\MySqlParser\Ast\Query\SortDirection;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function array_column;
use function array_filter;
use function array_pop;
use function array_reverse;
use function array_values;
use function assert;
use function implode;
use function preg_match;
use function strtoupper;

/**
 * Table and index definition statements: CREATE, ALTER, DROP, RENAME and TRUNCATE TABLE, CREATE and DROP INDEX.
 *
 * @internal
 */
final class TableDdlParser
{

    /**
     * From this version, a subquery in PARTITION BY is a syntax error. SUBPARTITION BY still accepts it.
     */
    private const NO_SUBQUERY_IN_PARTITIONING_VERSION_ID = 80_037;

    private const CONSTRAINT_START_KEYWORDS = [
        'KEY' => true,
        'INDEX' => true,
        'FULLTEXT' => true,
        'SPATIAL' => true,
        'CONSTRAINT' => true,
        'PRIMARY' => true,
        'UNIQUE' => true,
        'FOREIGN' => true,
        'CHECK' => true,
    ];

    /**
     * Table options with a numeric value => is a hexadecimal number allowed
     */
    private const NUMERIC_TABLE_OPTIONS = [
        'MAX_ROWS' => false,
        'MIN_ROWS' => false,
        'AVG_ROW_LENGTH' => false,
        'AUTO_INCREMENT' => false,
        'CHECKSUM' => true,
        'TABLE_CHECKSUM' => true,
        'DELAY_KEY_WRITE' => true,
        'KEY_BLOCK_SIZE' => false,
    ];

    /**
     * Table options with a string value
     */
    private const STRING_TABLE_OPTIONS = [
        'PASSWORD' => true,
        'COMMENT' => true,
        'COMPRESSION' => true,
        'ENCRYPTION' => true,
        'CONNECTION' => true,
        'ENGINE_ATTRIBUTE' => true,
        'SECONDARY_ENGINE_ATTRIBUTE' => true,
    ];

    /**
     * Table options with a number or DEFAULT as the value
     */
    private const TERNARY_TABLE_OPTIONS = [
        'PACK_KEYS' => true,
        'STATS_AUTO_RECALC' => true,
        'STATS_PERSISTENT' => true,
        'STATS_SAMPLE_PAGES' => true,
    ];

    private const TABLE_OPTION_START_KEYWORDS = [
        'ENGINE' => true,
        'SECONDARY_ENGINE' => true,
        'ROW_FORMAT' => true,
        'UNION' => true,
        'DEFAULT' => true,
        'CHARSET' => true,
        'CHAR' => true,
        'COLLATE' => true,
        'INSERT_METHOD' => true,
        'DATA' => true,
        'INDEX' => true,
        'TABLESPACE' => true,
        'STORAGE' => true,
        'START' => true,
        'AUTOEXTEND_SIZE' => true,
    ];

    private const PARTITION_ACTION_KEYWORDS = [
        'REBUILD' => true,
        'OPTIMIZE' => true,
        'ANALYZE' => true,
        'CHECK' => true,
        'REPAIR' => true,
        'COALESCE' => true,
        'TRUNCATE' => true,
        'REORGANIZE' => true,
        'EXCHANGE' => true,
    ];

    private readonly TokenStream $tokens;

    public function __construct(
        private readonly ParserSession $session,
    )
    {
        $this->tokens = $session->tokens;
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseCreateTable(): TableCreationStatement
    {
        $tokens = $this->tokens;
        $queries = $this->session->queries;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('CREATE');
        $temporary = $tokens->tryKeyword('TEMPORARY');
        $tokens->expectKeyword('TABLE');
        $ifNotExists = $this->tryIfNotExists();
        $table = $queries->parseTableName();

        $elements = [];
        $options = [];
        $partitioning = null;
        $asQuery = null;

        if ($tokens->tryKeyword('LIKE')) {
            $likeTable = $queries->parseTableName();

            return $tokens->locate(new CreateTableLikeStatement($table, $temporary, $ifNotExists, $likeTable), $start);
        }

        if ($tokens->isSymbol('(') && $tokens->isKeyword('LIKE', 1)) {
            $tokens->skip(2);
            $likeTable = $queries->parseTableName();
            $tokens->expectSymbol(')');

            return $tokens->locate(new CreateTableLikeStatement($table, $temporary, $ifNotExists, $likeTable), $start);
        }

        if ($tokens->isSymbol('(') && !$this->isParenthesizedQueryStart()) {
            $tokens->next();
            $elements = $this->parseTableElementList();
            $tokens->expectSymbol(')');
        }

        if ($this->isTableOptionStart()) {
            $options = $this->parseTableOptions(commaSeparated: true);
        }

        if ($tokens->isKeywords('PARTITION', 'BY')) {
            $partitioning = $this->parsePartitioning();
        }

        $asStart = $tokens->getPosition();
        $duplicateHandling = $tokens->tryKeywordOf(DuplicateHandling::class);
        if ($tokens->tryKeyword('AS') || $duplicateHandling !== null || $queries->isQueryStart() || $tokens->isSymbol('(')) {
            $asQuery = $tokens->locate(new CreateTableAsQuery($queries->parseQueryExpression(), $duplicateHandling), $asStart);
        }

        return $tokens->locate(
            new CreateTableStatement($table, $temporary, $ifNotExists, $elements, $options, $partitioning, $asQuery),
            $start,
        );
    }

    private function isParenthesizedQueryStart(): bool
    {
        $depth = 1;
        while ($this->tokens->isSymbol('(', $depth)) {
            $depth++;
        }

        return $this->session->queries->isQueryStart($depth);
    }

    /**
     * `IF NOT EXISTS`
     *
     * @throws SqlSyntaxException
     */
    public function tryIfNotExists(): bool
    {
        if (!$this->tokens->tryKeyword('IF')) {
            return false;
        }

        $this->tokens->expectKeywords('NOT', 'EXISTS');

        return true;
    }

    /**
     * `IF EXISTS`
     *
     * @throws SqlSyntaxException
     */
    public function tryIfExists(): bool
    {
        if (!$this->tokens->tryKeyword('IF')) {
            return false;
        }

        $this->tokens->expectKeyword('EXISTS');

        return true;
    }

    /**
     * @return non-empty-list<TableElement>
     *
     * @throws SqlSyntaxException
     */
    private function parseTableElementList(): array
    {
        $elements = [];
        do {
            $elements[] = $this->parseTableElement();
        } while ($this->tokens->trySymbol(','));

        return $elements;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseTableElement(): TableElement
    {
        $token = $this->tokens->peek();
        if ($token->type === TokenType::Word && isset(self::CONSTRAINT_START_KEYWORDS[$token->upper])) {
            return $this->parseTableConstraint();
        }

        return $this->parseColumnDefinition(referenceAllowed: true);
    }

    /**
     * table_constraint_def: index, key constraint, foreign key or check constraint
     *
     * @throws SqlSyntaxException
     */
    private function parseTableConstraint(): IndexDefinition|ForeignKeyDefinition|CheckDefinition
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        $hasConstraintKeyword = $tokens->tryKeyword('CONSTRAINT');
        $constraintName = $hasConstraintKeyword ? $tokens->tryIdentifier() : null;

        if ($tokens->tryKeyword('FOREIGN')) {
            $tokens->expectKeyword('KEY');
            $indexName = $tokens->tryIdentifier();
            $columns = [];
            $tokens->expectSymbol('(');
            do {
                $columnStart = $tokens->getPosition();
                $column = $tokens->expectIdentifier('column name');
                $length = null;
                if ($tokens->trySymbol('(')) {
                    $length = $tokens->expectUnsignedInteger('length');
                    $tokens->expectSymbol(')');
                }
                $columns[] = $tokens->locate(new KeyColumn($column, $length, $tokens->tryKeywordOf(SortDirection::class)), $columnStart);
            } while ($tokens->trySymbol(','));
            $tokens->expectSymbol(')');
            $reference = $this->parseReference();

            return $tokens->locate(new ForeignKeyDefinition($constraintName, $indexName, $columns, $reference), $start);
        }

        if ($tokens->isKeyword('CHECK')) {
            return $this->parseCheck($start, $constraintName, enforcementAllowed: true);
        }

        if ($tokens->tryKeyword('PRIMARY')) {
            $tokens->expectKeyword('KEY');

            return $this->parseIndexBody($start, IndexKind::PrimaryKey, $constraintName);
        }

        if ($tokens->tryKeyword('UNIQUE')) {
            $tokens->tryAnyKeyword('KEY', 'INDEX');

            return $this->parseIndexBody($start, IndexKind::Unique, $constraintName);
        }

        if ($hasConstraintKeyword) {
            throw $tokens->error('expected PRIMARY KEY, UNIQUE, FOREIGN KEY or CHECK');
        }

        $specialKind = $tokens->tryAnyKeyword('FULLTEXT', 'SPATIAL');
        if ($specialKind !== null) {
            $kind = $specialKind === 'FULLTEXT' ? IndexKind::Fulltext : IndexKind::Spatial;
            $tokens->tryAnyKeyword('KEY', 'INDEX');

            return $this->parseIndexBody($start, $kind, constraintName: null);
        }

        $tokens->expectAnyKeyword('KEY', 'INDEX');

        return $this->parseIndexBody($start, IndexKind::Index, constraintName: null);
    }

    /**
     * The part of an index definition after its kind keywords: `[name] [type] (parts) [options]`
     *
     * @throws SqlSyntaxException
     */
    private function parseIndexBody(
        int $start,
        IndexKind $kind,
        ?string $constraintName,
    ): IndexDefinition
    {
        $tokens = $this->tokens;
        $hasType = $kind !== IndexKind::Fulltext && $kind !== IndexKind::Spatial;
        $type = null;

        $name = null;
        if (!$tokens->isSymbol('(') && !$tokens->isKeyword('USING')) {
            $name = $tokens->expectIdentifier('index name');
        }

        if ($hasType) {
            if ($tokens->tryKeyword('USING') || ($name !== null && $tokens->tryKeyword('TYPE'))) {
                $type = $tokens->expectKeywordOf(IndexType::class);
            }
        }

        $tokens->expectSymbol('(');
        $parts = $this->parseIndexParts();
        $tokens->expectSymbol(')');

        return $this->parseIndexOptions($start, $kind, $constraintName, $name, $parts, $type);
    }

    /**
     * @return non-empty-list<IndexPart>
     *
     * @throws SqlSyntaxException
     */
    private function parseIndexParts(): array
    {
        $tokens = $this->tokens;
        $parts = [];

        do {
            $start = $tokens->getPosition();
            $column = null;
            $expression = null;
            $length = null;

            if ($tokens->trySymbol('(')) {
                $expression = $this->session->expressions->parseExpression();
                $tokens->expectSymbol(')');
            } else {
                $column = $tokens->expectIdentifier('column name');
                if ($tokens->trySymbol('(')) {
                    $length = $tokens->expectUnsignedInteger('length');
                    $tokens->expectSymbol(')');
                }
            }

            $direction = $tokens->tryKeywordOf(SortDirection::class);
            $parts[] = $tokens->locate(new IndexPart($column, $expression, $length, $direction), $start);
        } while ($tokens->trySymbol(','));

        return $parts;
    }

    /**
     * @param non-empty-list<IndexPart> $parts
     *
     * @throws SqlSyntaxException
     */
    private function parseIndexOptions(
        int $start,
        IndexKind $kind,
        ?string $constraintName,
        ?string $name,
        array $parts,
        ?IndexType $type,
    ): IndexDefinition
    {
        $tokens = $this->tokens;
        $keyBlockSize = null;
        $comment = null;
        $visible = null;
        $parser = null;
        $engineAttribute = null;
        $secondaryEngineAttribute = null;

        while (true) {
            if ($tokens->tryKeyword('KEY_BLOCK_SIZE')) {
                $tokens->trySymbol('=');
                $keyBlockSize = $this->parseNumber();
            } elseif ($tokens->tryKeyword('COMMENT')) {
                $comment = $tokens->expectString('comment');
            } elseif ($tokens->tryKeyword('VISIBLE')) {
                $visible = true;
            } elseif ($tokens->tryKeyword('INVISIBLE')) {
                $visible = false;
            } elseif ($tokens->tryKeyword('ENGINE_ATTRIBUTE')) {
                $tokens->trySymbol('=');
                $engineAttribute = $tokens->expectString();
            } elseif ($tokens->tryKeyword('SECONDARY_ENGINE_ATTRIBUTE')) {
                $tokens->trySymbol('=');
                $secondaryEngineAttribute = $tokens->expectString();
            } elseif ($kind === IndexKind::Fulltext && $tokens->tryKeyword('WITH')) {
                $tokens->expectKeyword('PARSER');
                $parser = $tokens->expectIdentifier('parser name');
            } elseif ($kind !== IndexKind::Fulltext && $kind !== IndexKind::Spatial && $tokens->tryAnyKeyword('USING', 'TYPE') !== null) {
                $type = $tokens->expectKeywordOf(IndexType::class);
            } else {
                break;
            }
        }

        return $tokens->locate(
            new IndexDefinition(
                $kind,
                $constraintName,
                $name,
                $parts,
                $type,
                $keyBlockSize,
                $comment,
                $visible,
                $parser,
                $engineAttribute,
                $secondaryEngineAttribute,
            ),
            $start,
        );
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseCheck(
        int $start,
        ?string $constraintName,
        bool $enforcementAllowed,
    ): CheckDefinition
    {
        $tokens = $this->tokens;
        $tokens->expectKeyword('CHECK');
        $tokens->expectSymbol('(');
        $expression = $this->session->expressions->parseExpression();
        $tokens->expectSymbol(')');

        $enforced = $enforcementAllowed ? $this->tryEnforcement() : null;

        return $tokens->locate(new CheckDefinition($constraintName, $expression, $enforced), $start);
    }

    /**
     * `[NOT] ENFORCED`
     */
    private function tryEnforcement(): ?bool
    {
        if ($this->tokens->tryKeyword('ENFORCED')) {
            return true;
        }
        // the server grammar does not accept the NOT of HIGH_NOT_PRECEDENCE here
        if (!$this->tokens->options->highNotPrecedence && $this->tokens->tryKeywords('NOT', 'ENFORCED')) {
            return false;
        }

        return null;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseReference(): ReferenceDefinition
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('REFERENCES');
        $table = $this->session->queries->parseTableName();
        $columns = $tokens->isSymbol('(') ? $this->session->queries->parseIdentifierList() : [];

        $match = null;
        if ($tokens->tryKeyword('MATCH')) {
            $match = $tokens->expectKeywordOf(ReferenceMatch::class);
        }

        $onDelete = null;
        $onUpdate = null;
        while ($tokens->isKeyword('ON') && ($tokens->isKeyword('DELETE', 1) || $tokens->isKeyword('UPDATE', 1))) {
            $isDelete = $tokens->isKeyword('DELETE', 1);
            if (($isDelete && $onDelete !== null) || (!$isDelete && $onUpdate !== null)) {
                break;
            }
            $tokens->skip(2);

            if ($tokens->tryKeyword('SET')) {
                $action = $tokens->expectAnyKeyword('NULL', 'DEFAULT') === 'NULL' ? ReferenceAction::SetNull : ReferenceAction::SetDefault;
            } elseif ($tokens->tryKeyword('NO')) {
                $tokens->expectKeyword('ACTION');
                $action = ReferenceAction::NoAction;
            } else {
                $action = ReferenceAction::from($tokens->expectAnyKeyword('RESTRICT', 'CASCADE'));
            }

            if ($isDelete) {
                $onDelete = $action;
            } else {
                $onUpdate = $action;
            }
        }

        return $tokens->locate(new ReferenceDefinition($table, $columns, $match, $onDelete, $onUpdate), $start);
    }

    /**
     * column_def: `name type [attributes] [REFERENCES ...]`
     *
     * @param bool $referenceAllowed CHANGE COLUMN and MODIFY COLUMN have no REFERENCES clause
     *
     * @throws SqlSyntaxException
     */
    private function parseColumnDefinition(bool $referenceAllowed): ColumnDefinition
    {
        $tokens = $this->tokens;
        $expressions = $this->session->expressions;
        $dataTypes = $this->session->dataTypes;
        $start = $tokens->getPosition();

        $name = $tokens->expectIdentifier('column name');
        $type = $dataTypes->parseDataType();

        $nullability = null;
        $defaults = [];
        $onUpdate = null;
        $autoIncrement = false;
        $serialDefaultValue = false;
        $primaryKey = false;
        $uniqueKey = false;
        $comment = null;
        $collation = null;
        $columnFormat = null;
        $storage = null;
        $srid = null;
        $visible = null;
        $notSecondary = false;
        $engineAttribute = null;
        $secondaryEngineAttribute = null;
        $generated = null;
        $checks = [];

        // type [COLLATE name] [GENERATED ALWAYS] AS (expression) [VIRTUAL | STORED]
        $generatedAhead = $tokens->isKeyword('COLLATE') ? 2 : 0;
        if ($tokens->isKeyword('AS', $generatedAhead) || $tokens->isKeyword('GENERATED', $generatedAhead)) {
            if ($tokens->tryKeyword('COLLATE')) {
                $collation = $dataTypes->parseCollationName();
            }
            $generatedStart = $tokens->getPosition();
            if ($tokens->tryKeyword('GENERATED')) {
                $tokens->expectKeyword('ALWAYS');
            }
            $tokens->expectKeyword('AS');
            $tokens->expectSymbol('(');
            $expression = $expressions->parseExpression();
            $tokens->expectSymbol(')');
            $generated = $tokens->locate(new GeneratedColumn($expression, $tokens->tryKeywordOf(GeneratedColumnStorage::class)), $generatedStart);
        }

        $lastWasCheck = false;
        while (true) {
            $token = $tokens->peek();
            if ($token->type !== TokenType::Word) {
                break;
            }
            $wasCheck = $lastWasCheck;
            $lastWasCheck = false;

            // The opcache optimizer frees a temporary switch subject twice when the last case leaves the loop.
            $keyword = $token->upper;

            switch ($keyword) {
                case 'NULL':
                    $tokens->next();
                    $nullability = ColumnNullability::Null;
                    continue 2;

                case 'NOT':
                    if ($tokens->isKeyword('NULL', 1)) {
                        $tokens->skip(2);
                        $nullability = $nullability === null || $nullability === ColumnNullability::NotNull ? ColumnNullability::NotNull : ColumnNullability::OverriddenNull;
                        continue 2;
                    }
                    if ($tokens->isKeyword('SECONDARY', 1)) {
                        $tokens->skip(2);
                        $notSecondary = true;
                        continue 2;
                    }
                    if ($wasCheck && !$tokens->options->highNotPrecedence && $tokens->isKeyword('ENFORCED', 1)) {
                        $tokens->skip(2);
                        $checks[] = $this->withEnforcement(array_pop($checks), enforced: false);
                        // the server accepts more enforcement clauses after a check; the last one wins
                        $lastWasCheck = true;
                        continue 2;
                    }
                    break 2;

                case 'ENFORCED':
                    if (!$wasCheck) {
                        break 2;
                    }
                    $tokens->next();
                    $checks[] = $this->withEnforcement(array_pop($checks), enforced: true);
                    $lastWasCheck = true;
                    continue 2;

                case 'DEFAULT':
                    $tokens->next();
                    $defaults[] = $this->parseDefaultValue();
                    continue 2;

                case 'ON':
                    if (!$tokens->isKeyword('UPDATE', 1)) {
                        break 2;
                    }
                    $tokens->skip(2);
                    $onUpdate = $expressions->parseNow();
                    continue 2;

                case 'AUTO_INCREMENT':
                    $tokens->next();
                    $autoIncrement = true;
                    $nullability = $nullability === ColumnNullability::Null ? ColumnNullability::OverriddenNull : $nullability;
                    continue 2;

                case 'SERIAL':
                    $tokens->next();
                    $tokens->expectKeywords('DEFAULT', 'VALUE');
                    $serialDefaultValue = true;
                    $nullability = $nullability === ColumnNullability::Null ? ColumnNullability::OverriddenNull : $nullability;
                    continue 2;

                case 'PRIMARY':
                    $tokens->next();
                    $tokens->expectKeyword('KEY');
                    $primaryKey = true;
                    continue 2;

                case 'KEY':
                    $tokens->next();
                    $primaryKey = true;
                    continue 2;

                case 'UNIQUE':
                    $tokens->next();
                    $tokens->tryKeyword('KEY');
                    $uniqueKey = true;
                    continue 2;

                case 'COMMENT':
                    $tokens->next();
                    $comment = $tokens->expectString('comment');
                    continue 2;

                case 'COLLATE':
                    if ($collation !== null) {
                        throw $tokens->error('a column has only one COLLATE clause');
                    }
                    $tokens->next();
                    $collation = $dataTypes->parseCollationName();
                    continue 2;

                case 'COLUMN_FORMAT':
                    $tokens->next();
                    $columnFormat = $tokens->expectKeywordOf(ColumnFormat::class);
                    continue 2;

                case 'STORAGE':
                    $tokens->next();
                    $storage = $tokens->expectKeywordOf(ColumnStorage::class);
                    continue 2;

                case 'SRID':
                    $tokens->next();
                    $srid = $this->parseInteger();
                    continue 2;

                case 'CONSTRAINT':
                case 'CHECK':
                    $checkStart = $tokens->getPosition();
                    $constraintName = $tokens->tryKeyword('CONSTRAINT') ? $tokens->tryIdentifier() : null;
                    $checks[] = $this->parseCheck($checkStart, $constraintName, enforcementAllowed: false);
                    $lastWasCheck = true;
                    continue 2;

                case 'ENGINE_ATTRIBUTE':
                    $tokens->next();
                    $tokens->trySymbol('=');
                    $engineAttribute = $tokens->expectString();
                    continue 2;

                case 'SECONDARY_ENGINE_ATTRIBUTE':
                    $tokens->next();
                    $tokens->trySymbol('=');
                    $secondaryEngineAttribute = $tokens->expectString();
                    continue 2;

                case 'VISIBLE':
                    $tokens->next();
                    $visible = true;
                    continue 2;

                case 'INVISIBLE':
                    $tokens->next();
                    $visible = false;
                    continue 2;

                default:
                    break 2;
            }
        }

        $reference = $referenceAllowed && $tokens->isKeyword('REFERENCES') ? $this->parseReference() : null;

        $default = $this->findEffectiveDefault($defaults);

        return $tokens->locate(
            new ColumnDefinition(
                $name,
                $type,
                $nullability,
                $default,
                array_values(array_filter($defaults, static fn (Expression $value): bool => $value !== $default)),
                $onUpdate,
                $autoIncrement,
                $serialDefaultValue,
                $primaryKey,
                $uniqueKey,
                $comment,
                $collation,
                $columnFormat,
                $storage,
                $srid,
                $visible,
                $notSecondary,
                $engineAttribute,
                $secondaryEngineAttribute,
                $generated,
                $checks,
                $reference,
            ),
            $start,
        );
    }

    /**
     * The last value wins, but DEFAULT NULL does not override an expression
     *
     * @param list<Expression> $defaults
     */
    private function findEffectiveDefault(array $defaults): ?Expression
    {
        $last = array_pop($defaults);
        if (!$last instanceof Literal || $last->type !== LiteralType::Null) {
            return $last;
        }

        foreach (array_reverse($defaults) as $value) {
            if ($value instanceof Parenthesized) {
                return $value;
            }
        }

        return $last;
    }

    private function withEnforcement(
        ?CheckDefinition $check,
        bool $enforced,
    ): CheckDefinition
    {
        assert($check !== null);
        $result = new CheckDefinition($check->constraintName, $check->expression, $enforced);
        $this->tokens->locateFromOffset($result, $check->getStartOffset());

        return $result;
    }

    /**
     * Value after DEFAULT in a column definition: literal, NULL, NOW() form or `(expression)`
     *
     * @throws SqlSyntaxException
     */
    private function parseDefaultValue(): Expression
    {
        $tokens = $this->tokens;
        $expressions = $this->session->expressions;
        $start = $tokens->getPosition();

        if ($tokens->trySymbol('(')) {
            $expression = $expressions->parseExpression();
            $tokens->expectSymbol(')');

            return $tokens->locate(new Parenthesized($expression), $start);
        }

        if ($expressions->isNow()) {
            return $expressions->parseNow();
        }

        return $expressions->parseSignedLiteralOrNull();
    }

    /**
     * Integer, decimal, float or hexadecimal number: `10`, `1.5`, `1e3`, `0x0A` or `X'0A'`
     *
     * @throws SqlSyntaxException
     */
    public function parseNumber(): string
    {
        $token = $this->tokens->peek();
        if (
            $token->type !== TokenType::Integer
            && $token->type !== TokenType::Decimal
            && $token->type !== TokenType::Float
            && $token->type !== TokenType::HexLiteral
        ) {
            throw $this->tokens->error('expected number');
        }
        $this->tokens->next();

        return $token->text;
    }

    /**
     * Integer or hexadecimal number: `10`, `0x0A` or `X'0A'`
     *
     * @throws SqlSyntaxException
     */
    private function parseInteger(): string
    {
        $token = $this->tokens->peek();
        if ($token->type !== TokenType::Integer && $token->type !== TokenType::HexLiteral) {
            throw $this->tokens->error('expected integer');
        }
        $this->tokens->next();

        return $token->text;
    }

    private function isTableOptionStart(): bool
    {
        $token = $this->tokens->peek();
        if ($token->type !== TokenType::Word) {
            return false;
        }
        $upper = $token->upper;

        if (isset(self::NUMERIC_TABLE_OPTIONS[$upper]) || isset(self::STRING_TABLE_OPTIONS[$upper]) || isset(self::TERNARY_TABLE_OPTIONS[$upper])) {
            return true;
        }
        if (!isset(self::TABLE_OPTION_START_KEYWORDS[$upper])) {
            return false;
        }

        return match ($upper) {
            'DEFAULT' => $this->tokens->isKeyword('CHARSET', 1)
                || $this->tokens->isKeyword('COLLATE', 1)
                || ($this->tokens->isKeyword('CHAR', 1) && $this->tokens->isKeyword('SET', 2)),
            'CHAR' => $this->tokens->isKeyword('SET', 1),
            'DATA', 'INDEX' => $this->tokens->isKeyword('DIRECTORY', 1),
            'STORAGE' => $this->tokens->isKeyword('DISK', 1) || $this->tokens->isKeyword('MEMORY', 1),
            'START' => $this->tokens->isKeyword('TRANSACTION', 1),
            default => true,
        };
    }

    /**
     * @param bool $commaSeparated CREATE TABLE accepts a comma between options, ALTER TABLE uses the comma to separate actions
     * @return non-empty-list<TableOption>
     *
     * @throws SqlSyntaxException
     */
    private function parseTableOptions(bool $commaSeparated): array
    {
        $tokens = $this->tokens;
        $options = [$this->parseTableOption()];

        while (true) {
            if ($commaSeparated && $tokens->isSymbol(',')) {
                $tokens->next();
                $options[] = $this->parseTableOption();
                continue;
            }
            if (!$this->isTableOptionStart()) {
                return $options;
            }
            $options[] = $this->parseTableOption();
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseTableOption(): TableOption
    {
        $tokens = $this->tokens;
        $dataTypes = $this->session->dataTypes;
        $start = $tokens->getPosition();

        if (!$this->isTableOptionStart()) {
            throw $tokens->error('expected table option');
        }

        $name = $tokens->next()->upper;

        if (isset(self::NUMERIC_TABLE_OPTIONS[$name])) {
            $tokens->trySymbol('=');
            if (!self::NUMERIC_TABLE_OPTIONS[$name] && $tokens->isType(TokenType::HexLiteral)) {
                throw $tokens->error('expected number');
            }

            return $tokens->locate(new TableOption($name, $this->parseNumber(), TableOptionValueKind::Number, []), $start);
        }

        if (isset(self::STRING_TABLE_OPTIONS[$name])) {
            $tokens->trySymbol('=');

            return $tokens->locate(new TableOption($name, $tokens->expectString(), TableOptionValueKind::String, []), $start);
        }

        if (isset(self::TERNARY_TABLE_OPTIONS[$name])) {
            $tokens->trySymbol('=');
            if ($tokens->tryKeyword('DEFAULT')) {
                return $tokens->locate(new TableOption($name, 'DEFAULT', TableOptionValueKind::Keyword, []), $start);
            }

            return $tokens->locate(new TableOption($name, $this->parseNumber(), TableOptionValueKind::Number, []), $start);
        }

        switch ($name) {
            case 'ENGINE':
                $tokens->trySymbol('=');
                $value = $this->parseNameOrString('engine name');

                return $tokens->locate(new TableOption($name, $value[0], $value[1], []), $start);

            case 'SECONDARY_ENGINE':
                $tokens->trySymbol('=');
                if ($tokens->tryKeyword('NULL')) {
                    return $tokens->locate(new TableOption($name, 'NULL', TableOptionValueKind::Keyword, []), $start);
                }
                $value = $this->parseNameOrString('engine name');

                return $tokens->locate(new TableOption($name, $value[0], $value[1], []), $start);

            case 'ROW_FORMAT':
                $tokens->trySymbol('=');
                $format = $tokens->expectAnyKeyword('DEFAULT', 'FIXED', 'DYNAMIC', 'COMPRESSED', 'REDUNDANT', 'COMPACT');

                return $tokens->locate(new TableOption($name, $format, TableOptionValueKind::Keyword, []), $start);

            case 'INSERT_METHOD':
                $tokens->trySymbol('=');
                $method = $tokens->expectAnyKeyword('NO', 'FIRST', 'LAST');

                return $tokens->locate(new TableOption($name, $method, TableOptionValueKind::Keyword, []), $start);

            case 'UNION':
                $tokens->trySymbol('=');
                $tokens->expectSymbol('(');
                $tables = [];
                if (!$tokens->isSymbol(')')) {
                    do {
                        $tables[] = $this->session->queries->parseTableName();
                    } while ($tokens->trySymbol(','));
                }
                $tokens->expectSymbol(')');

                return $tokens->locate(new TableOption($name, '', TableOptionValueKind::TableList, $tables), $start);

            case 'DEFAULT':
            case 'CHARSET':
            case 'CHAR':
            case 'COLLATE':
                $tokens->rewind($start);
                $tokens->tryKeyword('DEFAULT');
                if ($tokens->tryKeyword('COLLATE')) {
                    $tokens->trySymbol('=');

                    return $tokens->locate(new TableOption(TableOption::COLLATE, $dataTypes->parseCollationName(), TableOptionValueKind::Name, []), $start);
                }
                $dataTypes->tryCharacterSetKeyword();
                $tokens->trySymbol('=');

                return $tokens->locate(new TableOption(TableOption::CHARACTER_SET, $dataTypes->parseCharsetName(), TableOptionValueKind::Name, []), $start);

            case 'DATA':
            case 'INDEX':
                $tokens->expectKeyword('DIRECTORY');
                $tokens->trySymbol('=');

                return $tokens->locate(new TableOption("{$name} DIRECTORY", $tokens->expectString(), TableOptionValueKind::String, []), $start);

            case 'TABLESPACE':
                $tokens->trySymbol('=');

                return $tokens->locate(new TableOption($name, $tokens->expectIdentifier('tablespace name'), TableOptionValueKind::Name, []), $start);

            case 'STORAGE':
                $media = $tokens->expectAnyKeyword('DISK', 'MEMORY');

                return $tokens->locate(new TableOption($name, $media, TableOptionValueKind::Keyword, []), $start);

            case 'START':
                $tokens->expectKeyword('TRANSACTION');

                return $tokens->locate(new TableOption('START TRANSACTION', '', TableOptionValueKind::None, []), $start);

            case 'AUTOEXTEND_SIZE':
                $tokens->trySymbol('=');
                $position = $tokens->getPosition();
                $size = $tokens->tryIdentifier();
                if ($size === null) {
                    return $tokens->locate(new TableOption($name, $this->parseInteger(), TableOptionValueKind::Number, []), $start);
                }
                // the server also reads a size without digits as zero, and spaces and a sign before the digits in a quoted name
                if (preg_match('~^(?:[ \t]*(?:\+?\d+|-0+))?[KMG]$~Di', $size) !== 1) {
                    $tokens->rewind($position);
                    throw $tokens->error('expected size, a number or a number with K, M or G');
                }
                $kind = preg_match('~^\d*[KMG]$~Di', $size) === 1 ? TableOptionValueKind::Number : TableOptionValueKind::Name;

                return $tokens->locate(new TableOption($name, $size, $kind, []), $start);

            default:
                throw new LogicException("Unknown table option {$name}");
        }
    }

    /**
     * ident_or_text
     *
     * @return array{string, TableOptionValueKind}
     *
     * @throws SqlSyntaxException
     */
    private function parseNameOrString(string $what): array
    {
        $token = $this->tokens->peek();
        if ($token->type === TokenType::String) {
            $this->tokens->next();

            return [$this->tokens->stringValue($token), TableOptionValueKind::String];
        }

        return [$this->tokens->expectIdentifier($what), TableOptionValueKind::Name];
    }

    /**
     * partition_clause: `PARTITION BY ... [PARTITIONS n] [SUBPARTITION BY ...] [(partition definitions)]`
     *
     * @throws SqlSyntaxException
     */
    private function parsePartitioning(): PartitioningClause
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeywords('PARTITION', 'BY');

        $method = $this->tryParseHashOrKeyPartitioning(emptyColumnsAllowed: true) ?? $this->parseRangeOrListPartitioning();
        if ($tokens->options->getServerVersionId() >= self::NO_SUBQUERY_IN_PARTITIONING_VERSION_ID) {
            $this->checkNoSubquery($method);
        }
        $partitionCount = $tokens->tryKeyword('PARTITIONS') ? $this->parseInteger() : null;

        $subpartitionMethod = null;
        $subpartitionCount = null;
        if ($tokens->tryKeyword('SUBPARTITION')) {
            $tokens->expectKeyword('BY');
            $subpartitionMethod = $this->tryParseHashOrKeyPartitioning(emptyColumnsAllowed: false);
            if ($subpartitionMethod === null) {
                throw $tokens->error('expected KEY');
            }
            $subpartitionCount = $tokens->tryKeyword('SUBPARTITIONS') ? $this->parseInteger() : null;
        }

        $definitions = $tokens->isSymbol('(') ? $this->parsePartitionDefinitions() : [];

        return $tokens->locate(new PartitioningClause($method, $partitionCount, $subpartitionMethod, $subpartitionCount, $definitions), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function checkNoSubquery(Node $node): void
    {
        $subquery = $node->find(Subquery::class)[0] ?? null;
        if ($subquery !== null) {
            throw SqlSyntaxException::create('a partitioning expression has no subquery', $this->tokens->source->text, $subquery->getStartOffset());
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    private function tryParseHashOrKeyPartitioning(bool $emptyColumnsAllowed): HashPartitioning|KeyPartitioning|null
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $linear = $tokens->tryKeyword('LINEAR');

        if ($tokens->tryKeyword('HASH')) {
            return $tokens->locate(new HashPartitioning($this->parsePartitioningExpression(), $linear), $start);
        }

        if ($tokens->tryKeyword('KEY')) {
            $algorithm = null;
            if ($tokens->tryKeyword('ALGORITHM')) {
                $tokens->expectSymbol('=');
                $algorithm = $this->parseInteger();
            }
            $tokens->expectSymbol('(');
            $columns = $emptyColumnsAllowed && $tokens->isSymbol(')') ? [] : $this->parseNameList();
            $tokens->expectSymbol(')');

            return $tokens->locate(new KeyPartitioning($columns, $algorithm, $linear), $start);
        }

        if ($linear) {
            throw $tokens->error($emptyColumnsAllowed ? 'expected partitioning type' : 'expected KEY');
        }

        return null;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseRangeOrListPartitioning(): RangePartitioning|ListPartitioning
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $type = $tokens->tryAnyKeyword('RANGE', 'LIST');
        if ($type === null) {
            throw $tokens->error('expected partitioning type');
        }

        if ($tokens->tryKeyword('COLUMNS')) {
            $tokens->expectSymbol('(');
            $by = $this->parseNameList();
            $tokens->expectSymbol(')');
        } else {
            $by = $this->parsePartitioningExpression();
        }

        return $tokens->locate($type === 'RANGE' ? new RangePartitioning($by) : new ListPartitioning($by), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parsePartitioningExpression(): Expression
    {
        $this->tokens->expectSymbol('(');
        $expression = $this->session->expressions->parseBitExpression();
        $this->tokens->expectSymbol(')');

        return $expression;
    }

    /**
     * @return non-empty-list<string>
     *
     * @throws SqlSyntaxException
     */
    private function parseNameList(): array
    {
        $names = [];
        do {
            $names[] = $this->tokens->expectIdentifier();
        } while ($this->tokens->trySymbol(','));

        return $names;
    }

    /**
     * `(PARTITION name [VALUES ...] [options] [(subpartitions)], ...)`
     *
     * @return non-empty-list<PartitionDefinition>
     *
     * @throws SqlSyntaxException
     */
    private function parsePartitionDefinitions(): array
    {
        $tokens = $this->tokens;
        $tokens->expectSymbol('(');
        $definitions = [];

        do {
            $start = $tokens->getPosition();
            $tokens->expectKeyword('PARTITION');
            $name = $tokens->expectIdentifier('partition name');
            $values = $tokens->isKeyword('VALUES') ? $this->parsePartitionValues() : null;
            $options = $this->parsePartitionOptions();

            $subpartitions = [];
            if ($tokens->trySymbol('(')) {
                do {
                    $subpartitionStart = $tokens->getPosition();
                    $tokens->expectKeyword('SUBPARTITION');
                    $subpartitionName = $tokens->expectIdentifierOrString('subpartition name');
                    $subpartitions[] = $tokens->locate(new SubpartitionDefinition($subpartitionName, $this->parsePartitionOptions()), $subpartitionStart);
                } while ($tokens->trySymbol(','));
                $tokens->expectSymbol(')');
            }

            $definitions[] = $tokens->locate(new PartitionDefinition($name, $values, $options, $subpartitions), $start);
        } while ($tokens->trySymbol(','));

        $tokens->expectSymbol(')');

        return $definitions;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parsePartitionValues(): PartitionValues
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('VALUES');

        if ($tokens->tryKeyword('LESS')) {
            $tokens->expectKeyword('THAN');
            $maxValue = $this->tryParseMaxValue();

            return $tokens->locate(new PartitionValuesLessThan($maxValue === null ? $this->parsePartitionValueList() : [$maxValue]), $start);
        }

        $tokens->expectKeyword('IN');
        $rows = [];
        if ($tokens->isSymbol('(') && $tokens->isSymbol('(', 1)) {
            // ((a, b), (c, d)) for LIST COLUMNS with several columns
            $tokens->next();
            do {
                $rows[] = $this->parsePartitionValueList();
            } while ($tokens->trySymbol(','));
            $tokens->expectSymbol(')');
        } else {
            foreach ($this->parsePartitionValueList() as $value) {
                $rows[] = [$value];
            }
        }

        return $tokens->locate(new PartitionValuesIn($rows), $start);
    }

    /**
     * `(value, value, ...)` where a value is MAXVALUE or an expression
     *
     * @return non-empty-list<Expression>
     *
     * @throws SqlSyntaxException
     */
    private function parsePartitionValueList(): array
    {
        $tokens = $this->tokens;
        $tokens->expectSymbol('(');
        $values = [];
        do {
            $values[] = $this->tryParseMaxValue() ?? $this->session->expressions->parseBitExpression();
        } while ($tokens->trySymbol(','));
        $tokens->expectSymbol(')');

        return $values;
    }

    private function tryParseMaxValue(): ?MaxValueKeyword
    {
        $start = $this->tokens->getPosition();

        return $this->tokens->tryKeyword('MAXVALUE') ? $this->tokens->locate(new MaxValueKeyword(), $start) : null;
    }

    /**
     * @return list<TableOption>
     *
     * @throws SqlSyntaxException
     */
    private function parsePartitionOptions(): array
    {
        $tokens = $this->tokens;
        $options = [];

        while (true) {
            $start = $tokens->getPosition();

            if ($tokens->tryKeyword('TABLESPACE')) {
                $tokens->trySymbol('=');
                $option = new TableOption('TABLESPACE', $tokens->expectIdentifier('tablespace name'), TableOptionValueKind::Name, []);
            } elseif ($tokens->isKeyword('ENGINE') || $tokens->isKeywords('STORAGE', 'ENGINE')) {
                $tokens->tryKeyword('STORAGE');
                $tokens->next();
                $tokens->trySymbol('=');
                [$engine, $valueKind] = $this->parseNameOrString('engine name');
                $option = new TableOption(TableOption::ENGINE, $engine, $valueKind, []);
            } elseif ($tokens->isAnyKeyword('NODEGROUP', 'MAX_ROWS', 'MIN_ROWS')) {
                $name = $tokens->next()->upper;
                $tokens->trySymbol('=');
                $option = new TableOption($name, $this->parseInteger(), TableOptionValueKind::Number, []);
            } elseif ($tokens->isAnyKeyword('DATA', 'INDEX') && $tokens->isKeyword('DIRECTORY', 1)) {
                $name = $tokens->next()->upper . ' DIRECTORY';
                $tokens->next();
                $tokens->trySymbol('=');
                $option = new TableOption($name, $tokens->expectString('directory'), TableOptionValueKind::String, []);
            } elseif ($tokens->tryKeyword('COMMENT')) {
                $tokens->trySymbol('=');
                $option = new TableOption(TableOption::COMMENT, $tokens->expectString('comment'), TableOptionValueKind::String, []);
            } else {
                return $options;
            }

            $options[] = $tokens->locate($option, $start);
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseAlterTable(): AlterTableStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeywords('ALTER', 'TABLE');
        $table = $this->session->queries->parseTableName();

        $actions = [];
        $options = [];
        $algorithm = null;
        $lock = null;
        $validation = null;
        $partitioning = null;
        $hasStandaloneAction = false;
        $hasListItem = false;

        $isListEnd = static fn (): bool => $tokens->isEnd() || $tokens->isSymbol(';') || $tokens->isKeywords('PARTITION', 'BY') || $tokens->isKeywords('REMOVE', 'PARTITIONING');

        if (!$isListEnd()) {
            do {
                if ($hasStandaloneAction) {
                    throw $tokens->error('unexpected action after a standalone action');
                }

                if ($tokens->isKeyword('ALGORITHM')) {
                    $tokens->next();
                    $tokens->trySymbol('=');
                    $algorithm = $this->parseIdentifierOf(AlterAlgorithm::class);
                    continue;
                }

                if ($tokens->isKeyword('LOCK')) {
                    $tokens->next();
                    $tokens->trySymbol('=');
                    $lock = $this->parseIdentifierOf(AlterLock::class);
                    continue;
                }

                if ($tokens->isAnyKeyword('WITH', 'WITHOUT') && $tokens->isKeyword('VALIDATION', 1)) {
                    $validation = $tokens->next()->upper === 'WITH';
                    $tokens->next();
                    continue;
                }

                if ($this->isTableOptionStart()) {
                    foreach ($this->parseTableOptions(commaSeparated: false) as $option) {
                        $options[] = $option;
                    }
                    $hasListItem = true;
                    continue;
                }

                if ($this->isAddListStart()) {
                    foreach ($this->parseAddList() as $action) {
                        $actions[] = $action;
                    }
                    $hasListItem = true;
                    continue;
                }

                $action = $this->parseAlterAction();
                if ($action->isStandalone()) {
                    if ($hasListItem) {
                        throw $tokens->error('this action cannot be combined with other actions');
                    }
                    $hasStandaloneAction = true;
                } else {
                    $hasListItem = true;
                }
                $actions[] = $action;
            } while ($tokens->trySymbol(','));
        }

        if (!$hasStandaloneAction) {
            if ($tokens->isKeywords('PARTITION', 'BY')) {
                $partitioning = $this->parsePartitioning();
            } elseif ($tokens->isKeywords('REMOVE', 'PARTITIONING')) {
                $removeStart = $tokens->getPosition();
                $tokens->skip(2);
                $partitioning = $tokens->locate(new RemovePartitioning(), $removeStart);
            }
        }

        return $tokens->locate(
            new AlterTableStatement($table, $actions, $options, $algorithm, $lock, $validation, $partitioning),
            $start,
        );
    }

    private function isAddListStart(): bool
    {
        $tokens = $this->tokens;

        return $tokens->isKeyword('ADD') && ($tokens->isSymbol('(', 1) || ($tokens->isKeyword('COLUMN', 1) && $tokens->isSymbol('(', 2)));
    }

    /**
     * `ADD [COLUMN] (column_definition, index, ...)`: one action for each item, as `ADD item, ADD item, ...` gives the same table
     *
     * @return non-empty-list<AddColumn|AddIndex|AddForeignKey|AddCheck>
     *
     * @throws SqlSyntaxException
     */
    private function parseAddList(): array
    {
        $tokens = $this->tokens;
        $tokens->expectKeyword('ADD');
        $tokens->tryKeyword('COLUMN');
        $tokens->expectSymbol('(');
        $elements = $this->parseTableElementList();
        $tokens->expectSymbol(')');

        $actions = [];
        foreach ($elements as $element) {
            $action = match (true) {
                $element instanceof ColumnDefinition => new AddColumn($element, position: null),
                $element instanceof IndexDefinition => new AddIndex($element),
                $element instanceof ForeignKeyDefinition => new AddForeignKey($element),
                $element instanceof CheckDefinition => new AddCheck($element),
                default => throw new LogicException('Unknown table element ' . $element::class),
            };
            $action->setSource($tokens->source, $element->getStartOffset(), $element->getEndOffset());
            $actions[] = $action;
        }

        return $actions;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseAlterAction(): AlterAction
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();
        $keyword = $token->type === TokenType::Word ? $token->upper : '';

        switch ($keyword) {
            case 'ADD':
                $tokens->next();
                if ($tokens->isKeyword('PARTITION')) {
                    $tokens->next();
                    $noWriteToBinlog = $this->tryNoWriteToBinlog();
                    if ($tokens->tryKeyword('PARTITIONS')) {
                        return $tokens->locate(new AddPartitionsByCount($this->parseInteger(), $noWriteToBinlog), $start);
                    }
                    $definitions = $tokens->isSymbol('(') ? $this->parsePartitionDefinitions() : [];

                    return $tokens->locate(new AddPartitions($definitions, $noWriteToBinlog), $start);
                }

                $next = $tokens->peek();
                if ($next->type === TokenType::Word && isset(self::CONSTRAINT_START_KEYWORDS[$next->upper])) {
                    $constraint = $this->parseTableConstraint();

                    return $tokens->locate(match (true) {
                        $constraint instanceof IndexDefinition => new AddIndex($constraint),
                        $constraint instanceof ForeignKeyDefinition => new AddForeignKey($constraint),
                        default => new AddCheck($constraint),
                    }, $start);
                }

                $tokens->tryKeyword('COLUMN');
                $column = $this->parseColumnDefinition(referenceAllowed: true);

                return $tokens->locate(new AddColumn($column, $this->tryColumnPosition()), $start);

            case 'CHANGE':
                $tokens->next();
                $tokens->tryKeyword('COLUMN');
                $oldName = $tokens->expectIdentifier('column name');
                $column = $this->parseColumnDefinition(referenceAllowed: false);

                return $tokens->locate(new ChangeColumn($oldName, $column, $this->tryColumnPosition()), $start);

            case 'MODIFY':
                $tokens->next();
                $tokens->tryKeyword('COLUMN');
                $column = $this->parseColumnDefinition(referenceAllowed: false);

                return $tokens->locate(new ModifyColumn($column, $this->tryColumnPosition()), $start);

            case 'DROP':
                $tokens->next();
                if ($tokens->tryKeyword('FOREIGN')) {
                    $tokens->expectKeyword('KEY');

                    return $tokens->locate(new DropForeignKey($tokens->expectIdentifier('foreign key name')), $start);
                }
                if ($tokens->tryKeyword('PRIMARY')) {
                    $tokens->expectKeyword('KEY');

                    return $tokens->locate(new DropPrimaryKey(), $start);
                }
                if ($tokens->tryAnyKeyword('KEY', 'INDEX') !== null) {
                    return $tokens->locate(new DropIndex($tokens->expectIdentifier('index name')), $start);
                }
                if ($tokens->tryKeyword('CHECK')) {
                    return $tokens->locate(new DropCheck($tokens->expectIdentifier('constraint name')), $start);
                }
                if ($tokens->tryKeyword('CONSTRAINT')) {
                    return $tokens->locate(new DropConstraint($tokens->expectIdentifier('constraint name')), $start);
                }
                if ($tokens->tryKeyword('PARTITION')) {
                    return $tokens->locate(new DropPartitions($this->parseNameList()), $start);
                }
                $tokens->tryKeyword('COLUMN');
                $name = $tokens->expectIdentifier('column name');
                $tokens->tryAnyKeyword('RESTRICT', 'CASCADE');

                return $tokens->locate(new DropColumn($name), $start);

            case 'DISABLE':
            case 'ENABLE':
                $tokens->next();
                $tokens->expectKeyword('KEYS');

                return $tokens->locate(new KeywordAction($keyword === 'ENABLE' ? KeywordActionKind::EnableKeys : KeywordActionKind::DisableKeys), $start);

            case 'ALTER':
                $tokens->next();
                if ($tokens->tryKeyword('INDEX')) {
                    $name = $tokens->expectIdentifier('index name');
                    $visible = $tokens->expectAnyKeyword('VISIBLE', 'INVISIBLE') === 'VISIBLE';

                    return $tokens->locate(new AlterIndex($name, $visible), $start);
                }
                $constraintKeyword = $tokens->tryAnyKeyword('CHECK', 'CONSTRAINT');
                if ($constraintKeyword !== null) {
                    $name = $tokens->expectIdentifier('constraint name');
                    $enforced = $this->tryEnforcement();
                    if ($enforced === null) {
                        throw $tokens->error('expected ENFORCED or NOT ENFORCED');
                    }

                    return $tokens->locate($constraintKeyword === 'CHECK' ? new AlterCheck($name, $enforced) : new AlterConstraint($name, $enforced), $start);
                }
                $tokens->tryKeyword('COLUMN');
                $name = $tokens->expectIdentifier('column name');
                if ($tokens->tryKeyword('DROP')) {
                    $tokens->expectKeyword('DEFAULT');

                    return $tokens->locate(new DropColumnDefault($name), $start);
                }
                $tokens->expectKeyword('SET');
                if ($tokens->tryKeyword('VISIBLE')) {
                    return $tokens->locate(new SetColumnVisibility($name, visible: true), $start);
                }
                if ($tokens->tryKeyword('INVISIBLE')) {
                    return $tokens->locate(new SetColumnVisibility($name, visible: false), $start);
                }
                $tokens->expectKeyword('DEFAULT');
                $defaultStart = $tokens->getPosition();
                if ($tokens->trySymbol('(')) {
                    $expression = $this->session->expressions->parseExpression();
                    $tokens->expectSymbol(')');
                    $default = $tokens->locate(new Parenthesized($expression), $defaultStart);
                } else {
                    $default = $this->session->expressions->parseSignedLiteralOrNull();
                }

                return $tokens->locate(new SetColumnDefault($name, $default), $start);

            case 'RENAME':
                $tokens->next();
                if ($tokens->tryKeyword('COLUMN')) {
                    $oldName = $tokens->expectIdentifier('column name');
                    $tokens->expectKeyword('TO');

                    return $tokens->locate(new RenameColumn($oldName, $tokens->expectIdentifier('column name')), $start);
                }
                if ($tokens->tryAnyKeyword('KEY', 'INDEX') !== null) {
                    $oldName = $tokens->expectIdentifier('index name');
                    $tokens->expectKeyword('TO');

                    return $tokens->locate(new RenameIndex($oldName, $tokens->expectIdentifier('index name')), $start);
                }
                if ($tokens->tryAnyKeyword('TO', 'AS') === null) {
                    $tokens->trySymbol('=');
                }

                return $tokens->locate(new RenameTable($this->session->queries->parseTableName()), $start);

            case 'CONVERT':
                $tokens->next();
                $tokens->expectKeyword('TO');
                if (!$this->session->dataTypes->tryCharacterSetKeyword()) {
                    throw $tokens->error('expected CHARACTER SET');
                }
                $charset = $tokens->tryKeyword('DEFAULT') ? null : $this->session->dataTypes->parseCharsetName();
                $collation = $tokens->tryKeyword('COLLATE') ? $this->session->dataTypes->parseCollationName() : null;

                return $tokens->locate(new ConvertToCharset($charset, $collation), $start);

            case 'FORCE':
                $tokens->next();

                return $tokens->locate(new KeywordAction(KeywordActionKind::Force), $start);

            case 'ORDER':
                $tokens->next();
                $tokens->expectKeyword('BY');
                $items = [];
                do {
                    $itemStart = $tokens->getPosition();
                    $column = $this->session->expressions->parseIdentifier(allowJsonOperator: false);
                    $items[] = $tokens->locate(new OrderByItem($column, $tokens->tryKeywordOf(SortDirection::class)), $itemStart);
                } while ($tokens->trySymbol(','));

                return $tokens->locate(new OrderBy($items), $start);

            case 'DISCARD':
            case 'IMPORT':
                $tokens->next();
                if ($tokens->tryKeyword('PARTITION')) {
                    $partitions = $this->parsePartitionNamesOrAll();
                    $tokens->expectKeyword('TABLESPACE');

                    return $tokens->locate(new PartitionOperation(PartitionOperationKind::from("{$keyword} TABLESPACE"), $partitions, noWriteToBinlog: false, options: []), $start);
                }
                $tokens->expectKeyword('TABLESPACE');

                return $tokens->locate(new KeywordAction(KeywordActionKind::from("{$keyword} TABLESPACE")), $start);

            case 'SECONDARY_LOAD':
            case 'SECONDARY_UNLOAD':
                $tokens->next();

                return $tokens->locate(new KeywordAction(KeywordActionKind::from($keyword)), $start);

            default:
                if (isset(self::PARTITION_ACTION_KEYWORDS[$keyword]) && $tokens->isKeyword('PARTITION', 1)) {
                    return $this->parsePartitionAction($keyword);
                }

                throw $tokens->error('expected ALTER TABLE action');
        }
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parsePartitionAction(string $keyword): PartitionAction
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->skip(2);

        switch ($keyword) {
            case 'COALESCE':
                $noWriteToBinlog = $this->tryNoWriteToBinlog();

                return $tokens->locate(new CoalescePartitions($this->parseInteger(), $noWriteToBinlog), $start);

            case 'REORGANIZE':
                $noWriteToBinlog = $this->tryNoWriteToBinlog();
                if (!$tokens->isIdentifier()) {
                    return $tokens->locate(new ReorganizePartitionsWithoutInto($noWriteToBinlog), $start);
                }
                $partitions = $this->parseNameList();
                $tokens->expectKeyword('INTO');

                return $tokens->locate(new ReorganizePartitions($partitions, $this->parsePartitionDefinitions(), $noWriteToBinlog), $start);

            case 'EXCHANGE':
                $partition = $tokens->expectIdentifier('partition name');
                $tokens->expectKeywords('WITH', 'TABLE');
                $table = $this->session->queries->parseTableName();
                $validation = match ($tokens->tryAnyKeyword('WITH', 'WITHOUT')) {
                    'WITH' => true,
                    'WITHOUT' => false,
                    default => null,
                };
                if ($validation !== null) {
                    $tokens->expectKeyword('VALIDATION');
                }

                return $tokens->locate(new ExchangePartition($partition, $table, $validation), $start);

            default:
                $kind = PartitionOperationKind::from($keyword);
                $isBinlogOptionAllowed = $kind !== PartitionOperationKind::Check && $kind !== PartitionOperationKind::Truncate;
                $noWriteToBinlog = $isBinlogOptionAllowed && $this->tryNoWriteToBinlog();
                $partitions = $this->parsePartitionNamesOrAll();

                $options = match ($kind) {
                    PartitionOperationKind::Check => $this->session->tableMaintenance->parseOptions(isRepair: false),
                    PartitionOperationKind::Repair => $this->session->tableMaintenance->parseOptions(isRepair: true),
                    PartitionOperationKind::Truncate,
                    PartitionOperationKind::Rebuild,
                    PartitionOperationKind::Optimize,
                    PartitionOperationKind::Analyze,
                    PartitionOperationKind::DiscardTablespace,
                    PartitionOperationKind::ImportTablespace => [],
                };

                return $tokens->locate(new PartitionOperation($kind, $partitions, $noWriteToBinlog, $options), $start);
        }
    }

    /**
     * The server reads LOCAL as NO_WRITE_TO_BINLOG.
     */
    private function tryNoWriteToBinlog(): bool
    {
        return $this->tokens->tryAnyKeyword('NO_WRITE_TO_BINLOG', 'LOCAL') !== null;
    }

    /**
     * @return non-empty-list<string>|null null for ALL
     *
     * @throws SqlSyntaxException
     */
    private function parsePartitionNamesOrAll(): ?array
    {
        return $this->tokens->tryKeyword('ALL') ? null : $this->parseNameList();
    }

    /**
     * @throws SqlSyntaxException
     */
    private function tryColumnPosition(): ?ColumnPosition
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        if ($tokens->tryKeyword('FIRST')) {
            return $tokens->locate(new ColumnPosition(after: null), $start);
        }
        if ($tokens->tryKeyword('AFTER')) {
            return $tokens->locate(new ColumnPosition($tokens->expectIdentifier('column name')), $start);
        }

        return null;
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseCreateIndex(): CreateIndexStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('CREATE');

        $kind = match ($tokens->tryAnyKeyword('UNIQUE', 'FULLTEXT', 'SPATIAL')) {
            'UNIQUE' => IndexKind::Unique,
            'FULLTEXT' => IndexKind::Fulltext,
            'SPATIAL' => IndexKind::Spatial,
            default => IndexKind::Index,
        };
        $tokens->expectKeyword('INDEX');
        $indexStart = $tokens->getPosition();
        $name = $tokens->expectIdentifier('index name');

        $type = null;
        if ($kind !== IndexKind::Fulltext && $kind !== IndexKind::Spatial && $tokens->tryAnyKeyword('USING', 'TYPE') !== null) {
            $type = $tokens->expectKeywordOf(IndexType::class);
        }

        $tokens->expectKeyword('ON');
        $table = $this->session->queries->parseTableName();
        $tokens->expectSymbol('(');
        $parts = $this->parseIndexParts();
        $tokens->expectSymbol(')');

        $index = $this->parseIndexOptions($indexStart, $kind, constraintName: null, name: $name, parts: $parts, type: $type);
        [$algorithm, $lock] = $this->parseIndexLockAndAlgorithm();

        return $tokens->locate(new CreateIndexStatement($index, $table, $algorithm, $lock), $start);
    }

    /**
     * opt_index_lock_and_algorithm: ALGORITHM and LOCK in any order, each at most once
     *
     * @return array{AlterAlgorithm|null, AlterLock|null}
     *
     * @throws SqlSyntaxException
     */
    private function parseIndexLockAndAlgorithm(): array
    {
        $tokens = $this->tokens;
        $algorithm = null;
        $lock = null;

        while (true) {
            if ($algorithm === null && $tokens->tryKeyword('ALGORITHM')) {
                $tokens->trySymbol('=');
                $algorithm = $this->parseIdentifierOf(AlterAlgorithm::class);
            } elseif ($lock === null && $tokens->tryKeyword('LOCK')) {
                $tokens->trySymbol('=');
                $lock = $this->parseIdentifierOf(AlterLock::class);
            } else {
                return [$algorithm, $lock];
            }
        }
    }

    /**
     * Value of ALGORITHM or LOCK: an identifier, which can be quoted, or the keyword DEFAULT
     *
     * @param class-string<T> $enum
     * @return T
     *
     * @template T of BackedEnum
     *
     * @throws SqlSyntaxException
     */
    private function parseIdentifierOf(string $enum): BackedEnum
    {
        $tokens = $this->tokens;
        $position = $tokens->getPosition();
        $name = $tokens->tryKeyword('DEFAULT') ? 'DEFAULT' : $tokens->tryIdentifier();
        $case = $name === null ? null : $enum::tryFrom(strtoupper($name));

        if ($case === null) {
            $tokens->rewind($position);
            throw $tokens->error('expected ' . implode(' or ', array_column($enum::cases(), 'value')));
        }

        return $case;
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseDropIndex(): DropIndexStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeywords('DROP', 'INDEX');
        $index = $tokens->expectIdentifier('index name');
        $tokens->expectKeyword('ON');
        $table = $this->session->queries->parseTableName();
        [$algorithm, $lock] = $this->parseIndexLockAndAlgorithm();

        return $tokens->locate(new DropIndexStatement($index, $table, $algorithm, $lock), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseDropTable(): DropTableStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('DROP');
        $temporary = $tokens->tryKeyword('TEMPORARY');
        $tokens->expectAnyKeyword('TABLE', 'TABLES');
        $ifExists = $this->tryIfExists();

        $tables = [];
        do {
            $tables[] = $this->session->queries->parseTableName();
        } while ($tokens->trySymbol(','));

        $behavior = $tokens->tryKeywordOf(DropBehavior::class);

        return $tokens->locate(new DropTableStatement($tables, $temporary, $ifExists, $behavior), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseRenameTable(): RenameTableStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('RENAME');
        $tokens->expectAnyKeyword('TABLE', 'TABLES');

        $renames = [];
        do {
            $renameStart = $tokens->getPosition();
            $oldName = $this->session->queries->parseTableName();
            $tokens->expectKeyword('TO');
            $newName = $this->session->queries->parseTableName();
            $renames[] = $tokens->locate(new TableRename($oldName, $newName), $renameStart);
        } while ($tokens->trySymbol(','));

        return $tokens->locate(new RenameTableStatement($renames), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseTruncateTable(): TruncateTableStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('TRUNCATE');
        $tokens->tryKeyword('TABLE');

        return $tokens->locate(new TruncateTableStatement($this->session->queries->parseTableName()), $start);
    }

}
