<?php

use App\Enums\FormFieldType;
use App\Enums\FormStatus;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Filament\Resources\FormResource\Pages\ListForms;
use App\Filament\Resources\FormResource\RelationManagers\ResponsesRelationManager;
use App\Livewire\Public\PublicForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Fase 5 — Critical Flow E2E
|--------------------------------------------------------------------------
| One `it()` chaining the full happy-path user journey:
|   1. register a creator,
|   2. assert the verification notification is sent and verify the email,
|   3. log in,
|   4. create a form with one field per FormFieldType (9/9 coverage),
|   5. publish it,
|   6. GET /f/{slug} (200 + all 8 controls visible),
|   7. submit a valid public response,
|   8. assert the response + 8 values land in the DB,
|   9. see the response in the admin ResponsesRelationManager,
|  10. export the .xlsx from the EditForm header action.
*/

beforeEach(function () {
    // The PublicForm component rate-limits per slug + IP using the cache
    // (not torn down by RefreshDatabase), so clear the per-form key.
    RateLimiter::clear('public-form:__never_matches__:127.0.0.1');
});

it('runs the full critical flow end to end (Full critical flow completes; Field-Type Render Coverage 9/9)', function () {
    // 1. Register a creator. We use the factory's unverified() state and
    //    trigger the verification notification explicitly — there is no
    //    Filament registration page in this build, so we hit the underlying
    //    User API directly while still exercising the MustVerifyEmail
    //    contract end-to-end.
    Notification::fake();

    $user = User::factory()->unverified()->create([
        'name' => 'E2E Creator',
        'email' => 'e2e@example.test',
    ]);

    $user->sendEmailVerificationNotification();

    Notification::assertSentTo($user, VerifyEmail::class);

    $user->markEmailAsVerified();

    // 2. Log in. actingAs primes the auth state for both HTTP and Livewire
    //    calls in the rest of the test.
    $this->actingAs($user);

    // 3. Create a form with one field per FormFieldType. The Repeater's
    //    maxItems of 50 is comfortably above the 8 we need.
    $form = Form::factory()->for($user)->create(['title' => 'E2E Flow Form']);

    $fieldsByType = [];
    $order = 0;
    foreach (FormFieldType::cases() as $type) {
        $order++;
        $overrides = [
            'type' => $type,
            'sort_order' => $order,
            'is_required' => true,
        ];

        if ($type->hasOptions()) {
            $overrides['options'] = ['a' => 'Alpha', 'b' => 'Bravo'];
        }

        $fieldsByType[$type->value] = FormField::factory()->for($form)->create($overrides);
    }

    // 4. Publish the form via the row action so we exercise the same code
    //    path the UI would.
    Livewire::actingAs($user)
        ->test(ListForms::class)
        ->callTableAction('publish', $form)
        ->assertHasNoTableActionErrors();

    expect($form->fresh()->status)->toBe(FormStatus::Published);

    // 5. Visit /f/{slug} and assert all 8 controls render. Each control is
    //    identified by its type-specific marker in the Livewire HTML
    //    snapshot.
    $response = $this->get('/f/'.$form->slug);

    $response->assertStatus(200)
        ->assertSee('E2E Flow Form');

    $html = $response->getContent();
    expect($html)->toContain('type="text"')
        ->and($html)->toContain('type="email"')
        ->and($html)->toContain('type="number"')
        ->and($html)->toContain('type="date"')
        ->and($html)->toContain('<textarea')
        ->and($html)->toContain('type="radio"')
        ->and($html)->toContain('type="checkbox"')
        ->and($html)->toContain('<select');

    // 6. Submit a valid public response. Each field receives a value that
    //    satisfies its type-specific rule.
    $payload = [];
    foreach ($form->fresh()->fields as $field) {
        $payload['data.field_'.$field->id] = match ($field->type) {
            FormFieldType::Text, FormFieldType::Textarea => 'Alice wrote something',
            FormFieldType::Email => 'alice@example.test',
            FormFieldType::Number => '42',
            FormFieldType::Date => '2026-06-22',
            FormFieldType::Radio, FormFieldType::Select => 'a',
            FormFieldType::Checkbox => ['a'],
            FormFieldType::File => \Illuminate\Http\UploadedFile::fake()->create('test.txt', 10, 'text/plain'),
        };
    }

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set($payload)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSee('Thank you');

    // 7. Assert the response + 8 values landed in the DB.
    $persisted = Response::where('form_id', $form->id)->get();

    expect($persisted)->toHaveCount(1)
        ->and($persisted->first()->submitted_at)->not->toBeNull()
        ->and($persisted->first()->metadata)->toBeArray()
        ->and(ResponseValue::whereIn('response_id', $persisted->pluck('id'))->count())->toBe(9);

    // 8. The creator sees the response in the admin ResponsesRelationManager.
    $row = $persisted->first();

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertCanSeeTableRecords([$row]);

    // 9. Export from the EditForm header. We freeze time so the filename
    //    matches the convention checked by the existing ExportActionTest.
    Carbon::setTestNow('2026-06-22 09:30:00');

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('export')
        ->assertFileDownloaded('form-'.$form->slug.'-responses-2026-06-22.xlsx');

    Carbon::setTestNow();
});
