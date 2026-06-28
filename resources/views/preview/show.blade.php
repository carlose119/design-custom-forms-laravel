<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $translatedTitle ?? 'FormFlow' }} — Preview</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="bg-gray-50 min-h-screen">
    <main class="container mx-auto px-4 py-8 max-w-2xl">
        @php
            $primaryColor = $brandPrimaryColor ?? '#3B82F6';
            $bgColor = $brandBackgroundColor ?? '#FFFFFF';
        @endphp

        <style>
            :root {
                --form-primary-color: {{ $primaryColor }};
                --form-bg-color: {{ $bgColor }};
            }
        </style>

        <div class="bg-blue-50 border border-blue-200 text-blue-700 px-4 py-3 rounded-md mb-4" role="alert">
            <strong class="font-semibold">Preview Mode</strong>
            <p class="text-sm">This is a preview. The form is not accepting submissions.</p>
        </div>

        <article class="bg-white shadow rounded-lg p-4 sm:p-6 space-y-4 sm:space-y-6" style="background-color: var(--form-bg-color)">
            @if(count($availableLocales) > 1)
                <div data-testid="language-switcher" class="flex items-center gap-2 mb-4">
                    <span class="text-sm text-gray-600">Idioma:</span>
                    @foreach($availableLocales as $loc => $label)
                        <span class="px-2 py-1 text-sm rounded {{ $locale === $loc ? 'bg-blue-600 text-white font-semibold' : 'bg-gray-100 text-gray-700' }}">
                            {{ $label }}
                        </span>
                    @endforeach
                </div>
            @endif

            <header>
                @if ($brandLogoUrl ?? null)
                    <img src="{{ $brandLogoUrl }}" alt="Form logo" class="brand-logo h-12 mb-4" data-testid="brand-logo">
                @endif
                <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">{{ $translatedTitle }}</h1>
                @if ($translatedDescription)
                    <p class="mt-1 text-sm sm:text-base text-gray-700">{{ $translatedDescription }}</p>
                @endif
            </header>

            <div class="space-y-4 sm:space-y-6">
                @foreach ($form->fields as $field)
                    @php
                        $fieldLabel = $translatedFieldLabels[$field->id] ?? $field->label;
                        $fieldHelp = $translatedFieldHelpTexts[$field->id] ?? $field->help_text;
                    @endphp

                    <div class="space-y-1">
                        <label for="field-{{ $field->id }}" class="block text-sm sm:text-base font-medium text-gray-900">
                            {{ $fieldLabel }}
                            @if ($field->is_required)
                                <span class="text-red-600" aria-hidden="true">*</span>
                                <span class="sr-only">required</span>
                            @endif
                        </label>

                        @if ($fieldHelp)
                            <p class="text-sm text-gray-600">{{ $fieldHelp }}</p>
                        @endif

                        @switch ($field->type->value)
                            @case ('text')
                                <input id="field-{{ $field->id }}" type="text" disabled
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm bg-gray-50">
                                @break

                            @case ('textarea')
                                <textarea id="field-{{ $field->id }}" rows="4" disabled
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm bg-gray-50"></textarea>
                                @break

                            @case ('email')
                                <input id="field-{{ $field->id }}" type="email" disabled
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm bg-gray-50">
                                @break

                            @case ('number')
                                <input id="field-{{ $field->id }}" type="number" disabled
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm bg-gray-50">
                                @break

                            @case ('date')
                                <input id="field-{{ $field->id }}" type="date" disabled
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm bg-gray-50">
                                @break

                            @case ('radio')
                                <div class="mt-1 space-y-1">
                                    @foreach (($field->options ?? []) as $optKey => $optLabel)
                                        <label class="inline-flex items-center mr-4">
                                            <input type="radio" value="{{ $optKey }}" disabled class="text-indigo-600">
                                            <span class="ml-2 text-sm text-gray-700">{{ $optLabel }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @break

                            @case ('checkbox')
                                <div class="mt-1 space-y-1">
                                    @foreach (($field->options ?? []) as $optKey => $optLabel)
                                        <label class="inline-flex items-center mr-4">
                                            <input type="checkbox" value="{{ $optKey }}" disabled class="rounded text-indigo-600">
                                            <span class="ml-2 text-sm text-gray-700">{{ $optLabel }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @break

                            @case ('select')
                                <select id="field-{{ $field->id }}" disabled
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm bg-gray-50">
                                    <option value="">Select an option</option>
                                    @foreach (($field->options ?? []) as $optKey => $optLabel)
                                        <option value="{{ $optKey }}">{{ $optLabel }}</option>
                                    @endforeach
                                </select>
                                @break

                            @case ('file')
                                <input id="field-{{ $field->id }}" type="file" disabled
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm bg-gray-50">
                                @break
                        @endswitch
                    </div>
                @endforeach
            </div>
        </article>
    </main>
</body>
</html>
