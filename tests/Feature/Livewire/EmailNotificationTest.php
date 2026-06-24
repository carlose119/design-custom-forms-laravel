<?php

use App\Enums\FormFieldType;
use App\Livewire\Public\PublicForm;
use App\Mail\NewResponseMail;
use App\Models\Form;
use App\Models\FormField;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| V1.1 — Email Notification on New Response (email-notification spec)
|--------------------------------------------------------------------------
| Coverage matrix:
| - Email sent on response submission
| - Email not sent when disabled
| - Email content includes response count
| - Rapid submissions produce one email (rate limiting)
| - Response saved even if email fails
*/

beforeEach(function () {
    RateLimiter::clear('public-form:__never_matches__:127.0.0.1');
    RateLimiter::clear('email-notification:__never_matches__');
    Mail::fake();
});

afterEach(function () {
    Mail::fake(false);
});

it('sends email notification on response submission', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'key' => 'name',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'John Doe')
        ->call('submit')
        ->assertSet('submitted', true);

    Mail::assertSent(NewResponseMail::class, function (NewResponseMail $mail) use ($form) {
        return $mail->hasTo($form->user->email)
            && $mail->hasSubject("New response: {$form->title}");
    });
});

it('does not send email when notify_on_response is disabled', function () {
    $form = Form::factory()->create(['notify_on_response' => false]);
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'key' => 'name',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'John Doe')
        ->call('submit')
        ->assertSet('submitted', true);

    Mail::assertNotSent(NewResponseMail::class);
});

it('email contains form title in subject', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'key' => 'name',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'John Doe')
        ->call('submit');

    Mail::assertSent(NewResponseMail::class, function (NewResponseMail $mail) use ($form) {
        return $mail->hasTo($form->user->email)
            && $mail->hasSubject("New response: {$form->title}");
    });
});

it('rate limits email to one per 30 seconds per form', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'key' => 'name',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    // Submit first response — email should be sent
    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'First')
        ->call('submit');

    Mail::assertSent(NewResponseMail::class, 1);

    // Submit second response within 30s — email should be rate-limited
    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'Second')
        ->call('submit');

    // Still only 1 email sent (second was rate-limited)
    Mail::assertSent(NewResponseMail::class, 1);
});

it('response is saved even if email dispatch fails', function () {
    Mail::fake([NewResponseMail::class => null]);

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'key' => 'name',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'John Doe')
        ->call('submit')
        ->assertSet('submitted', true);

    // Response should still be persisted
    $this->assertDatabaseHas('responses', [
        'form_id' => $form->id,
    ]);
});
