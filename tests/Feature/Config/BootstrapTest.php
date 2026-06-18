<?php

it('locks Laravel 13, Filament v5, Livewire v4, and Pest v4 in composer.lock', function () {
    $lock = json_decode((string) file_get_contents(base_path('composer.lock')), true);
    $packages = array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []);

    $version = static fn (string $name): ?string => collect($packages)
        ->firstWhere('name', $name)['version'] ?? null;

    expect($version('laravel/framework'))->toStartWith('v13.')
        ->and($version('filament/filament'))->toStartWith('v5.')
        ->and($version('livewire/livewire'))->toStartWith('v4.')
        ->and($version('pestphp/pest'))->toStartWith('v4.')
        ->and($version('pestphp/pest-plugin-laravel'))->toStartWith('v4.');
});

it('uses the MariaDB (mysql) database connection', function () {
    expect(config('database.default'))->toBe('mysql')
        ->and((string) file_get_contents(base_path('.env')))->toContain('DB_CONNECTION=mysql');
});

it('does not install Breeze or Fortify', function () {
    $lock = json_decode((string) file_get_contents(base_path('composer.lock')), true);
    $packages = array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []);

    $names = collect($packages)->pluck('name')->all();

    expect($names)->not->toContain('laravel/breeze')
        ->and($names)->not->toContain('laravel/fortify');
});

it('flips strict_tdd on and sets the test command in openspec config', function () {
    $config = (string) file_get_contents(base_path('openspec/config.yaml'));

    expect($config)->toContain('strict_tdd: true')
        ->and($config)->toContain('test_command: php artisan test');
});
