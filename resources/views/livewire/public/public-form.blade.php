<div>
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

    @if ($submitted)
        <section data-testid="thank-you" class="bg-white shadow rounded-lg p-4 sm:p-6 text-center">
            <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">Thank you</h1>
            <p class="mt-2 text-sm sm:text-base text-gray-700">Your response has been recorded.</p>
        </section>
    @elseif ($notAvailable)
        <section data-testid="not-available" class="bg-white shadow rounded-lg p-4 sm:p-6 text-center">
            <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">Form not available</h1>
            <p class="mt-2 text-sm sm:text-base text-gray-700">{{ $form->closure_message ?? 'This form is not currently accepting responses.' }}</p>
        </section>
    @elseif ($availabilityState === 'not_yet_open')
        <section data-testid="not-yet-open" class="bg-white shadow rounded-lg p-4 sm:p-6 text-center">
            <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">Not yet open</h1>
            <p class="mt-2 text-sm sm:text-base text-gray-700">{{ $form->closure_message ?? 'This form is not yet open.' }}</p>
        </section>
    @elseif ($availabilityState === 'window_closed')
        <section data-testid="window-closed" class="bg-white shadow rounded-lg p-4 sm:p-6 text-center">
            <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">Form closed</h1>
            <p class="mt-2 text-sm sm:text-base text-gray-700">{{ $form->closure_message ?? 'This form is closed.' }}</p>
        </section>
    @elseif ($availabilityState === 'cupo_reached')
        <section data-testid="cupo-reached" class="bg-white shadow rounded-lg p-4 sm:p-6 text-center">
            <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">Response limit reached</h1>
            <p class="mt-2 text-sm sm:text-base text-gray-700">{{ $form->closure_message ?? 'This form has reached its response limit.' }}</p>
        </section>
    @elseif ($hasSubmitted ?? false)
        <section data-testid="already-submitted" class="bg-white shadow rounded-lg p-4 sm:p-6 text-center">
            <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">Ya has enviado una respuesta</h1>
            <p class="mt-2 text-sm sm:text-base text-gray-700">Gracias por tu participación.</p>
        </section>
    @else
        @if($preview)
            <div class="bg-blue-50 border border-blue-200 text-blue-700 px-4 py-3 rounded-md mb-4" role="alert">
                <strong class="font-semibold">Preview Mode</strong>
                <p class="text-sm">This is a preview. The form is not accepting submissions.</p>
            </div>
        @endif
        <article class="bg-white shadow rounded-lg p-4 sm:p-6 space-y-4 sm:space-y-6" style="background-color: var(--form-bg-color)">
            @if(count($availableLocales) > 1)
                <div data-testid="language-switcher" class="flex items-center gap-2 mb-4">
                    <span class="text-sm text-gray-600">Idioma:</span>
                    @foreach($availableLocales as $loc => $label)
                        <button
                            type="button"
                            wire:click="switchLocale('{{ $loc }}')"
                            class="px-2 py-1 text-sm rounded {{ $locale === $loc ? 'bg-blue-600 text-white font-semibold' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}"
                        >
                            {{ $label }}
                        </button>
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

            <form wire:submit="submit" class="space-y-4 sm:space-y-6">
                @foreach ($form->fields as $field)
                    @php
                        $inputKey = "data.field_{$field->id}";
                        $isVisible = $fieldVisibility[$field->id] ?? true;
                        $fieldLabel = $translatedFieldLabels[$field->id] ?? $field->label;
                        $fieldHelp = $translatedFieldHelpTexts[$field->id] ?? $field->help_text;
                    @endphp

                    @if($isVisible)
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
                                <input
                                    id="field-{{ $field->id }}"
                                    type="text"
                                    wire:model="{{ $inputKey }}"
                                    wire:change="evaluateConditions"
                                    aria-required="{{ $field->is_required ? 'true' : 'false' }}"
                                    @error($inputKey) aria-invalid="true" aria-describedby="error-{{ $field->id }}" @enderror
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                @break

                            @case ('textarea')
                                <textarea
                                    id="field-{{ $field->id }}"
                                    wire:model="{{ $inputKey }}"
                                    wire:change="evaluateConditions"
                                    rows="4"
                                    aria-required="{{ $field->is_required ? 'true' : 'false' }}"
                                    @error($inputKey) aria-invalid="true" aria-describedby="error-{{ $field->id }}" @enderror
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                ></textarea>
                                @break

                            @case ('email')
                                <input
                                    id="field-{{ $field->id }}"
                                    type="email"
                                    wire:model="{{ $inputKey }}"
                                    wire:change="evaluateConditions"
                                    aria-required="{{ $field->is_required ? 'true' : 'false' }}"
                                    @error($inputKey) aria-invalid="true" aria-describedby="error-{{ $field->id }}" @enderror
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                @break

                            @case ('number')
                                <input
                                    id="field-{{ $field->id }}"
                                    type="number"
                                    wire:model="{{ $inputKey }}"
                                    wire:change="evaluateConditions"
                                    aria-required="{{ $field->is_required ? 'true' : 'false' }}"
                                    @error($inputKey) aria-invalid="true" aria-describedby="error-{{ $field->id }}" @enderror
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                @break

                            @case ('date')
                                <input
                                    id="field-{{ $field->id }}"
                                    type="date"
                                    wire:model="{{ $inputKey }}"
                                    wire:change="evaluateConditions"
                                    aria-required="{{ $field->is_required ? 'true' : 'false' }}"
                                    @error($inputKey) aria-invalid="true" aria-describedby="error-{{ $field->id }}" @enderror
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                @break

                            @case ('radio')
                                <div class="mt-1 space-y-1">
                                    @foreach (($field->options ?? []) as $optKey => $optLabel)
                                        <label class="inline-flex items-center mr-4">
                                            <input
                                                type="radio"
                                                value="{{ $optKey }}"
                                                wire:model="{{ $inputKey }}"
                                                wire:change="evaluateConditions"
                                                aria-required="{{ $field->is_required ? 'true' : 'false' }}"
                                                @error($inputKey) aria-invalid="true" aria-describedby="error-{{ $field->id }}" @enderror
                                                class="text-indigo-600 focus:ring-indigo-500"
                                            >
                                            <span class="ml-2 text-sm text-gray-700">{{ $optLabel }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @break

                            @case ('checkbox')
                                <div class="mt-1 space-y-1">
                                    @foreach (($field->options ?? []) as $optKey => $optLabel)
                                        <label class="inline-flex items-center mr-4">
                                            <input
                                                type="checkbox"
                                                value="{{ $optKey }}"
                                                wire:model="{{ $inputKey }}"
                                                wire:change="evaluateConditions"
                                                aria-required="{{ $field->is_required ? 'true' : 'false' }}"
                                                @error($inputKey) aria-invalid="true" aria-describedby="error-{{ $field->id }}" @enderror
                                                class="rounded text-indigo-600 focus:ring-indigo-500"
                                            >
                                            <span class="ml-2 text-sm text-gray-700">{{ $optLabel }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @break

                            @case ('select')
                                <select
                                    id="field-{{ $field->id }}"
                                    wire:model="{{ $inputKey }}"
                                    wire:change="evaluateConditions"
                                    aria-required="{{ $field->is_required ? 'true' : 'false' }}"
                                    @error($inputKey) aria-invalid="true" aria-describedby="error-{{ $field->id }}" @enderror
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                    <option value="">Select an option</option>
                                    @foreach (($field->options ?? []) as $optKey => $optLabel)
                                        <option value="{{ $optKey }}">{{ $optLabel }}</option>
                                    @endforeach
                                </select>
                                @break

                            @case ('file')
                                <input
                                    id="field-{{ $field->id }}"
                                    type="file"
                                    wire:model="{{ $inputKey }}"
                                    @if(!empty($field->allowed_mimes)) accept="{{ implode(',', $field->allowed_mimes) }}" @endif
                                    aria-required="{{ $field->is_required ? 'true' : 'false' }}"
                                    @error($inputKey) aria-invalid="true" aria-describedby="error-{{ $field->id }}" @enderror
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm sm:text-base shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                >
                                @break
                        @endswitch

                        @error($inputKey)
                            <p id="error-{{ $field->id }}" role="alert" class="text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    @endif
                @endforeach

                @if(! $preview)
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:target="submit"
                        class="inline-flex justify-center rounded-md border border-transparent px-4 py-2 text-sm sm:text-base font-medium text-white shadow-sm focus:outline-none focus:ring-2 focus:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed"
                        style="background-color: var(--form-primary-color)"
                    >
                        <span wire:loading.remove wire:target="submit">Submit</span>
                        <span wire:loading wire:target="submit">Submitting...</span>
                    </button>
                @endif
            </form>
        </article>
    @endif
</div>
