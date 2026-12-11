<?php

namespace App\Mail;

use App\Models\Quote;
use App\Models\User;
use App\Support\QuotePdf;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The approved quotation PDF, sent to the client's contact. Replies go to the sender. */
class QuoteMail extends Mailable
{
    public function __construct(public Quote $quote, public User $sender, public string $recipientName, public ?string $note) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Quotation '.$this->quote->reference().' · '.$this->quote->project->name,
            replyTo: [new Address($this->sender->email, $this->sender->name)],
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.quote');
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => QuotePdf::render($this->quote), QuotePdf::filename($this->quote))->withMime('application/pdf')];
    }
}
