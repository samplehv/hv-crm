@php $ro = ! $canEdit; $n = "items[$i]"; @endphp
<tr>
    <td data-l="Section">@if ($ro){{ $it?->section }}@else<input type="hidden" name="{{ $n }}[id]" value="{{ is_int($i) ? $i : '' }}"><input type="hidden" name="{{ $n }}[product_id]" value="{{ $it?->product_id }}"><select name="{{ $n }}[section]" aria-label="Section">@foreach (config('crm.quote_sections') as $s)<option @selected(($it?->section ?? 'General') === $s)>{{ $s }}</option>@endforeach</select>@endif</td>
    <td data-l="Description">@if ($ro){{ $it?->description }}@else<input name="{{ $n }}[description]" value="{{ $it?->description }}" maxlength="300" aria-label="Description" class="wide-in">@endif</td>
    <td data-l="Make">@if ($ro){{ $it?->make }}@else<input name="{{ $n }}[make]" value="{{ $it?->make }}" maxlength="80" aria-label="Make">@endif</td>
    <td data-l="HSN">@if ($ro){{ $it?->hsn }}@else<input name="{{ $n }}[hsn]" value="{{ $it?->hsn }}" maxlength="8" inputmode="numeric" aria-label="HSN or SAC code" class="hsn-in">@endif</td>
    <td data-l="Unit">@if ($ro){{ $it?->unit }}@else<select name="{{ $n }}[unit]" aria-label="Unit">@foreach (config('crm.units') as $s)<option @selected(($it?->unit ?? 'Nos') === $s)>{{ $s }}</option>@endforeach</select>@endif</td>
    <td class="r num" data-l="Qty">@if ($ro){{ rtrim(rtrim(number_format($it?->qty, 2), '0'), '.') }}@else<input name="{{ $n }}[qty]" value="{{ $it ? rtrim(rtrim(number_format($it->qty, 2, '.', ''), '0'), '.') : '' }}" inputmode="decimal" aria-label="Quantity" class="nin">@endif</td>
    <td class="r num" data-l="Rate">@if ($ro)@money($it?->rate)@else<input name="{{ $n }}[rate]" value="{{ $it?->rate }}" inputmode="numeric" aria-label="Rate" class="nin">@endif</td>
    @if ($canSeeMargin)<td class="r num" data-l="Cost">@if ($ro)@money($it?->cost)@else<input name="{{ $n }}[cost]" value="{{ $it?->cost }}" inputmode="numeric" aria-label="Cost" class="nin">@endif</td>@endif
    <td class="r" data-l="GST">@if ($ro){{ (int) $it?->gst_pct }}%@else<select name="{{ $n }}[gst_pct]" aria-label="GST">@foreach (config('crm.gst_rates') as $g)<option value="{{ $g }}" @selected((int) ($it?->gst_pct ?? 18) === $g)>{{ $g }}</option>@endforeach</select>@endif</td>
    <td class="r num" data-l="Amount">@if ($it)@money((int) round($it->qty * $it->rate))@endif</td>
</tr>
