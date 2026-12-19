<?php

namespace App\Support\Lists;

/**
 * A list ready for screen, XLSX, CSV or PDF. Marked cells changed since the last event (SF15).
 */
class ListTable
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     * @param  array<string, true>  $marks  "row:column"
     * @param  string|null  $empty  why there are no rows, instead of "No entries."
     * @param  list<string>  $notes  what stands below the list, e.g. how many have not answered yet
     */
    public function __construct(
        public readonly string $title,
        public readonly array $headers,
        public readonly array $rows,
        public readonly bool $confidential = false,
        public readonly array $marks = [],
        private ?string $empty = null,
        public readonly array $notes = [],
    ) {}

    /** The same list with another reason for having no rows. */
    public function because(string $empty): static
    {
        $list = clone $this;
        $list->empty = $empty;

        return $list;
    }

    /** What stands there instead of rows. */
    public function emptyText(): string
    {
        return $this->empty ?? (string) __('lists.empty');
    }

    public function marked(int $row, int $column): bool
    {
        return isset($this->marks[$row.':'.$column]);
    }
}
