<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;
use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Query\IntoClause;
use ShipMonk\MySqlParser\Ast\Query\IntoDumpfile;
use ShipMonk\MySqlParser\Ast\Query\IntoOutfile;
use ShipMonk\MySqlParser\Ast\Query\IntoVariables;
use ShipMonk\MySqlParser\Ast\Query\LockedRowsAction;
use ShipMonk\MySqlParser\Ast\Query\LockingClause;
use ShipMonk\MySqlParser\Ast\Query\LockStrength;
use ShipMonk\MySqlParser\Ast\Statement\DeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\InsertStatement;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\MySqlParser;
use function array_map;

final class DmlAliasAndIntoTest extends TestCase
{

    public function testDeleteKeepsAliasAndPartitions(): void
    {
        $delete = self::parseDelete('DELETE FROM s.t AS old PARTITION (p0, `p 1`) WHERE old.a = 1');
        self::assertSame('s.t', $delete->targets[0]->getFullName());
        self::assertSame('old', $delete->alias);
        self::assertSame(['p0', 'p 1'], $delete->partitions);

        $implicitAlias = self::parseDelete('DELETE FROM t old');
        self::assertSame('old', $implicitAlias->alias);
        self::assertSame([], $implicitAlias->partitions);

        $plain = self::parseDelete('DELETE FROM t WHERE a = 1');
        self::assertNull($plain->alias);
        self::assertSame([], $plain->partitions);

        $multiTable = self::parseDelete('DELETE FROM x USING t AS x JOIN u ON u.id = x.id');
        self::assertNull($multiTable->alias);
        self::assertCount(1, $multiTable->references);
    }

    public function testInsertKeepsRowAlias(): void
    {
        $insert = self::parseInsert('INSERT INTO t (a, b) VALUES (1, 2) AS new (x, `y z`) ON DUPLICATE KEY UPDATE b = x');
        self::assertNotNull($insert->rowAlias);
        self::assertSame('new', $insert->rowAlias->name);
        self::assertSame(['x', 'y z'], $insert->rowAlias->columns);
        self::assertSame('AS new (x, `y z`)', $insert->rowAlias->getSql());

        $set = self::parseInsert('INSERT INTO t SET a = 1 AS new');
        self::assertSame('new', $set->rowAlias?->name);
        self::assertSame([], $set->rowAlias->columns);

        self::assertNull(self::parseInsert('INSERT INTO t VALUES (1)')->rowAlias);
    }

    public function testIntoVariables(): void
    {
        $into = self::parseInto("SELECT a, b, c, d, e INTO @x, @`y z`, @'it''s', v, 'w' FROM t");
        self::assertInstanceOf(IntoVariables::class, $into);
        self::assertSame("INTO @x, @`y z`, @'it''s', v, 'w'", $into->getSql());
        self::assertSame(
            ['@x', '@y z', "@it's", 'v', 'w'],
            array_map(
                static fn (UserVariable|Identifier $variable): string => $variable instanceof UserVariable ? "@{$variable->name}" : $variable->getName(),
                $into->variables,
            ),
        );
        self::assertSame('@`y z`', $into->variables[1]->getSql());
    }

    public function testIntoOutfile(): void
    {
        $into = self::parseInto(
            "SELECT a FROM t INTO OUTFILE '/tmp/it''s' CHARACTER SET utf8mb4 FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY b'100010' ESCAPED BY '' LINES STARTING BY '>' TERMINATED BY 0x0D0A",
        );
        self::assertInstanceOf(IntoOutfile::class, $into);
        self::assertSame("/tmp/it's", $into->fileName);
        self::assertSame('utf8mb4', $into->charset);

        self::assertNotNull($into->fields);
        self::assertLiteral(LiteralType::String, ',', $into->fields->terminatedBy);
        self::assertLiteral(LiteralType::Bit, "b'100010'", $into->fields->enclosedBy);
        self::assertTrue($into->fields->optionallyEnclosed);
        self::assertLiteral(LiteralType::String, '', $into->fields->escapedBy);

        self::assertNotNull($into->lines);
        self::assertLiteral(LiteralType::String, '>', $into->lines->startingBy);
        self::assertLiteral(LiteralType::Hexadecimal, '0x0D0A', $into->lines->terminatedBy);
        self::assertSame("LINES STARTING BY '>' TERMINATED BY 0x0D0A", $into->lines->getSql());
    }

    public function testIntoOutfileKeepsOnlyWrittenOptions(): void
    {
        $plain = self::parseInto("SELECT a FROM t INTO OUTFILE 'f'");
        self::assertInstanceOf(IntoOutfile::class, $plain);
        self::assertNull($plain->charset);
        self::assertNull($plain->fields);
        self::assertNull($plain->lines);

        $partial = self::parseInto("SELECT a FROM t INTO OUTFILE 'f' COLUMNS ENCLOSED BY '\"'");
        self::assertInstanceOf(IntoOutfile::class, $partial);
        self::assertNotNull($partial->fields);
        self::assertNull($partial->fields->terminatedBy);
        self::assertLiteral(LiteralType::String, '"', $partial->fields->enclosedBy);
        self::assertFalse($partial->fields->optionallyEnclosed);
        self::assertNull($partial->fields->escapedBy);
    }

