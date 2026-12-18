<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * `REQUIRE NONE`, `REQUIRE SSL` or `REQUIRE X509`
 *
 * @api
 */
enum TlsRequirementType: string
{

    case None = 'NONE';
    case Ssl = 'SSL';
    case X509 = 'X509';

}
