<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * Attribute of the certificate in `REQUIRE SUBJECT ... ISSUER ... CIPHER ...`
 *
 * @api
 */
enum TlsAttributeType: string
{

    case Subject = 'SUBJECT';
    case Issuer = 'ISSUER';
    case Cipher = 'CIPHER';

}
