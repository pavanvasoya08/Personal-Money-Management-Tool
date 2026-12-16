<?php

namespace App\Services\Exports;

/**
 * What an export contains, independent of its format: a title, a subtitle (the period), and sections of rows.
 * Column types: text, money (decimal string, INR), percent (one-decimal string), count. Built from the same
 * report services as the screens, so a file always matches the page it came from.
 */
final class ExportDocument
{
    /** @var list<array{title: string, columns: list<array{0: string, 1: string}>, rows: list<list<mixed>>, note: ?string}> */
    public array $sections = [];

    public function __construct(public readonly string $title, public readonly string $subtitle) {}

    /**
     * @param  list<array{0: string, 1: string}>  $columns  [label, type]
     * @param  list<list<mixed>>  $rows
     */
    public function section(string $title, array $columns, array $rows, ?string $note = null): self
    {
        $this->sections[] = ['title' => $title, 'columns' => $columns, 'rows' => $rows, 'note' => $note];

        return $this;
    }
}
