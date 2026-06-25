<?php

namespace App\Filament\Resources\FormResource\Pages;

use App\Filament\Resources\FormResource;
use App\Models\FormField;
use App\Models\FormTemplate;
use Filament\Resources\Pages\CreateRecord;

class CreateForm extends CreateRecord
{
    protected static string $resource = FormResource::class;

    /**
     * Apply a template's fields to the form repeater.
     * Called from the frontend when a template is selected, or from tests.
     */
    public function applyTemplate(): void
    {
        $templateId = $this->data['template_id'] ?? null;

        if ($templateId === null) {
            return;
        }

        $template = FormTemplate::active()->find($templateId);

        if ($template === null) {
            return;
        }

        // Hydrate the repeater with the template's field definitions
        $this->form->fill([
            'fields' => $template->fields_schema,
        ]);
    }

    /**
     * Assign the authenticated creator as the owner of the new form (RNF-13).
     * Strip template_id since it is not a database column.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['user_id'] = auth()->id();
        unset($data['template_id']);

        return $data;
    }
}
