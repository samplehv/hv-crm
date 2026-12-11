@extends('layouts.plain')
@section('title', 'Privacy notice')
@section('content')
<h1>Privacy notice</h1>
<p class="small muted">Draft for HV to approve before go-live (Digital Personal Data Protection Act, 2023).</p>
<p>HV Airconditioning Systems Pvt. Ltd. uses this CRM to manage sales enquiries, tenders and quotations. It holds business contact details (name, designation, work phone and email) of people at our clients, consultants and suppliers.</p>
<p><strong>Why:</strong> to respond to enquiries, prepare quotations and follow up on projects. We do not sell or share this data for marketing.</p>
<p><strong>Where:</strong> on servers in India (Mumbai). Only HV staff with a CRM account can see it, and each person sees only what their role allows. Every sign-in, export and deletion is logged.</p>
<p><strong>How long:</strong> while the business relationship lasts, then as HV's retention policy sets.</p>
<p><strong>Your rights:</strong> you can ask for a summary of the data we hold about you, ask us to correct, complete or erase it, or withdraw your consent at any time. Withdrawing is as easy as giving consent, and we stop calls, WhatsApp messages and emails from then on. We reply within 30 days.</p>
<p><strong>Nominee:</strong> you can name another person to use these rights for you if you die or become unable to act yourself. Tell our grievance officer who it is.</p>
<p><strong>Grievance officer:</strong> <em>{{ config('crm.privacy.grievance_officer') }}</em>, <em>{{ config('crm.privacy.grievance_email') }}</em>. Write to them first with any concern about your data.</p>
<p><strong>Complaints:</strong> if you are not satisfied with our reply, you can complain to the Data Protection Board of India.</p>
<p><strong>Languages:</strong> this notice is also available in Hindi and in other languages listed in the Eighth Schedule of the Constitution. Ask the grievance officer for a copy.</p>
<p><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
