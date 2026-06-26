<?php

namespace App\Mail;

use App\Models\Form;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FormShareMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public Form $form,
        public string $recipientEmail,
        public ?string $message,
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Form Invitation: {$this->form->title}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            html: 'emails.form-share',
            with: [
                'formTitle' => $this->form->title,
                'formDescription' => $this->form->description,
                'formUrl' => url('/f/' . $this->form->slug),
                'creatorMessage' => $this->message,
                'brandPrimaryColor' => $this->form->brand_primary_color ?? '#3B82F6',
            ],
        );
    }
}
