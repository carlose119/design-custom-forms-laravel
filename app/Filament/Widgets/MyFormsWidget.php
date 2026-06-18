<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

/**
 * Placeholder "My Forms" dashboard widget.
 *
 * Renders an empty-state until the Form resource is introduced in Fase 1.
 * Auto-discovered by the admin panel via `->discoverWidgets(...)`.
 */
class MyFormsWidget extends Widget
{
    protected static ?int $sort = -3;

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.widgets.my-forms';
}
