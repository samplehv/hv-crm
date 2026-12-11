@php $inline = in_array($req, config('crm.inline_fields'), true); @endphp
@if ($inline)
<form method="post" action="{{ route('projects.fields', $p) }}">@csrf
    <input type="hidden" name="to" value="{{ $target }}">
    @switch($req)
        @case('source')<select name="source" aria-label="Source" required><option value="">Choose…</option>@foreach (config('crm.sources') as $s)<option>{{ $s }}</option>@endforeach</select>@break
        @case('requirement_type')<select name="requirement_type" aria-label="Requirement" required><option value="">Choose…</option>@foreach (config('crm.requirement_types') as $s)<option>{{ $s }}</option>@endforeach</select>@break
        @case('go_decision')<input type="hidden" name="go_decision" value="1">@break
        @case('handover_done')<input type="hidden" name="handover_done" value="1">@break
        @case('survey_engineer_id')<select name="survey_engineer_id" aria-label="Survey engineer" required><option value="">Choose…</option>@foreach ($assignable as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>@break
        @case('technical_result')<select name="technical_result" aria-label="Technical result" required>@foreach (config('crm.technical_results') as $k => $s)<option value="{{ $k }}">{{ $s }}</option>@endforeach</select>@break
        @case('l1_position')<select name="l1_position" aria-label="L1 position" required>@foreach (config('crm.l1_positions') as $s)<option>{{ $s }}</option>@endforeach</select>@break
        @case('survey_date') @case('bid_submitted_on') @case('loa_date')<input type="date" name="{{ $req }}" aria-label="{{ config('crm.field_labels.'.$req) }}" required>@break
        @case('value') @case('final_value')<input name="{{ $req }}" inputmode="numeric" pattern="\d*" aria-label="{{ config('crm.field_labels.'.$req) }} in rupees" placeholder="₹" required>@break
        @default<input name="{{ $req }}" aria-label="{{ config('crm.field_labels.'.$req) }}" maxlength="80" required>
    @endswitch
    <button class="btn sm" type="submit">{{ in_array($req, ['go_decision', 'handover_done'], true) ? 'Confirm' : 'Add' }}</button>
</form>
@elseif ($req === 'quote' || $req === 'approved_quote')
    <a class="btn sm" href="{{ route('projects.show', [$p, 'tab' => 'quotes']) }}">{{ $req === 'quote' ? 'Start BOQ' : 'Get approved' }}</a>
@elseif ($req === 'emd' || $req === 'pbg')
    <a class="btn sm" href="{{ route('projects.show', [$p, 'tab' => 'tender']) }}">Add {{ strtoupper($req) }}</a>
@elseif ($req === 'client_id' || $req === 'owner_id')
    <a class="btn sm" href="{{ route('projects.edit', $p) }}">Add</a>
@endif
