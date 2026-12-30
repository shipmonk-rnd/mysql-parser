<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

/**
 * What the stored program does after the statement of a HandlerDeclaration
 *
 * @api
 */
enum HandlerAction: string
{

    /**
     * The program continues after the statement that raised the condition.
     */
    case Continue = 'CONTINUE';

    /**
     * The program leaves the block that contains the declaration.
     */
    case Exit = 'EXIT';

}
