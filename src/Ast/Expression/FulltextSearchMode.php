<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Search modifier of `MATCH ... AGAINST`
 *
 * @api
 */
enum FulltextSearchMode: string
{

    /**
     * The server also uses this mode when the modifier is not given
     */
    case NaturalLanguage = 'IN NATURAL LANGUAGE MODE';

    /**
     * `WITH QUERY EXPANSION` or `IN NATURAL LANGUAGE MODE WITH QUERY EXPANSION`
     */
    case QueryExpansion = 'WITH QUERY EXPANSION';

    case Boolean = 'IN BOOLEAN MODE';

}
