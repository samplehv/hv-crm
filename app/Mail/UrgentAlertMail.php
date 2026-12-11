<?php

namespace App\Mail;

use App\Models\Alert;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class UrgentAlertMail extends Mailable
{
    public function __construct(public Alert $alert) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'HV CRM: '.$this->alert->title);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.alert-urgent');
    }
}
