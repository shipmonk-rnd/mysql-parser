<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * `COMMENT` or `ATTRIBUTE` of CREATE USER and ALTER USER
 *
 * @api
 */
enum UserAttributeType: string
{

    case Comment = 'COMMENT';
    case Attribute = 'ATTRIBUTE';

}
