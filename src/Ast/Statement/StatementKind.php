<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * What a statement does. Several statement forms share one kind where no caller needs to tell them apart.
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
    case Handler;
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
    case Tablespace;
    case LogfileGroup;
    case Server;
    case SpatialReferenceSystem;
    case AlterInstance;

    case Set;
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
     * START TRANSACTION and BEGIN [WORK]. The block BEGIN ... END of a stored program is Compound.
     */
    case StartTransaction;

    /**
     * COMMIT, also COMMIT AND CHAIN, which starts a new transaction after the commit
     */
    case Commit;

    /**
     * ROLLBACK of the whole transaction, also ROLLBACK AND CHAIN, which starts a new transaction after the rollback
     */
    case Rollback;
    case Savepoint;

    /**
     * ROLLBACK TO [SAVEPOINT]. The transaction stays open.
     */
    case RollbackToSavepoint;
    case ReleaseSavepoint;

    /**
     * All XA statements: XA START, XA END, XA PREPARE, XA COMMIT, XA ROLLBACK, XA RECOVER
     */
    case Xa;
    case LockTables;
    case UnlockTables;
    case LockInstance;
    case Prepared;
    case TableMaintenance;
    case UserManagement;
    case Replication;
    case ServerAdministration;
    case Diagnostics;

    /**
     * Statement of a stored program: BEGIN ... END, IF, LOOP, DECLARE, RETURN, ...
     */
    case Compound;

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
            self::Tablespace,
            self::LogfileGroup,
            self::Server,
            self::SpatialReferenceSystem,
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
            self::Set,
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
            self::Prepared,
            self::TableMaintenance,
            self::UserManagement,
            self::Replication,
            self::ServerAdministration,
            self::Diagnostics,
            self::Compound => false,
        };
    }

}
