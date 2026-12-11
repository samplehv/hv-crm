@extends('layouts.plain')
@section('title', 'Privacy notice')
@section('content')
<h1>Privacy notice</h1>
<p class="small muted">Draft for HV to approve before go-live (Digital Personal Data Protection Act, 2023).</p>
<p>HV Airconditioning Systems Pvt. Ltd. uses this CRM to manage sales enquiries, tenders and quotations. It holds business contact details (name, designation, work phone and email) of people at our clients, consultants and suppliers.</p>
<p><strong>Why:</strong> to respond to enquiries, prepare quotations and follow up on projects. We do not sell or share this data for marketing.</p>
<p><strong>Where:</strong> on servers in India (Mumbai). Only HV staff with a CRM account can see it, and each person sees only what their role allows. Every sign-in, export and deletion is logged.</p>
<p><strong>How long:</strong> while the business relationship lasts, then as HV's retention policy sets.</p>
<p><strong>Your rights:</strong> you can ask to see, correct or erase your data, or withdraw consent, by writing to HV's grievance officer: <em>[name and email to be confirmed by HV]</em>.</p>
<p><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
