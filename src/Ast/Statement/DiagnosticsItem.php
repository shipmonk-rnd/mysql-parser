<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * Item of the diagnostics area in SIGNAL, RESIGNAL and GET DIAGNOSTICS.
 * SIGNAL sets condition items. GET DIAGNOSTICS also reads RETURNED_SQLSTATE and the statement items NUMBER and ROW_COUNT.
 *
 * @api
 */
enum DiagnosticsItem: string
{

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
    case ReturnedSqlState = 'RETURNED_SQLSTATE';
    case Number = 'NUMBER';
    case RowCount = 'ROW_COUNT';

}
