<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * Information type of SHOW PROFILE
 *
 * @api
 */
enum ProfileType: string
{

    case All = 'ALL';
    case BlockIo = 'BLOCK IO';
    case ContextSwitches = 'CONTEXT SWITCHES';
    case Cpu = 'CPU';
    case Ipc = 'IPC';
    case Memory = 'MEMORY';
    case PageFaults = 'PAGE FAULTS';
    case Source = 'SOURCE';
    case Swaps = 'SWAPS';

}