    /**
     * The server writes the file with the last text and keeps OPTIONALLY.
     */
    public function testLastOfRepeatedOutfileOptionsIsUsed(): void
    {
        $into = self::parseInto(
            "SELECT a FROM t INTO OUTFILE 'f' FIELDS OPTIONALLY ENCLOSED BY '\"' ENCLOSED BY '|' TERMINATED BY ',' TERMINATED BY ';' LINES STARTING BY 'a' STARTING BY 'b'",
        );
        self::assertInstanceOf(IntoOutfile::class, $into);
        self::assertNotNull($into->fields);
        self::assertNotNull($into->lines);
        self::assertLiteral(LiteralType::String, '|', $into->fields->enclosedBy);
        self::assertTrue($into->fields->optionallyEnclosed);
        self::assertLiteral(LiteralType::String, ';', $into->fields->terminatedBy);
        self::assertLiteral(LiteralType::String, 'b', $into->lines->startingBy);
        self::assertNull($into->lines->terminatedBy);
    }

    public function testIntoDumpfile(): void
    {
        $into = self::parseInto("SELECT a FROM t INTO DUMPFILE '/tmp/x'");
        self::assertInstanceOf(IntoDumpfile::class, $into);
        self::assertSame('/tmp/x', $into->fileName);
    }

    public function testQueryWithIntoDoesNotReturnRowset(): void
    {
        $parser = new MySqlParser();

        self::assertTrue($parser->parseSingleStatement('SELECT a FROM t')->returnsRowset());
        self::assertFalse($parser->parseSingleStatement('SELECT a INTO @x FROM t')->returnsRowset());
        self::assertFalse($parser->parseSingleStatement("SELECT 1 UNION SELECT 2 INTO OUTFILE 'f'")->returnsRowset());
        self::assertFalse($parser->parseSingleStatement("(SELECT a FROM t INTO DUMPFILE 'f')")->returnsRowset());
    }

    public function testLockingClauses(): void
    {
        $statement = (new MySqlParser())->parseSingleStatement('SELECT * FROM t, s.u, v FOR UPDATE OF t, s.u SKIP LOCKED FOR SHARE OF v NOWAIT');
        self::assertInstanceOf(SelectStatement::class, $statement);
        self::assertCount(2, $statement->query->locking);
        [$update, $share] = $statement->query->locking;

        self::assertSame(LockStrength::Update, $update->strength);
        self::assertSame(['t', 's.u'], array_map(static fn (QualifiedName $table): string => $table->getFullName(), $update->tables));
        self::assertSame(LockedRowsAction::SkipLocked, $update->lockedRows);
        self::assertSame('FOR UPDATE OF t, s.u SKIP LOCKED', $update->getSql());

        self::assertSame(LockStrength::Share, $share->strength);
        self::assertSame(LockedRowsAction::Nowait, $share->lockedRows);

        $shareMode = (new MySqlParser())->parseSingleStatement('SELECT * FROM t LOCK IN SHARE MODE')->find(LockingClause::class)[0];
        self::assertSame(LockStrength::Share, $shareMode->strength);
        self::assertSame([], $shareMode->tables);
        self::assertNull($shareMode->lockedRows);
        self::assertSame('LOCK IN SHARE MODE', $shareMode->getSql());

        $wildcard = (new MySqlParser())->parseSingleStatement('SELECT * FROM t FOR UPDATE OF s.t.*, u . *')->find(LockingClause::class)[0];
        self::assertSame(['s.t', 'u'], array_map(static fn (QualifiedName $table): string => $table->getFullName(), $wildcard->tables));
        self::assertSame(['s.t', 'u'], array_map(static fn (QualifiedName $table): string => $table->getSql(), $wildcard->tables));
    }

    private static function parseDelete(string $sql): DeleteStatement
    {
        $statement = (new MySqlParser())->parseSingleStatement($sql);
        self::assertInstanceOf(DeleteStatement::class, $statement);

        return $statement;
    }

    private static function parseInsert(string $sql): InsertStatement
    {
        $statement = (new MySqlParser())->parseSingleStatement($sql);
        self::assertInstanceOf(InsertStatement::class, $statement);

        return $statement;
    }

    private static function parseInto(string $sql): IntoClause
    {
        $statement = (new MySqlParser())->parseSingleStatement($sql);
        self::assertInstanceOf(SelectStatement::class, $statement);
        $into = $statement->query->getInto();
        self::assertNotNull($into);

        return $into;
    }

    private static function assertLiteral(
        LiteralType $type,
        string $value,
        ?Literal $literal,
    ): void
    {
        self::assertNotNull($literal);
        self::assertSame($type, $literal->type);
        self::assertSame($value, $literal->value);
    }

}
