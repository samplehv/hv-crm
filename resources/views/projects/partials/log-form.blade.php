<form method="post" action="{{ route('projects.activities', $p) }}">@csrf
    <div class="field"><label for="log-type">Type</label>
        <select id="log-type" name="type">@foreach (config('crm.activity_types') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <div class="field"><span class="label">Outcome</span>
        <input type="hidden" name="outcome" value="">
        <div class="chips wrap">@foreach (config('crm.outcomes') as $o)<button class="chip" type="button" data-set="outcome" data-value="{{ $o }}" aria-current="false">{{ $o }}</button>@endforeach</div></div>
    <div class="field"><label for="log-body">Note</label><textarea id="log-body" name="body" maxlength="2000" placeholder="What was said? Tap the mic on your keyboard to dictate."></textarea></div>
    <div class="field"><span class="label">Next follow-up</span>
        <input type="hidden" name="follow_up" value="">
        <div class="chips wrap">
            <button class="chip" type="button" data-set="follow_up" data-value="{{ today()->addDay()->format('Y-m-d') }}" aria-current="false">Tomorrow</button>
            <button class="chip" type="button" data-set="follow_up" data-value="{{ today()->addDays(3)->format('Y-m-d') }}" aria-current="false">In 3 days</button>
            <button class="chip" type="button" data-set="follow_up" data-value="{{ today()->addWeek()->format('Y-m-d') }}" aria-current="false">Next week</button>
            <button class="chip" type="button" data-set="follow_up" data-value="" aria-current="true">None</button>
        </div></div>
    <input type="hidden" name="lat"><input type="hidden" name="lng">
    <div class="field"><button class="btn sm" type="button" data-geo>Add my location (site visit)</button> <span class="small muted" data-geo-status></span></div>
    <div class="btnrow"><button class="btn" type="button" data-close>Cancel</button><button class="btn primary" type="submit">Save</button></div>
</form>
