@if (session('duplicates'))
<div class="banner warn mt">
    <strong>Possible duplicate.</strong> Already in the CRM:
    <ul>@foreach (session('duplicates') as $d)<li><a href="{{ $d['url'] }}">{{ $d['label'] }}</a></li>@endforeach</ul>
    <label class="check"><input type="checkbox" name="confirm_duplicate" value="1"> {{ $what }}</label>
</div>
@endif
