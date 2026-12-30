<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * What a statement does. The kind names the verb of the statement and the type of its object.
 * It does not tell the modifiers, such as IF EXISTS or AND CHAIN. The class of the statement has them, when it has a class of its own.
 *
 * Some kinds cover several verbs on purpose: Handler, Load, Xa, Replication and ServerAdministration.
 * The parser reads only the leading keywords of these statements. Their source text tells them apart.
 *
 * @api
 */
enum StatementKind
{

    case Select;
    case Insert;
    case Replace;
    case Update;
    case Delete;
    case Call;
    case Do;

    /**
     * HANDLER ... OPEN, HANDLER ... READ and HANDLER ... CLOSE
     */
    case Handler;

    /**
     * LOAD DATA and LOAD XML. LOAD INDEX INTO CACHE is LoadIndex.
     */
    case Load;
    case ImportTable;

    case CreateTable;
    case AlterTable;
    case DropTable;
    case RenameTable;
    case TruncateTable;
    case CreateIndex;
    case DropIndex;
    case CreateDatabase;
    case AlterDatabase;
    case DropDatabase;
    case CreateView;
    case AlterView;
    case DropView;
    case CreateTrigger;
    case DropTrigger;
    case CreateFunction;
    case AlterFunction;
    case DropFunction;
    case CreateProcedure;
    case AlterProcedure;
    case DropProcedure;
    case CreateEvent;
    case AlterEvent;
    case DropEvent;

    /**
     * CREATE [UNDO] TABLESPACE
     */
    case CreateTablespace;

    /**
     * ALTER [UNDO] TABLESPACE
     */
    case AlterTablespace;

    /**
     * DROP [UNDO] TABLESPACE
     */
    case DropTablespace;
    case CreateLogfileGroup;
    case AlterLogfileGroup;
    case DropLogfileGroup;
    case CreateServer;
    case AlterServer;
    case DropServer;
    case CreateSpatialReferenceSystem;
    case DropSpatialReferenceSystem;
    case AlterInstance;

    /**
     * SET with at least one assignment of a variable: a user variable, a system variable, a variable of a stored program, or NEW.column in a trigger.
     * The list can also have NAMES and CHARACTER SET, for example `SET NAMES utf8mb4, @a = 1`.
     */
    case SetVariable;

    /**
     * SET [GLOBAL | SESSION | ...] TRANSACTION
     */
    case SetTransaction;

    /**
     * SET NAMES without an assignment of a variable. When the list has NAMES and CHARACTER SET, the first item gives the kind.
     */
    case SetNames;

    /**
     * SET CHARACTER SET and SET CHARSET without an assignment of a variable
     */
    case SetCharacterSet;
    case SetPassword;
    case SetRole;
    case SetDefaultRole;
    case SetResourceGroup;
    case CreateResourceGroup;
    case AlterResourceGroup;
    case DropResourceGroup;

    /**
     * All SHOW statements. The subclasses of ShowStatement tell them apart.
     */
    case Show;

    /**
     * EXPLAIN of a statement (ExplainStatement) or of a connection (ExplainForConnectionStatement)
     */
    case Explain;

    /**
     * Description of a table: `DESCRIBE t`, a GenericStatement
     */
    case Describe;
    case Help;
    case Use;
    case Kill;

    /**
     * START TRANSACTION and BEGIN [WORK]. BEGIN ... END of a stored program is Block.
     * The server first commits an open transaction.
     */
    case StartTransaction;

    /**
     * COMMIT, also COMMIT AND CHAIN, which starts a new transaction after the commit
     * With RELEASE, the server closes the connection.
     * The system variable completion_type changes the plain form: 1 adds AND CHAIN, 2 adds RELEASE.
     * AND NO CHAIN overrides the value 1, and NO RELEASE overrides the value 2.
     * The tree does not hold CHAIN and RELEASE. Read them from the source text.
     */
    case Commit;

    /**
     * ROLLBACK of the whole transaction, also ROLLBACK AND CHAIN, which starts a new transaction after the rollback
     * RELEASE and completion_type have the same effect as for Commit. The tree does not hold CHAIN and RELEASE.
     */
    case Rollback;
    case Savepoint;

    /**
     * ROLLBACK TO [SAVEPOINT]. The transaction stays open.
     */
    case RollbackToSavepoint;
    case ReleaseSavepoint;

    /**
     * All XA statements. The kind does not tell if the statement starts or ends a transaction.
     * A caller that tracks transactions must read the source text:
     * - XA START and XA BEGIN start a transaction.
     * - XA COMMIT and XA ROLLBACK end it, also XA COMMIT ... ONE PHASE.
     * - XA PREPARE ends it for the session. When xa_detach_on_prepare is OFF, the session keeps it until XA COMMIT or XA ROLLBACK.
     * - XA END and XA RECOVER do not start or end a transaction.
     */
    case Xa;
    case LockTables;
    case UnlockTables;
    case LockInstance;
    case UnlockInstance;
    case Prepare;
    case Execute;

