<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use LogicException;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Statement\AnalyzeTableStatement;
use ShipMonk\MySqlParser\Ast\Statement\ChecksumMethod;
use ShipMonk\MySqlParser\Ast\Statement\ChecksumTableStatement;
use ShipMonk\MySqlParser\Ast\Statement\CheckTableStatement;
use ShipMonk\MySqlParser\Ast\Statement\DropHistogram;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\HistogramAction;
use ShipMonk\MySqlParser\Ast\Statement\OptimizeTableStatement;
use ShipMonk\MySqlParser\Ast\Statement\RepairTableStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\Statement\TableMaintenanceOption;
use ShipMonk\MySqlParser\Ast\Statement\UpdateHistogram;
use ShipMonk\MySqlParser\Ast\Statement\UpdateHistogramUsingData;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function count;
use function ltrim;
use function strcmp;
use function strlen;

/**
 * ANALYZE, CHECK, CHECKSUM, OPTIMIZE and REPAIR TABLE, and the key cache statements CACHE INDEX and LOAD INDEX INTO CACHE
 *
 * @internal
 */
final class TableMaintenanceParser
{

    /**
     * The grammar reads the number of buckets as a NUM token: an integer up to 2^31 - 1
     */
    private const MAX_BUCKETS = '2147483647';

    private const CHECK_OPTIONS = ['QUICK', 'FAST', 'MEDIUM', 'EXTENDED', 'CHANGED'];

    private const REPAIR_OPTIONS = ['QUICK', 'EXTENDED', 'USE_FRM'];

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
    public function parseStatement(): Statement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $keyword = $tokens->next()->upper;

