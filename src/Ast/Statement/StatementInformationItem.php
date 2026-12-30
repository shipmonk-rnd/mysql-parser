<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * Information about the last statement, which GET DIAGNOSTICS without CONDITION reads
 *
 * @api
 */
enum StatementInformationItem: string
{

    /**
     * Number of conditions in the diagnostics area
     */
    case Number = 'NUMBER';
    case RowCount = 'ROW_COUNT';

}
