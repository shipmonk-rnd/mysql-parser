<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Server;

use PDOException;
use function is_int;

final class ServerErrors
{

    public const PARSE_ERROR = 1_064;

    private const FIRST_CLIENT_ERROR = 2_000;

    private const LAST_CLIENT_ERROR = 2_999;

    /**
     * Error code of the server. An error of the client or of the connection is not an answer of the server, thus it goes on to the test.
     *
     * @throws PDOException
     */
    public static function getCode(PDOException $e): int
    {
        $code = $e->errorInfo[1] ?? null;
        if (!is_int($code) || ($code >= self::FIRST_CLIENT_ERROR && $code <= self::LAST_CLIENT_ERROR)) {
            throw $e;
        }

        return $code;
    }

}
