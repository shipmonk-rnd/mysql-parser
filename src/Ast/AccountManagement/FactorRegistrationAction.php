<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * Registration step of a multifactor authentication device in ALTER USER
 *
 * @api
 */
enum FactorRegistrationAction: string
{

    case InitiateRegistration = 'INITIATE REGISTRATION';
    case Unregister = 'UNREGISTER';
    case FinishRegistration = 'FINISH REGISTRATION';

}
