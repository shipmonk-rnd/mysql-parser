<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Statement\DiagnosticsArea;
use ShipMonk\MySqlParser\Ast\Statement\DiagnosticsAssignment;
use ShipMonk\MySqlParser\Ast\Statement\GetConditionInformationStatement;
use ShipMonk\MySqlParser\Ast\Statement\GetDiagnosticsStatement;
use ShipMonk\MySqlParser\Ast\Statement\GetStatementInformationStatement;
use ShipMonk\MySqlParser\Ast\Statement\ResignalStatement;
use ShipMonk\MySqlParser\Ast\Statement\SignalAssignment;
use ShipMonk\MySqlParser\Ast\Statement\SignalStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\StoredProgram\BlockStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\CaseStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\CategoryCondition;
use ShipMonk\MySqlParser\Ast\StoredProgram\ConditionCategory;
use ShipMonk\MySqlParser\Ast\StoredProgram\ConditionDeclaration;
use ShipMonk\MySqlParser\Ast\StoredProgram\ConditionValue;
use ShipMonk\MySqlParser\Ast\StoredProgram\CursorDeclaration;
use ShipMonk\MySqlParser\Ast\StoredProgram\Declaration;
use ShipMonk\MySqlParser\Ast\StoredProgram\ErrorCodeCondition;
use ShipMonk\MySqlParser\Ast\StoredProgram\FetchCursorStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\HandlerAction;
use ShipMonk\MySqlParser\Ast\StoredProgram\HandlerDeclaration;
use ShipMonk\MySqlParser\Ast\StoredProgram\IfStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\IfStatementBranch;
use ShipMonk\MySqlParser\Ast\StoredProgram\IterateStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\LeaveStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\LoopStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\NamedCondition;
use ShipMonk\MySqlParser\Ast\StoredProgram\RepeatStatement;
use ShipMonk\MySqlParser\Ast\StoredProgram\SqlStateCondition;
use ShipMonk\MySqlParser\Ast\StoredProgram\VariableDeclaration;
use ShipMonk\MySqlParser\Ast\StoredProgram\WhileStatement;
use ShipMonk\MySqlParser\SqlSyntaxException;
use ShipMonk\MySqlParserTests\TestParser;
use UnitEnum;
use function array_map;
use function get_object_vars;
use function implode;
use function is_array;
use function is_string;
use function json_encode;
use function str_repeat;
use const JSON_THROW_ON_ERROR;

final class StoredProgramTest extends TestCase
{