        switch ($keyword) {
            case 'ANALYZE':
                $noWriteToBinlog = $this->tryNoWriteToBinlog();
                $tables = $this->parseTables();

                return $tokens->locate(new AnalyzeTableStatement($tables, $noWriteToBinlog, $this->tryParseHistogram()), $start);

            case 'CHECK':
                $tables = $this->parseTables();

                return $tokens->locate(new CheckTableStatement($tables, $this->parseOptions(isRepair: false)), $start);

            case 'CHECKSUM':
                $tables = $this->parseTables();

                return $tokens->locate(new ChecksumTableStatement($tables, $tokens->tryKeywordOf(ChecksumMethod::class)), $start);

            case 'OPTIMIZE':
                $noWriteToBinlog = $this->tryNoWriteToBinlog();

                return $tokens->locate(new OptimizeTableStatement($this->parseTables(), $noWriteToBinlog), $start);

            case 'REPAIR':
                $noWriteToBinlog = $this->tryNoWriteToBinlog();
                $tables = $this->parseTables();

                return $tokens->locate(new RepairTableStatement($tables, $noWriteToBinlog, $this->parseOptions(isRepair: true)), $start);

            case 'CACHE':
                $tokens->expectKeyword('INDEX');
                $parts = $this->parseKeyCacheTables(isLoad: false);
                $tokens->expectKeyword('IN');
                if (!$tokens->tryKeyword('DEFAULT')) {
                    $tokens->expectIdentifier('key cache name');
                }

                return $tokens->locate(new GenericStatement(StatementKind::CacheIndex, isChecked: true, parts: $parts, returnsRowset: true), $start);

            default:
                throw new LogicException("Unexpected table maintenance keyword {$keyword}");
        }
    }

    /**
     * `LOAD INDEX INTO CACHE table [PARTITION (...)] [{INDEX | KEY} (...)] [IGNORE LEAVES], ...`
     *
     * @throws SqlSyntaxException
     */
    public function parseLoadIndex(): GenericStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeywords('LOAD', 'INDEX', 'INTO', 'CACHE');
        $parts = $this->parseKeyCacheTables(isLoad: true);

        return $tokens->locate(new GenericStatement(StatementKind::LoadIndex, isChecked: true, parts: $parts, returnsRowset: true), $start);
    }

    /**
     * Options of CHECK or REPAIR, for a table and for a partition
     *
     * @return list<TableMaintenanceOption>
     *
     * @throws SqlSyntaxException
     */
    public function parseOptions(bool $isRepair): array
    {
        $tokens = $this->tokens;
        $options = [];

        while (true) {
            if (!$isRepair && $tokens->tryKeyword('FOR')) {
                $tokens->expectKeyword('UPGRADE');
                $options[] = TableMaintenanceOption::ForUpgrade;
                continue;
            }

            $keyword = $tokens->tryAnyKeyword(...($isRepair ? self::REPAIR_OPTIONS : self::CHECK_OPTIONS));
            if ($keyword === null) {
                return $options;
            }
            $options[] = TableMaintenanceOption::from($keyword);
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
     * `{TABLE | TABLES} table, ...`
     *
     * @return non-empty-list<TableName>
     *
     * @throws SqlSyntaxException
     */
    private function parseTables(): array
    {
        $this->tokens->expectAnyKeyword('TABLE', 'TABLES');
        $tables = [];
        do {
            $tables[] = $this->session->queries->parseTableName();
        } while ($this->tokens->trySymbol(','));

        return $tables;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function tryParseHistogram(): ?HistogramAction
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $isUpdate = $tokens->tryKeyword('UPDATE');
        if (!$isUpdate && !$tokens->tryKeyword('DROP')) {
            return null;
        }
        $tokens->expectKeywords('HISTOGRAM', 'ON');
        $columns = [];
        do {
            $columns[] = $tokens->expectIdentifier('column name');
        } while ($tokens->trySymbol(','));

        if (!$isUpdate) {
            return $tokens->locate(new DropHistogram($columns), $start);
        }
        if ($tokens->tryKeywords('USING', 'DATA')) {
            return $tokens->locate(new UpdateHistogramUsingData($columns, $tokens->expectString('histogram data')), $start);
        }

        $buckets = null;
        if ($tokens->tryKeyword('WITH')) {
            $position = $tokens->getPosition();
            $buckets = $tokens->expectUnsignedInteger('number of buckets');
            $digits = ltrim($buckets, '0');
            if (strlen($digits) > strlen(self::MAX_BUCKETS) || (strlen($digits) === strlen(self::MAX_BUCKETS) && strcmp($digits, self::MAX_BUCKETS) > 0)) {
                $tokens->rewind($position);
                throw $tokens->error('expected number of buckets');
            }
            $tokens->expectKeyword('BUCKETS');
        }

        return $tokens->locate(new UpdateHistogram($columns, $buckets), $start);
    }

    /**
     * Tables of CACHE INDEX and LOAD INDEX: a list of tables, or one table with PARTITION (...)
     *
     * @return non-empty-list<Node> the names of the tables
     *
     * @throws SqlSyntaxException
     */
    private function parseKeyCacheTables(bool $isLoad): array
    {
        $tokens = $this->tokens;
        $tables = [];
        do {
            $tables[] = $this->session->queries->parseTableName();
            if (count($tables) === 1 && $tokens->tryKeyword('PARTITION')) {
                $tokens->expectSymbol('(');
                if (!$tokens->tryKeyword('ALL')) {
                    do {
                        $tokens->expectIdentifier('partition name');
                    } while ($tokens->trySymbol(','));
                }
                $tokens->expectSymbol(')');
                $this->parseKeyCacheIndexes($isLoad);

                return $tables;
            }
            $this->parseKeyCacheIndexes($isLoad);
        } while ($tokens->trySymbol(','));

        return $tables;
    }

    /**
     * `[{INDEX | KEY} ([name, ...])] [IGNORE LEAVES]`. A name can be PRIMARY. IGNORE LEAVES is only in LOAD INDEX.
     *
     * @throws SqlSyntaxException
     */
    private function parseKeyCacheIndexes(bool $isLoad): void
    {
        $tokens = $this->tokens;
        if ($tokens->tryAnyKeyword('INDEX', 'KEY') !== null) {
            $tokens->expectSymbol('(');
            if (!$tokens->isSymbol(')')) {
                do {
                    if (!$tokens->tryKeyword('PRIMARY')) {
                        $tokens->expectIdentifier('index name');
                    }
                } while ($tokens->trySymbol(','));
            }
            $tokens->expectSymbol(')');
        }
        if ($isLoad && $tokens->tryKeyword('IGNORE')) {
            $tokens->expectKeyword('LEAVES');
        }
    }

}
