@php
    $selectedTz = $selected ?? 'America/New_York';
    $featuredTzs = \App\Support\TimezoneHelper::featured();
    $otherTzs = \App\Support\TimezoneHelper::remainingIdentifiers();
@endphp
<optgroup label="Popular &amp; Regional Timezones">
    @foreach($featuredTzs as $tzId => $tzLabel)
        <option value="{{ $tzId }}" {{ $selectedTz === $tzId ? 'selected' : '' }}>{{ $tzLabel }}</option>
    @endforeach
</optgroup>
<optgroup label="All IANA Timezones">
    @foreach($otherTzs as $tzId)
        <option value="{{ $tzId }}" {{ $selectedTz === $tzId ? 'selected' : '' }}>{{ $tzId }}</option>
    @endforeach
</optgroup>
