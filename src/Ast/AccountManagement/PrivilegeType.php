<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * Static privilege of GRANT and REVOKE. A dynamic privilege, e.g. `BACKUP_ADMIN`, is a DynamicPrivilege.
 *
 * @api
 */
enum PrivilegeType: string
{

    case Alter = 'ALTER';
    case AlterRoutine = 'ALTER ROUTINE';
    case Create = 'CREATE';
    case CreateRole = 'CREATE ROLE';
    case CreateRoutine = 'CREATE ROUTINE';
    case CreateTablespace = 'CREATE TABLESPACE';
    case CreateTemporaryTables = 'CREATE TEMPORARY TABLES';
    case CreateUser = 'CREATE USER';
    case CreateView = 'CREATE VIEW';
    case Delete = 'DELETE';
    case Drop = 'DROP';
    case DropRole = 'DROP ROLE';
    case Event = 'EVENT';
    case Execute = 'EXECUTE';
    case File = 'FILE';
    case GrantOption = 'GRANT OPTION';
    case Index = 'INDEX';
    case Insert = 'INSERT';
    case LockTables = 'LOCK TABLES';
    case Process = 'PROCESS';
    case References = 'REFERENCES';
    case Reload = 'RELOAD';
    case ReplicationClient = 'REPLICATION CLIENT';
    case ReplicationSlave = 'REPLICATION SLAVE';
    case Select = 'SELECT';
    case ShowDatabases = 'SHOW DATABASES';
    case ShowView = 'SHOW VIEW';
    case Shutdown = 'SHUTDOWN';
    case Super = 'SUPER';
    case Trigger = 'TRIGGER';
    case Update = 'UPDATE';
    case Usage = 'USAGE';

}
