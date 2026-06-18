<?php

use App\Models\Form;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('scopes every form ability to the owning creator (Cross-creator denied)', function (string $ability) {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $form = Form::factory()->for($owner)->create();

    expect(Gate::forUser($owner)->allows($ability, $form))->toBeTrue()
        ->and(Gate::forUser($intruder)->allows($ability, $form))->toBeFalse();
})->with([
    'view' => ['view'],
    'update' => ['update'],
    'delete' => ['delete'],
    'duplicate' => ['duplicate'],
]);

it('denies a creator access to another creator form symmetrically', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $aForm = Form::factory()->for($a)->create();
    $bForm = Form::factory()->for($b)->create();

    expect(Gate::forUser($a)->denies('view', $bForm))->toBeTrue()
        ->and(Gate::forUser($a)->denies('update', $bForm))->toBeTrue()
        ->and(Gate::forUser($a)->denies('delete', $bForm))->toBeTrue()
        ->and(Gate::forUser($a)->denies('duplicate', $bForm))->toBeTrue()
        ->and(Gate::forUser($b)->denies('update', $aForm))->toBeTrue();
});
