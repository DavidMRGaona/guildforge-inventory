<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services\Import;

use Modules\Inventory\Domain\Enums\ImportColumn;

/**
 * Which column each header of a file names, and what is wrong with the header as a whole
 */
final readonly class ItemImportHeaders
{
    /**
     * @param  array<string, string>  $headers  column code → header of the file
     * @param  list<ImportColumn>  $missing  required columns without a header, in the template's order
     * @param  list<string>  $repeated  headers naming a column an earlier header names
     * @param  list<string>  $unknown  headers naming no column
     */
    private function __construct(
        public array $headers,
        public array $missing,
        public array $repeated,
        public array $unknown,
    ) {}

    /**
     * @param  list<string>  $headers  in the order of the file
     */
    public static function resolve(array $headers): self
    {
        $found = [];
        $repeated = [];
        $unknown = [];

        foreach ($headers as $header) {
            $column = ItemImportNames::columnFor($header);

            if (! $column instanceof ImportColumn) {
                $unknown[] = $header;
            } elseif (isset($found[$column->value])) {
                $repeated[] = $header;
            } else {
                $found[$column->value] = $header;
            }
        }

        $missing = array_values(array_filter(
            ImportColumn::cases(),
            static fn (ImportColumn $column): bool => $column->isRequired() && ! isset($found[$column->value]),
        ));

        return new self($found, $missing, $repeated, $unknown);
    }

    /**
     * Whether the rows can be read at all: every required column, each named once
     */
    public function areUsable(): bool
    {
        return $this->missing === [] && $this->repeated === [];
    }

    public function headerOf(ImportColumn $column): ?string
    {
        return $this->headers[$column->value] ?? null;
    }
}
