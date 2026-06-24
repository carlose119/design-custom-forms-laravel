<?php

namespace App\Exports;

use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Support\ResponseValueFormatter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Streams a form's responses as a CSV file. The header row is the
 * metadata prefix (`#`, `Submitted at`, `IP`, `User agent`) followed
 * by every form field's label in display order (sort_order). Each data
 * row is a Response, mapped through {@see ResponseValueFormatter} so
 * the cell formatting matches the responses panel modal (single source
 * of truth).
 *
 * Uses fputcsv to write directly to php://temp, avoiding any external
 * CSV package dependency.
 */
final class ResponseCsvExport
{
    /**
     * Metadata columns that always come first, in order.
     */
    private const METADATA_HEADINGS = ['#', 'Submitted at', 'IP', 'User agent'];

    /**
     * Memoized ordered fields — loaded once, reused across header
     * building and every row mapping so the export does not N+1.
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
     * Build the CSV content as a string. The output includes a header
     * row and one data row per response.
     */
    public function getCsvContent(): string
    {
        $handle = fopen('php://temp', 'r+');

        // Write header row
        fputcsv($handle, $this->headings());

        // Write data rows
        foreach ($this->responses() as $response) {
            fputcsv($handle, $this->mapResponse($response));
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $content;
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
     * Build the sheet source: every response for the form, with values
     * and their related field eager-loaded and ordered by submission time.
     *
     * @return Collection<int, Response>
     */
    private function responses(): Collection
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
        Log::info('ResponseCsvExport responses', [
            'form_id' => $this->form->id,
            'from' => $this->from?->toDateTimeString(),
            'to' => $this->to?->toDateTimeString(),
            'count' => $results->count(),
        ]);

        return $results;
    }

    /**
     * Map a single response into a CSV row: metadata cells first,
     * then one formatted cell per field in display order.
     *
     * @return array<int, string>
     */
    private function mapResponse(Response $response): array
    {
        $valuesByFieldId = $response->values->keyBy('form_field_id');

        $cells = [
            $response->id,
            $response->submitted_at?->toDateTimeString() ?? '',
            (string) ($response->metadata['ip'] ?? ''),
            (string) ($response->metadata['user_agent'] ?? ''),
        ];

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
     * Lazily load the form's fields in display order (sort_order).
     * Memoized so headings() and every row mapping share the same
     * query — no N+1.
     *
     * @return Collection<int, FormField>
     */
    private function orderedFields(): Collection
    {
        return $this->fieldsCache ??= $this->form->fields()->get();
    }
}
