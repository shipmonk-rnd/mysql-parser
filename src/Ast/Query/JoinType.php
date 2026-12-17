<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * Join operator as written, without the optional words `OUTER` and, after `NATURAL`, `INNER`.
 * The server gives `JOIN`, `INNER JOIN` and `CROSS JOIN` the same meaning.
 *
 * @api
 */
enum JoinType: string
{

    case Join = 'JOIN';
    case Inner = 'INNER JOIN';
    case Cross = 'CROSS JOIN';
    case Straight = 'STRAIGHT_JOIN';
    case Left = 'LEFT JOIN';
    case Right = 'RIGHT JOIN';
    case Natural = 'NATURAL JOIN';
    case NaturalLeft = 'NATURAL LEFT JOIN';
    case NaturalRight = 'NATURAL RIGHT JOIN';

}
