<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * `left UNION|EXCEPT|INTERSECT [ALL|DISTINCT] right`
 *
 * @api
 */
final class SetOperation extends QueryBody
{

    public function __construct(
        public readonly QueryBody $left,
        public readonly SetOperator $operator,
        public readonly ?SetQuantifier $quantifier,
        public readonly QueryBody $right,
    )
    {
    }

    /**
     * @return list<QueryBody>
     */
    public function getChildren(): array
    {
        return [$this->left, $this->right];
    }

}
