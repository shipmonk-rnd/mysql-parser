<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * What a statement does. Some kinds cover several statement forms, for example Show, Prepared and Xa.
 * There, the class of the statement or its source text tells the forms apart.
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
            self::UnlockInstance,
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
