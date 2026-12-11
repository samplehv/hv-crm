<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

class MonthlyReportMail extends Mailable
{
    public function __construct(public string $name, public Carbon $month, public array $summary) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'HV CRM: sales report for '.$this->month->format('F Y'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.monthly-report');
    }
}
