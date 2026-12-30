<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * Information about one condition. SIGNAL and RESIGNAL set it, and GET DIAGNOSTICS CONDITION reads it.
 *
 * @api
 */
enum ConditionInformationItem: string
{

    /**
     * Only for GET DIAGNOSTICS. SIGNAL sets this value with its SQLSTATE condition.
     */
    case ReturnedSqlState = 'RETURNED_SQLSTATE';
    case ClassOrigin = 'CLASS_ORIGIN';
    case SubclassOrigin = 'SUBCLASS_ORIGIN';
    case ConstraintCatalog = 'CONSTRAINT_CATALOG';
    case ConstraintSchema = 'CONSTRAINT_SCHEMA';
    case ConstraintName = 'CONSTRAINT_NAME';
    case CatalogName = 'CATALOG_NAME';
    case SchemaName = 'SCHEMA_NAME';
    case TableName = 'TABLE_NAME';
    case ColumnName = 'COLUMN_NAME';
    case CursorName = 'CURSOR_NAME';
    case MessageText = 'MESSAGE_TEXT';
    case MySqlErrno = 'MYSQL_ERRNO';

}
