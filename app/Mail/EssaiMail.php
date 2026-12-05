<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Message d'essai des réglages mail d'une organisation (envoi synchrone, texte seul, sans ressource distante). */
final class EssaiMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: config('app.name').' : '.__('onboarding.mail_test_subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.essai-text');
    }
}
