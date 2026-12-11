Dear {{ $recipientName }},

Please find attached our quotation {{ $quote->reference() }} for {{ $quote->project->name }}.
@if ($note)

{{ $note }}
@endif

It is valid for {{ $quote->valid_days }} days. Please reply to this email with any questions.

Regards,
{{ $sender->name }}
{{ config('crm.company.legal_name') }}
{{ config('crm.company.phone') }}
