<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * @api
 */
enum TableOptionValueKind
{

    case String;
    case Number;

    /**
     * Identifier: engine name, character set, collation, tablespace
     */
    case Name;

    /**
     * Keyword: value of ROW_FORMAT, INSERT_METHOD and STORAGE, DEFAULT, NULL
     */
    case Keyword;

    /**
     * Table list of the UNION option
     */
    case TableList;

    /**
     * Option without a value: START TRANSACTION
     */
    case None;

}
