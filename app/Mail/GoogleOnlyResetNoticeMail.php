<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * P2-13 (owner decision): sent to the address itself when a password reset
 * is requested for an account that signs in with Google. It explains why no
 * Jannayaks password-reset link can arrive, while the PUBLIC response of the
 * reset form stays identical for unknown and Google-only addresses — no
 * account existence and no authentication method is disclosed by the form.
 */
class GoogleOnlyResetNoticeMail extends Mailable
{
    public function __construct(
        public string $accountEmail,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your Jannayaks account signs in with Google',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.google-only-reset',
        );
    }
}
