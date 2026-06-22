<?php

namespace App\Filament\Pages;

use App\Filament\Resources\FormResource;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * Panel landing page that renders the creator's Form Resource list (or its
 * empty state) instead of the Fase 0 placeholder widget. The table reuses the
 * FormResource configuration so scoping, columns and actions stay identical to
 * the dedicated /admin/forms list.
 */
class Dashboard extends BaseDashboard implements HasTable
{
    use InteractsWithTable;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return FormResource::table($table)
            ->query(fn () => FormResource::getEloquentQuery());
    }
}
