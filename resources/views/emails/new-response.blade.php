<x-mail::message>
# New Response Received

A new response was submitted to your form **{{ $formTitle }}**.

**Total responses:** {{ $responseCount }}

<x-mail::button :url="url('/admin/forms/'.$formId.'/responses')">
View Responses
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
