<div class="flex flex-col items-center gap-4">
    <p class="text-sm text-gray-600 dark:text-gray-400 text-center">
        Scan this QR code with a mobile device to open the form, or download it to print on flyers and posters.
    </p>

    {{-- QR code (inline SVG, 300x300 from QrCodeGenerator) --}}
    <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white">
        {!! $svg !!}
    </div>

    {{-- Public URL, read-only so a creator can copy/paste it --}}
    <div class="w-full">
        <label for="qr-code-public-url" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">
            Public URL
        </label>
        <input
            id="qr-code-public-url"
            type="text"
            readonly
            value="{{ $url }}"
            class="w-full rounded-lg border-gray-300 bg-gray-50 text-sm font-mono text-gray-700 focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-200"
            onclick="this.select()"
        >
    </div>

    {{-- Download affordance — data URI keeps it self-contained, no extra route --}}
    <div class="flex w-full justify-end gap-2">
        <a
            href="{{ $dataUri }}"
            download="{{ $filename }}"
            class="fi-btn inline-flex items-center justify-center gap-1.5 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900"
        >
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
            </svg>
            <span>Download SVG</span>
        </a>
    </div>
</div>
