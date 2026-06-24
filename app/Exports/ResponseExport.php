<?php

namespace App\Exports;

use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Support\ResponseValueFormatter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Streams a form's responses as a single sheet of an .xlsx file. The
 * header row is the metadata prefix (`#`, `Submitted at`, `IP`,
 * `User agent`) followed by every form field's label in display order
 * (sort_order). Each data row is a Response, mapped through
 * {@see ResponseValueFormatter} so the cell formatting matches the
 * responses panel modal (single source of truth).
 *
 * The eager-loaded `values.formField` relation guarantees the per-cell
 * formatter can resolve the field type without an N+1 query.
 */
final class ResponseExport implements FromCollection, WithHeadings, WithMapping
{
    /**
     * Metadata columns that always come first in the sheet, in order.
     */
    private const METADATA_HEADINGS = ['#', 'Submitted at', 'IP', 'User agent'];

    /**
     * Memoized ordered fields — loaded once, reused across headings()
     * and every map() call so the export does not N+1.
     *
     * @var Collection<int, FormField>|null
     */
    private ?Collection $fieldsCache = null;

    public function __construct(
        public Form $form,
        public ?Carbon $from = null,
        public ?Carbon $to = null,
    ) {}

    /**
     * Build the sheet source: every response for the form, with values and
     * their related field eager-loaded and ordered by submission time.
     *
     * @return Enumerable<int, Response>
     */
    public function collection(): Enumerable
    {
        $query = $this->form->responses()
            ->with(['values.formField'])
            ->orderBy('submitted_at')
            ->orderBy('id');

        if ($this->from !== null) {
            $query->where('submitted_at', '>=', $this->from);
        }

        if ($this->to !== null) {
            $query->where('submitted_at', '<=', $this->to);
        }

        $results = $query->get();
        Log::info('ResponseExport collection', [
            'form_id' => $this->form->id,
            'from' => $this->from?->toDateTimeString(),
            'to' => $this->to?->toDateTimeString(),
            'count' => $results->count(),
        ]);

        return $results;
    }

    /**
     * Header row: metadata prefix + field labels in display order.
     *
     * @return array<int, string>
     */
    public function headings(): array
    {
        return array_merge(
            self::METADATA_HEADINGS,
            $this->orderedFields()->pluck('label')->all(),
        );
    }

    /**
     * Map a single response into a spreadsheet row: metadata cells first,
     * then one formatted cell per field in display order.
     *
     * @return array<int, string>
     */
    public function map(mixed $row): array
    {
        /** @var Response $row */
        $valuesByFieldId = $row->values->keyBy('form_field_id');

        $cells = $this->metadataCells($row);

        foreach ($this->orderedFields() as $field) {
            $value = $valuesByFieldId->get($field->id);
            $cells[] = ResponseValueFormatter::format(
                $field->type,
                $value?->value,
                $field->options ?? [],
            );
        }

        return $cells;
    }

    /**
     * Build the leading metadata cells for a response row: row number,
     * submission timestamp, IP, and user agent.
     *
     * @return array<int, int|string>
     */
    private function metadataCells(Response $response): array
    {
        return [
            $response->id,
            $response->submitted_at?->toDateTimeString() ?? '',
            (string) ($response->metadata['ip'] ?? ''),
            (string) ($response->metadata['user_agent'] ?? ''),
        ];
    }

    /**
     * Lazily load the form's fields in display order (sort_order). The
     * relationship itself enforces the order; the result is memoized so
     * headings() and every map() call share the same query — no N+1.
     *
     * @return Collection<int, FormField>
     */
    private function orderedFields(): Collection
    {
        return $this->fieldsCache ??= $this->form->fields()->get();
    }
}
