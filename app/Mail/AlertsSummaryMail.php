<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

class AlertsSummaryMail extends Mailable
{
    public function __construct(public User $user, public Collection $alerts) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'HV CRM: '.$this->alerts->count().' thing(s) need you today');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.alerts-summary');
    }
}
