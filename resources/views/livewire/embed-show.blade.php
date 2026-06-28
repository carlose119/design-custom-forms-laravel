<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'FormFlow' }}</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="bg-gray-50 min-h-screen">
    <main class="container mx-auto px-4 py-8 max-w-2xl">
        <livewire:embed-form :slug="$slug" />
    </main>
    <livewire:scripts />
</body>
</html>
