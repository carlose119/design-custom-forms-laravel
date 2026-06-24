<?php

namespace App\Filament\Resources\FormResource\Pages;

use App\Filament\Resources\FormResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditForm extends EditRecord
{
    protected static string $resource = FormResource::class;

    protected function getHeaderActions(): array
    {
        return [
            FormResource::previewAction(),
            FormResource::exportResponsesAction(),
            FormResource::publishAction(),
            FormResource::pauseAction(),
            FormResource::closeAction(),
            DeleteAction::make(),
        ];
    }
}