    #[DataProvider('provideTrees')]
    public function testTree(
        string $body,
        string $tree,
    ): void
    {
        $statement = self::parseBody($body);

        self::assertSame($tree, self::print($statement));

        foreach ($statement->find(Node::class) as $node) {
            $previousEnd = $node->getStartOffset();
            foreach ($node->getChildren() as $child) {
                self::assertGreaterThanOrEqual($previousEnd, $child->getStartOffset(), $child->getSql());
                $previousEnd = $child->getEndOffset();
            }
        }
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideTrees(): iterable
    {
        yield [
            'IF a THEN DO 1; DO 2; ELSEIF b THEN DO 3; DO 4; ELSE DO 5; DO 6; END IF',
            'IfStatement(branches: [IfStatementBranch(condition: a, statements: [DO 1, DO 2]), IfStatementBranch(condition: b, statements: [DO 3, DO 4])], else: [DO 5, DO 6])',
        ];
        yield [
            'CASE a WHEN 1 THEN DO 1; DO 2; WHEN 2 THEN DO 3; ELSE DO 4; DO 5; END CASE',
            'CaseStatement(subject: a, branches: [CaseStatementBranch(when: 1, statements: [DO 1, DO 2]), CaseStatementBranch(when: 2, statements: [DO 3])], else: [DO 4, DO 5])',
        ];
        yield [
            'CASE WHEN a THEN DO 1; END CASE',
            'CaseStatement(subject: null, branches: [CaseStatementBranch(when: a, statements: [DO 1])], else: null)',
        ];
        yield [
            'l: LOOP DO 1; DO 2; END LOOP l',
            "LoopStatement(label: 'l', statements: [DO 1, DO 2])",
        ];
        yield [
            'l: REPEAT DO 1; DO 2; UNTIL a END REPEAT',
            "RepeatStatement(label: 'l', statements: [DO 1, DO 2], until: a)",
        ];
        yield [
            'l: WHILE a DO DO 1; DO 2; END WHILE',
            "WhileStatement(label: 'l', condition: a, statements: [DO 1, DO 2])",
        ];
        yield [
            'l: BEGIN DECLARE a INT; DECLARE b INT; LEAVE l; ITERATE l; END',
            "BlockStatement(label: 'l', declarations: [VariableDeclaration(names: ['a'], type: INT, collation: null, default: null), VariableDeclaration(names: ['b'], type: INT, collation: null, default: null)], statements: [LeaveStatement(label: 'l'), IterateStatement(label: 'l')])",
        ];
        yield [
            'RETURN a + 1',
            'ReturnStatement(value: a + 1)',
        ];
        yield [
            'OPEN c',
            "OpenCursorStatement(cursor: 'c')",
        ];
        yield [
            'CLOSE c',
            "CloseCursorStatement(cursor: 'c')",
        ];
        yield [
            'FETCH c INTO a, b',
            "FetchCursorStatement(cursor: 'c', variables: [a, b])",
        ];
        yield [
            "BEGIN DECLARE a, b CHAR(5) CHARSET utf8mb4 COLLATE utf8mb4_bin DEFAULT 'x'; END",
            "BlockStatement(label: null, declarations: [VariableDeclaration(names: ['a', 'b'], type: CHAR(5) CHARSET utf8mb4, collation: 'utf8mb4_bin', default: 'x')], statements: [])",
        ];
        yield [
            "BEGIN DECLARE a CONDITION FOR 1062; DECLARE b CONDITION FOR SQLSTATE '45000'; END",
            "BlockStatement(label: null, declarations: [ConditionDeclaration(name: 'a', condition: ErrorCodeCondition(code: 1062)), ConditionDeclaration(name: 'b', condition: SqlStateCondition(sqlState: '45000'))], statements: [])",
        ];
        yield [
            'BEGIN DECLARE c CURSOR FOR SELECT 1; END',
            "BlockStatement(label: null, declarations: [CursorDeclaration(name: 'c', query: SELECT 1)], statements: [])",
        ];
        yield [
            "BEGIN DECLARE EXIT HANDLER FOR SQLWARNING, SQLEXCEPTION, NOT FOUND, a, 1062, SQLSTATE '23000' DO 1; END",
            "BlockStatement(label: null, declarations: [HandlerDeclaration(action: Exit, conditions: [CategoryCondition(category: SqlWarning), CategoryCondition(category: SqlException), CategoryCondition(category: NotFound), NamedCondition(name: 'a'), ErrorCodeCondition(code: 1062), SqlStateCondition(sqlState: '23000')], statement: DO 1)], statements: [])",
        ];
        yield [
            'BEGIN DECLARE CONTINUE HANDLER FOR SQLWARNING DO 1; END',
            'BlockStatement(label: null, declarations: [HandlerDeclaration(action: Continue, conditions: [CategoryCondition(category: SqlWarning)], statement: DO 1)], statements: [])',
        ];
        yield [
            "SIGNAL a SET CLASS_ORIGIN = 'x', SUBCLASS_ORIGIN = b, CONSTRAINT_CATALOG = @c, CONSTRAINT_SCHEMA = @@d, CONSTRAINT_NAME = NULL, CATALOG_NAME = 1",
            "SignalStatement(condition: NamedCondition(name: 'a'), assignments: [SignalAssignment(item: ClassOrigin, value: 'x'), SignalAssignment(item: SubclassOrigin, value: b), SignalAssignment(item: ConstraintCatalog, value: @c), SignalAssignment(item: ConstraintSchema, value: @@d), SignalAssignment(item: ConstraintName, value: NULL), SignalAssignment(item: CatalogName, value: 1)])",
        ];
        yield [
            'SIGNAL a SET SCHEMA_NAME = 1, TABLE_NAME = 2, COLUMN_NAME = 3, CURSOR_NAME = 4, MESSAGE_TEXT = 5, MYSQL_ERRNO = 6',
            "SignalStatement(condition: NamedCondition(name: 'a'), assignments: [SignalAssignment(item: SchemaName, value: 1), SignalAssignment(item: TableName, value: 2), SignalAssignment(item: ColumnName, value: 3), SignalAssignment(item: CursorName, value: 4), SignalAssignment(item: MessageText, value: 5), SignalAssignment(item: MySqlErrno, value: 6)])",
        ];
        yield [
            "SIGNAL SQLSTATE '45000'",
            "SignalStatement(condition: SqlStateCondition(sqlState: '45000'), assignments: [])",
        ];
        yield [
            "RESIGNAL a SET TABLE_NAME = 'x', COLUMN_NAME = 'y'",
            "ResignalStatement(condition: NamedCondition(name: 'a'), assignments: [SignalAssignment(item: TableName, value: 'x'), SignalAssignment(item: ColumnName, value: 'y')])",
        ];
        yield [
            "RESIGNAL SQLSTATE '45000'",
            "ResignalStatement(condition: SqlStateCondition(sqlState: '45000'), assignments: [])",
        ];
        yield [
            'RESIGNAL',
            'ResignalStatement(condition: null, assignments: [])',
        ];
        yield [
            'GET DIAGNOSTICS @a = NUMBER, b = ROW_COUNT',
            'GetStatementInformationStatement(area: Current, assignments: [StatementInformationAssignment(target: @a, item: Number), StatementInformationAssignment(target: b, item: RowCount)])',
        ];
        yield [
            'GET STACKED DIAGNOSTICS CONDITION 1 @a = RETURNED_SQLSTATE, b = MESSAGE_TEXT',
            'GetConditionInformationStatement(area: Stacked, conditionNumber: 1, assignments: [ConditionInformationAssignment(target: @a, item: ReturnedSqlState), ConditionInformationAssignment(target: b, item: MessageText)])',
        ];
        yield [
            'GET DIAGNOSTICS CONDITION a @a = CLASS_ORIGIN, @a = SUBCLASS_ORIGIN, @a = CONSTRAINT_CATALOG, @a = CONSTRAINT_SCHEMA, @a = CONSTRAINT_NAME, @a = CATALOG_NAME',
            'GetConditionInformationStatement(area: Current, conditionNumber: a, assignments: [ConditionInformationAssignment(target: @a, item: ClassOrigin), ConditionInformationAssignment(target: @a, item: SubclassOrigin), ConditionInformationAssignment(target: @a, item: ConstraintCatalog), ConditionInformationAssignment(target: @a, item: ConstraintSchema), ConditionInformationAssignment(target: @a, item: ConstraintName), ConditionInformationAssignment(target: @a, item: CatalogName)])',
        ];
        yield [
            'GET DIAGNOSTICS CONDITION @c @a = SCHEMA_NAME, @a = TABLE_NAME, @a = COLUMN_NAME, @a = CURSOR_NAME, @a = MYSQL_ERRNO',
            'GetConditionInformationStatement(area: Current, conditionNumber: @c, assignments: [ConditionInformationAssignment(target: @a, item: SchemaName), ConditionInformationAssignment(target: @a, item: TableName), ConditionInformationAssignment(target: @a, item: ColumnName), ConditionInformationAssignment(target: @a, item: CursorName), ConditionInformationAssignment(target: @a, item: MySqlErrno)])',
        ];
    }

    #[DataProvider('provideDifferentBodies')]
    public function testDifferentMeaningGivesDifferentTree(
        string $first,
        string $second,
    ): void
    {
        self::assertNotEquals(self::describe(self::parseBody($first)), self::describe(self::parseBody($second)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDifferentBodies(): iterable
    {
        yield 'IF: branch of a statement' => ['IF a > 1 THEN SELECT 1; SELECT 2; ELSE SELECT 3; END IF', 'IF a > 1 THEN SELECT 1; ELSE SELECT 2; SELECT 3; END IF'];
        yield 'IF: ELSEIF or a statement before ELSE' => ['IF a THEN SELECT 1; ELSEIF b THEN SELECT 2; END IF', 'IF a THEN SELECT 1; ELSE IF b THEN SELECT 2; END IF; END IF'];
        yield 'IF: ELSE or no ELSE' => ['IF a THEN SELECT 1; ELSE SELECT 2; END IF', 'IF a THEN SELECT 1; SELECT 2; END IF'];
        yield 'CASE: branch of a statement' => ['CASE a WHEN 1 THEN DO 1; DO 2; WHEN 2 THEN DO 3; END CASE', 'CASE a WHEN 1 THEN DO 1; WHEN 2 THEN DO 2; DO 3; END CASE'];
        yield 'CASE: subject' => ['CASE a WHEN b THEN DO 1; END CASE', 'CASE WHEN b THEN DO 1; END CASE'];
        yield 'CASE: ELSE or no ELSE' => ['CASE WHEN a THEN DO 1; ELSE DO 2; END CASE', 'CASE WHEN a THEN DO 1; DO 2; END CASE'];
        yield 'label of a block' => ['l: BEGIN END', 'BEGIN END'];
        yield 'label of LOOP' => ['l: LOOP DO 1; END LOOP', 'm: LOOP DO 1; END LOOP'];
        yield 'label of REPEAT' => ['l: REPEAT DO 1; UNTIL a END REPEAT', 'REPEAT DO 1; UNTIL a END REPEAT'];
        yield 'label of WHILE' => ['l: WHILE a DO DO 1; END WHILE', 'WHILE a DO DO 1; END WHILE'];
        yield 'LEAVE: label' => ['a: LOOP b: LOOP LEAVE a; END LOOP; END LOOP', 'a: LOOP b: LOOP LEAVE b; END LOOP; END LOOP'];
        yield 'ITERATE: label' => ['a: LOOP b: LOOP ITERATE a; END LOOP; END LOOP', 'a: LOOP b: LOOP ITERATE b; END LOOP; END LOOP'];
        yield 'RETURN: value' => ['RETURN 1', 'RETURN 2'];
        yield 'OPEN: cursor' => ['OPEN a', 'OPEN b'];
        yield 'CLOSE: cursor' => ['CLOSE a', 'CLOSE b'];
        yield 'FETCH: cursor' => ['FETCH a INTO v', 'FETCH b INTO v'];
        yield 'FETCH: order of the variables' => ['FETCH c INTO v, w', 'FETCH c INTO w, v'];
        yield 'variable: name' => ['BEGIN DECLARE a INT; END', 'BEGIN DECLARE b INT; END'];
        yield 'variable: more names' => ['BEGIN DECLARE a, b INT; END', 'BEGIN DECLARE a INT; END'];
        yield 'variable: type' => ['BEGIN DECLARE a INT; END', 'BEGIN DECLARE a BIGINT; END'];
        yield 'variable: collation' => ['BEGIN DECLARE a TEXT CHARSET utf8mb4 COLLATE utf8mb4_bin; END', 'BEGIN DECLARE a TEXT CHARSET utf8mb4; END'];
        yield 'variable: default' => ['BEGIN DECLARE a INT DEFAULT 1; END', 'BEGIN DECLARE a INT; END'];
        yield 'declaration or statement' => ['BEGIN DECLARE EXIT HANDLER FOR NOT FOUND DO 1; END', 'BEGIN DO 1; END'];
        yield 'block of a declaration' => ['BEGIN DECLARE a INT; BEGIN DO 1; END; END', 'BEGIN BEGIN DECLARE a INT; DO 1; END; END'];
        yield 'condition: name' => ['BEGIN DECLARE a CONDITION FOR 1062; END', 'BEGIN DECLARE b CONDITION FOR 1062; END'];
        yield 'condition: error code' => ['BEGIN DECLARE a CONDITION FOR 1062; END', 'BEGIN DECLARE a CONDITION FOR 1063; END'];
        yield 'condition: SQLSTATE' => ["BEGIN DECLARE a CONDITION FOR SQLSTATE '45000'; END", "BEGIN DECLARE a CONDITION FOR SQLSTATE '45001'; END"];
        yield 'cursor: name' => ['BEGIN DECLARE a CURSOR FOR SELECT 1; END', 'BEGIN DECLARE b CURSOR FOR SELECT 1; END'];
        yield 'cursor: query' => ['BEGIN DECLARE a CURSOR FOR SELECT 1; END', 'BEGIN DECLARE a CURSOR FOR SELECT 2; END'];
        yield 'handler: action' => ['BEGIN DECLARE EXIT HANDLER FOR NOT FOUND DO 1; END', 'BEGIN DECLARE CONTINUE HANDLER FOR NOT FOUND DO 1; END'];
        yield 'handler: category' => ['BEGIN DECLARE EXIT HANDLER FOR SQLWARNING DO 1; END', 'BEGIN DECLARE EXIT HANDLER FOR SQLEXCEPTION DO 1; END'];
        yield 'handler: more conditions' => ['BEGIN DECLARE EXIT HANDLER FOR 1062, NOT FOUND DO 1; END', 'BEGIN DECLARE EXIT HANDLER FOR 1062 DO 1; END'];
        yield 'handler: name or category' => ['BEGIN DECLARE EXIT HANDLER FOR `SQLWARNING` DO 1; END', 'BEGIN DECLARE EXIT HANDLER FOR SQLWARNING DO 1; END'];
        yield 'SIGNAL: SQLSTATE' => ["SIGNAL SQLSTATE '45000'", "SIGNAL SQLSTATE '45001'"];
        yield 'SIGNAL: name' => ['SIGNAL a', 'SIGNAL b'];
        yield 'SIGNAL: information' => ["SIGNAL a SET MESSAGE_TEXT = 'x'", 'SIGNAL a'];
        yield 'RESIGNAL: condition' => ["RESIGNAL SQLSTATE '45000'", 'RESIGNAL'];
        yield 'GET DIAGNOSTICS: area' => ['GET STACKED DIAGNOSTICS @a = NUMBER', 'GET DIAGNOSTICS @a = NUMBER'];
        yield 'GET DIAGNOSTICS: condition' => ['GET DIAGNOSTICS CONDITION 1 @a = MESSAGE_TEXT', 'GET DIAGNOSTICS CONDITION 2 @a = MESSAGE_TEXT'];
    }

    #[DataProvider('provideEqualBodies')]
    public function testSameMeaningGivesSameTree(
        string $first,
        string $second,
    ): void
    {
        self::assertEquals(self::describe(self::parseBody($first)), self::describe(self::parseBody($second)));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideEqualBodies(): iterable
    {
        yield ['l: LOOP DO 1; END LOOP l', 'l: LOOP DO 1; END LOOP'];
        yield ['l: BEGIN END l', 'l: BEGIN END'];
        // these are not in accepted.sql: PDO changes `:LOOP` to `?` before it sends the statement to the server
        yield ['l :LOOP DO 1; END LOOP', 'l: LOOP DO 1; END LOOP'];
        yield ['`l` :begin END l', 'l: BEGIN END'];
        yield ['l :WHILE`a` DO DO 1; END WHILE', 'l: WHILE a DO DO 1; END WHILE'];
        yield ['REPEAT until :BEGIN END; UNTIL 1 END REPEAT', 'REPEAT until: BEGIN END; UNTIL 1 END REPEAT'];
        yield ['REPEAT DO 1; until :LOOP LEAVE until; END LOOP; UNTIL 1 END REPEAT', 'REPEAT DO 1; until: LOOP LEAVE until; END LOOP; UNTIL 1 END REPEAT'];
        yield ['REPEAT until :WHILE (1) DO DO 1; END WHILE; UNTIL 1 END REPEAT', 'REPEAT until: WHILE (1) DO DO 1; END WHILE; UNTIL 1 END REPEAT'];
        yield ['REPEAT until :WHILE NOT a DO DO 1; END WHILE; UNTIL 1 END REPEAT', 'REPEAT until: WHILE NOT a DO DO 1; END WHILE; UNTIL 1 END REPEAT'];
        yield ['REPEAT until :REPEAT DO 1; UNTIL 1 END REPEAT; UNTIL 1 END REPEAT', 'REPEAT until: REPEAT DO 1; UNTIL 1 END REPEAT; UNTIL 1 END REPEAT'];
        yield ['FETCH NEXT FROM c INTO v', 'FETCH c INTO v'];
        yield ['FETCH FROM c INTO v', 'FETCH c INTO v'];
        yield ["SIGNAL SQLSTATE VALUE '45000'", "SIGNAL SQLSTATE '45000'"];
        yield ['GET CURRENT DIAGNOSTICS @a = NUMBER', 'GET DIAGNOSTICS @a = NUMBER'];
    }

    /**
     * These are not in rejected.sql: PDO changes `:LOOP` to `?` before it sends the statement to the server.
     */
    #[DataProvider('provideInvalidLabelsWithSpace')]
    public function testLabelWithSpaceBeforeColonIsRejected(string $body): void
    {
        $this->expectException(SqlSyntaxException::class);

        self::parseBody($body);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideInvalidLabelsWithSpace(): iterable
    {
        yield ['xa :BEGIN END'];
        yield ['BEGIN xa :LOOP DO 1; END LOOP; END'];
        yield ['l :IF 1 THEN DO 1; END IF'];
        yield ['l :WHILEé DO DO 1; END WHILE'];
        yield ['l :WHILE$ok DO DO 1; END WHILE'];
    }

    public function testPlaceholderWithNameOfKeyword(): void
    {
        self::assertSame([':begin'], self::getTexts(self::parseBody('DO :begin')->find(Placeholder::class)));
        self::assertSame([':loop'], self::getTexts(self::parseBody('REPEAT DO 1; UNTIL :loop END REPEAT')->find(Placeholder::class)));
        self::assertSame([':loop'], self::getTexts(self::parseBody('REPEAT DO 1; UNTIL :loop = 1 END REPEAT')->find(Placeholder::class)));
    }

    public function testBranchesHoldTheirStatements(): void
    {
        $if = self::parseBody('IF a THEN DO 1; DO 2; ELSEIF b THEN DO 3; ELSE DO 4; END IF');
        self::assertInstanceOf(IfStatement::class, $if);
        self::assertSame(['a', 'b'], array_map(static fn (IfStatementBranch $branch): string => $branch->condition->getSql(), $if->branches));
        self::assertSame(['DO 1', 'DO 2'], self::getTexts($if->branches[0]->statements));
        self::assertSame(['DO 3'], self::getTexts($if->branches[1]->statements));
        self::assertSame(['IF a THEN DO 1; DO 2;', 'ELSEIF b THEN DO 3;'], self::getTexts($if->branches));
        self::assertSame(['DO 4'], self::getTexts($if->else ?? []));

        $case = self::parseBody('CASE a WHEN 1 THEN DO 1; WHEN 2 THEN DO 2; DO 3; END CASE');
        self::assertInstanceOf(CaseStatement::class, $case);
        self::assertSame('a', $case->subject?->getSql());
        self::assertSame(['WHEN 1 THEN DO 1;', 'WHEN 2 THEN DO 2; DO 3;'], self::getTexts($case->branches));
        self::assertSame('2', $case->branches[1]->when->getSql());
        self::assertSame(['DO 2', 'DO 3'], self::getTexts($case->branches[1]->statements));
        self::assertNull($case->else);

        $searched = self::parseBody('CASE WHEN a THEN DO 1; ELSE DO 2; END CASE');
        self::assertInstanceOf(CaseStatement::class, $searched);
        self::assertNull($searched->subject);
        self::assertSame(['DO 2'], self::getTexts($searched->else ?? []));
    }

    public function testLoopsHoldTheirLabelAndCondition(): void
    {
        $block = self::parseBody('`a b`: BEGIN w: WHILE x > 0 DO ITERATE w; END WHILE w; REPEAT DO 1; UNTIL x < 0 END REPEAT; l: LOOP LEAVE `a b`; END LOOP; END');
        self::assertInstanceOf(BlockStatement::class, $block);
        self::assertSame('a b', $block->label);
        [$while, $repeat, $loop] = $block->statements;

        self::assertInstanceOf(WhileStatement::class, $while);
        self::assertSame('w', $while->label);
        self::assertSame('x > 0', $while->condition->getSql());
        self::assertInstanceOf(IterateStatement::class, $while->statements[0]);
        self::assertSame('w', $while->statements[0]->label);
        self::assertSame('w: WHILE x > 0 DO ITERATE w; END WHILE w', $while->getSql());

        self::assertInstanceOf(RepeatStatement::class, $repeat);
        self::assertNull($repeat->label);
        self::assertSame('x < 0', $repeat->until->getSql());

        self::assertInstanceOf(LoopStatement::class, $loop);
        self::assertInstanceOf(LeaveStatement::class, $loop->statements[0]);
        self::assertSame('a b', $loop->statements[0]->label);
    }

    public function testBlockHoldsItsDeclarations(): void
    {
        $block = self::parseBody(
            "BEGIN
                DECLARE a, b CHAR(5) CHARSET utf8mb4 COLLATE utf8mb4_bin DEFAULT 'x';
                DECLARE dup CONDITION FOR 1062;
                DECLARE cur CURSOR FOR SELECT id FROM t;
                DECLARE CONTINUE HANDLER FOR dup, SQLSTATE VALUE '23000', 1048, NOT FOUND SET a = b;
                FETCH cur INTO a, b;
            END",
        );
        self::assertInstanceOf(BlockStatement::class, $block);
        self::assertSame($block->declarations, $block->find(Declaration::class));
        [$variable, $condition, $cursor, $handler] = $block->declarations;

        self::assertInstanceOf(VariableDeclaration::class, $variable);
        self::assertSame(['a', 'b'], $variable->names);
        self::assertSame('CHAR', $variable->type->name);
        self::assertSame('utf8mb4_bin', $variable->collation);
        self::assertSame("'x'", $variable->default?->getSql());

        self::assertInstanceOf(ConditionDeclaration::class, $condition);
        self::assertSame('dup', $condition->name);
        self::assertInstanceOf(ErrorCodeCondition::class, $condition->condition);
        self::assertSame(1062, $condition->condition->code);
        self::assertSame('DECLARE dup CONDITION FOR 1062', $condition->getSql());

        self::assertInstanceOf(CursorDeclaration::class, $cursor);
        self::assertSame('cur', $cursor->name);
        self::assertSame('SELECT id FROM t', $cursor->query->getSql());

        self::assertInstanceOf(HandlerDeclaration::class, $handler);
        self::assertSame(HandlerAction::Continue, $handler->action);
        self::assertSame(['dup', "SQLSTATE VALUE '23000'", '1048', 'NOT FOUND'], self::getTexts($handler->conditions));
        self::assertInstanceOf(NamedCondition::class, $handler->conditions[0]);
        self::assertSame('dup', $handler->conditions[0]->name);
        self::assertInstanceOf(SqlStateCondition::class, $handler->conditions[1]);
        self::assertSame('23000', $handler->conditions[1]->sqlState);
        self::assertInstanceOf(CategoryCondition::class, $handler->conditions[3]);
        self::assertSame(ConditionCategory::NotFound, $handler->conditions[3]->category);
        self::assertSame('SET a = b', $handler->statement->getSql());

        self::assertCount(1, $block->statements);
        $fetch = $block->statements[0];
        self::assertInstanceOf(FetchCursorStatement::class, $fetch);
        self::assertSame('cur', $fetch->cursor);
        self::assertSame(['a', 'b'], array_map(static fn (Identifier $variable): string => $variable->getName(), $fetch->variables));
    }

    #[DataProvider('provideErrorCodes')]
    public function testErrorCodeIsTheValueOfTheServer(
        string $number,
        int $code,
    ): void
    {
        $conditions = self::parseBody("BEGIN DECLARE EXIT HANDLER FOR {$number} DO 1; END")->find(ErrorCodeCondition::class);

        self::assertCount(1, $conditions);
        self::assertSame($code, $conditions[0]->code);
        self::assertSame($number, $conditions[0]->getSql());
    }

    /**
     * @return iterable<array{string, int}>
     */
    public static function provideErrorCodes(): iterable
    {
        yield ['1062', 1062];
        yield ['01062', 1062];
        yield ['0x426', 1062];
        yield ["x'0426'", 1062];
        yield ['1.0', 1];
        yield ['1062.9', 1062];
        yield ['1e3', 1];
        yield ['1062e0', 1062];
        yield ['0', 0];
        yield ['.5', 0];
        yield ['4294967295', 4_294_967_295];
        yield ['4294968358', 1062];
        yield ['18446744069414585382', 1062];
        yield ['18446744073709551616', 4_294_967_295];
        yield ['99999999999999999999999', 4_294_967_295];
        yield ['0x100000426', 1062];
        yield ['0x7FFFFFFF00000426', 1062];
        yield ['0x8000000000000426', 4_294_967_295];
    }

    public function testSignalAndDiagnostics(): void
    {
        $signal = TestParser::create()->parseSingleStatement("SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'x', MYSQL_ERRNO = 1");
        self::assertInstanceOf(SignalStatement::class, $signal);
        self::assertInstanceOf(SqlStateCondition::class, $signal->condition);
        self::assertSame('45000', $signal->condition->sqlState);
        self::assertSame(["MESSAGE_TEXT = 'x'", 'MYSQL_ERRNO = 1'], self::getTexts($signal->assignments));

        $named = TestParser::create()->parseSingleStatement('SIGNAL x');
        self::assertInstanceOf(SignalStatement::class, $named);
        self::assertSame('x', $named->condition->getSql());

        $resignal = TestParser::create()->parseSingleStatement("RESIGNAL SET MESSAGE_TEXT = 'x'");
        self::assertInstanceOf(ResignalStatement::class, $resignal);
        self::assertNull($resignal->condition);
        self::assertSame([], $resignal->find(ConditionValue::class));
        self::assertCount(1, $resignal->assignments);

        $diagnostics = TestParser::create()->parseSingleStatement('GET STACKED DIAGNOSTICS CONDITION 1 @a = MESSAGE_TEXT');
        self::assertInstanceOf(GetConditionInformationStatement::class, $diagnostics);
        self::assertSame(DiagnosticsArea::Stacked, $diagnostics->area);
        self::assertSame('1', $diagnostics->conditionNumber->getSql());
        self::assertSame(['@a = MESSAGE_TEXT'], self::getTexts($diagnostics->assignments));

        $statementDiagnostics = TestParser::create()->parseSingleStatement('GET DIAGNOSTICS @a = NUMBER');
        self::assertInstanceOf(GetStatementInformationStatement::class, $statementDiagnostics);
        self::assertSame(DiagnosticsArea::Current, $statementDiagnostics->area);
    }

    public function testDeeplyNestedBody(): void
    {
        $depth = 2_000;
        $body = self::parseBody(str_repeat('IF 1 THEN BEGIN ', $depth) . 'DO 1; ' . str_repeat('END; END IF; ', $depth - 1) . 'END; END IF');

        self::assertCount($depth, $body->find(IfStatement::class));
        self::assertCount($depth, $body->find(BlockStatement::class));
    }

    private static function parseBody(string $body): Statement
    {
        return TestParser::create()->parseSingleStatement("CREATE PROCEDURE p() {$body}")->find(Statement::class)[1];
    }

    /**
     * @param list<Node> $nodes
     * @return list<string>
     */
    private static function getTexts(array $nodes): array
    {
        return array_map(static fn (Node $node): string => $node->getSql(), $nodes);
    }

    /**
     * Class and properties of the nodes of a stored program, source text of the other nodes
     */
    private static function print(mixed $value): string
    {
        if ($value instanceof UnitEnum) {
            return $value->name;
        }
        if (is_array($value)) {
            return '[' . implode(', ', array_map(self::print(...), $value)) . ']';
        }
        if (!$value instanceof Node) {
            return is_string($value) ? "'{$value}'" : json_encode($value, JSON_THROW_ON_ERROR);
        }

        $class = new ReflectionClass($value);
        $isPrinted = $class->getNamespaceName() === (new ReflectionClass(BlockStatement::class))->getNamespaceName()
            || $value instanceof SignalStatement
            || $value instanceof ResignalStatement
            || $value instanceof SignalAssignment
            || $value instanceof GetDiagnosticsStatement
            || $value instanceof DiagnosticsAssignment;
        if (!$isPrinted) {
            return $value->getSql();
        }

        $properties = [];
        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();
            $properties[] = "{$name}: " . self::print($class->getProperty($name)->getValue($value));
        }

        return "{$class->getShortName()}(" . implode(', ', $properties) . ')';
    }

    /**
     * Class and public properties of each node, without the source range
     */
    private static function describe(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::describe(...), $value);
        }

        return $value instanceof Node ? [$value::class => self::describe(get_object_vars($value))] : $value;
    }

}