    /**
     * DEALLOCATE PREPARE and DROP PREPARE
     */
    case Deallocate;
    case AnalyzeTable;
    case CheckTable;
    case ChecksumTable;
    case OptimizeTable;
    case RepairTable;
    case CacheIndex;

    /**
     * LOAD INDEX INTO CACHE
     */
    case LoadIndex;
    case CreateUser;

    /**
     * ALTER USER, also its forms with DEFAULT ROLE and with a registration of a factor
     */
    case AlterUser;
    case DropUser;
    case RenameUser;
    case CreateRole;
    case DropRole;

    /**
     * GRANT of privileges, of roles and of PROXY
     */
    case Grant;

    /**
     * REVOKE of privileges, of roles, of PROXY and of ALL PRIVILEGES, GRANT OPTION
     */
    case Revoke;

    /**
     * CHANGE, PURGE, START and STOP of replication: replicas, logs and GROUP_REPLICATION
     */
    case Replication;

    /**
     * FLUSH, RESET, INSTALL, UNINSTALL, SHUTDOWN, RESTART, CLONE and BINLOG
     */
    case ServerAdministration;
    case Signal;
    case Resignal;
    case GetDiagnostics;

    /**
     * BEGIN ... END in a stored program. BEGIN outside of a stored program is StartTransaction.
     * The DECLARE statements of the block are not nodes. The parts of the block hold their data types, expressions, queries and handler statements.
     */
    case Block;
    case If;
    case Case;
    case Loop;
    case Repeat;
    case While;
    case Leave;
    case Iterate;
    case Return;
    case OpenCursor;
    case FetchCursor;
    case CloseCursor;

    /**
     * Statements that change schema objects: tables, indexes, databases, views, stored programs, ...
     * The server commits the open transaction before it runs them.
     * Statement::isDdl() also checks the statement: CREATE TEMPORARY TABLE and DROP TEMPORARY TABLE are not DDL.
     * The server also commits before some other kinds, e.g. GRANT, LOCK TABLES or FLUSH. These kinds are not DDL.
     */
    public function isDdl(): bool
    {
        return match ($this) {
            self::ImportTable,
            self::CreateTable,
            self::AlterTable,
            self::DropTable,
            self::RenameTable,
            self::TruncateTable,
            self::CreateIndex,
            self::DropIndex,
            self::CreateDatabase,
            self::AlterDatabase,
            self::DropDatabase,
            self::CreateView,
            self::AlterView,
            self::DropView,
            self::CreateTrigger,
            self::DropTrigger,
            self::CreateFunction,
            self::AlterFunction,
            self::DropFunction,
            self::CreateProcedure,
            self::AlterProcedure,
            self::DropProcedure,
            self::CreateEvent,
            self::AlterEvent,
            self::DropEvent,
            self::CreateTablespace,
            self::AlterTablespace,
            self::DropTablespace,
            self::CreateLogfileGroup,
            self::AlterLogfileGroup,
            self::DropLogfileGroup,
            self::CreateServer,
            self::AlterServer,
            self::DropServer,
            self::CreateSpatialReferenceSystem,
            self::DropSpatialReferenceSystem,
            self::AlterInstance => true,
            self::Select,
            self::Insert,
            self::Replace,
            self::Update,
            self::Delete,
            self::Call,
            self::Do,
            self::Handler,
            self::Load,
            self::SetVariable,
            self::SetTransaction,
            self::SetNames,
            self::SetCharacterSet,
            self::SetPassword,
            self::SetRole,
            self::SetDefaultRole,
            self::SetResourceGroup,
            self::CreateResourceGroup,
            self::AlterResourceGroup,
            self::DropResourceGroup,
            self::Show,
            self::Explain,
            self::Describe,
            self::Help,
            self::Use,
            self::Kill,
            self::StartTransaction,
            self::Commit,
            self::Rollback,
            self::Savepoint,
            self::RollbackToSavepoint,
            self::ReleaseSavepoint,
            self::Xa,
            self::LockTables,
            self::UnlockTables,
            self::LockInstance,
            self::UnlockInstance,
            self::Prepare,
            self::Execute,
            self::Deallocate,
            self::AnalyzeTable,
            self::CheckTable,
            self::ChecksumTable,
            self::OptimizeTable,
            self::RepairTable,
            self::CacheIndex,
            self::LoadIndex,
            self::CreateUser,
            self::AlterUser,
            self::DropUser,
            self::RenameUser,
            self::CreateRole,
            self::DropRole,
            self::Grant,
            self::Revoke,
            self::Replication,
            self::ServerAdministration,
            self::Signal,
            self::Resignal,
            self::GetDiagnostics,
            self::Block,
            self::If,
            self::Case,
            self::Loop,
            self::Repeat,
            self::While,
            self::Leave,
            self::Iterate,
            self::Return,
            self::OpenCursor,
            self::FetchCursor,
            self::CloseCursor => false,
        };
    }

}
