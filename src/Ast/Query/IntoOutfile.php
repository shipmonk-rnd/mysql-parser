<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * `INTO OUTFILE 'file' [CHARACTER SET charset] [FIELDS ...] [LINES ...]`
 *
 * @api
 */
final class IntoOutfile extends IntoClause
{

    public function __construct(
        public readonly string $fileName,
        public readonly ?string $charset,
        public readonly ?FieldOptions $fields,
        public readonly ?LineOptions $lines,
    )
    {
    }

    /**
     * @return list<FieldOptions|LineOptions>
     */
    public function getChildren(): array
    {
        return self::collect($this->fields, $this->lines);
    }

}
