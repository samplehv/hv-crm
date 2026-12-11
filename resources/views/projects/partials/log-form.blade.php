@php $preset = $preset ?? 'call'; $fid = $fid ?? 'log'; @endphp
<form method="post" action="{{ $action ?? route('projects.activities', $p) }}" enctype="multipart/form-data">@csrf
    @isset($projects)
    <div class="field"><label for="{{ $fid }}-project">Project</label>
        <select id="{{ $fid }}-project" name="project_id" required><option value="">Choose…</option>@foreach ($projects as $pr)<option value="{{ $pr->id }}" @selected((int) old('project_id') === $pr->id)>{{ $pr->name }}{{ $pr->client ? ' · '.$pr->client->name : '' }}</option>@endforeach</select>
        @error('project_id')<p class="err">{{ $message }}</p>@enderror</div>
    @endisset
    <div class="field"><label for="{{ $fid }}-type">Type</label>
        <select id="{{ $fid }}-type" name="type">@foreach (config('crm.activity_types') as $k => $l)<option value="{{ $k }}" @selected($k === $preset)>{{ $l }}</option>@endforeach</select></div>
    <div class="field"><span class="label">Outcome</span>
        <input type="hidden" name="outcome" value="">
        <div class="chips wrap">@foreach (config('crm.outcomes') as $o)<button class="chip" type="button" data-set="outcome" data-value="{{ $o }}" aria-current="false">{{ $o }}</button>@endforeach</div></div>
    <div class="field"><label for="{{ $fid }}-body">Note</label><textarea id="{{ $fid }}-body" name="body" maxlength="2000" placeholder="What was said? Tap the mic on your keyboard to dictate."></textarea></div>
    <div class="field"><span class="label">Next follow-up</span>
        <input type="hidden" name="follow_up" value="">
        <div class="chips wrap">
            <button class="chip" type="button" data-set="follow_up" data-value="{{ today()->addDay()->format('Y-m-d') }}" aria-current="false">Tomorrow</button>
            <button class="chip" type="button" data-set="follow_up" data-value="{{ today()->addDays(3)->format('Y-m-d') }}" aria-current="false">In 3 days</button>
            <button class="chip" type="button" data-set="follow_up" data-value="{{ today()->addWeek()->format('Y-m-d') }}" aria-current="false">Next week</button>
            <button class="chip" type="button" data-set="follow_up" data-value="" aria-current="true">None</button>
        </div></div>
    <div class="field" data-photo-field><label for="{{ $fid }}-photos">Site photos (up to {{ config('crm.field.visit_photos_max') }}){{ config('crm.field.visit_photo_required') ? '' : ', optional' }}</label>
        <input id="{{ $fid }}-photos" type="file" name="photos[]" multiple accept="image/*" capture="environment"></div>
    <input type="hidden" name="lat"><input type="hidden" name="lng">
    <div class="field"><button class="btn sm" type="button" data-geo>Add my location (site visit)</button> <span class="small muted" data-geo-status></span></div>
    @error('photos')<p class="err">{{ $message }}</p>@enderror @error('photos.*')<p class="err">{{ $message }}</p>@enderror
    <div class="btnrow">@unless (isset($projects))<button class="btn" type="button" data-close>Cancel</button>@endunless<button class="btn primary" type="submit">Save</button></div>
</form>
