<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\Query\WindowSpecification;

/**
 * Function that needs a window, e.g. `ROW_NUMBER() OVER w` or `LAG(a, 1) OVER (ORDER BY b)`
 *
 * @api
 */
final class WindowFunctionCall extends FunctionCall
{

    /**
     * @param string                     $name      upper-case function name
     * @param list<Expression>           $arguments
     * @param NthValueOrigin|null        $origin    FROM clause of NTH_VALUE
     * @param WindowSpecification|string $over      window specification or window name
     */
    public function __construct(
        string $name,
        public readonly array $arguments,
        public readonly ?NthValueOrigin $origin,
        public readonly ?NullTreatment $nullTreatment,
        public readonly WindowSpecification|string $over,
    )
    {
        parent::__construct($name);
    }

    /**
     * @return list<Expression|WindowSpecification>
     */
    public function getChildren(): array
    {
        return $this->over instanceof WindowSpecification
            ? [...$this->arguments, $this->over]
            : $this->arguments;
    }

}
