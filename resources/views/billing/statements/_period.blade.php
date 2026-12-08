{{--
    Period picker for statements. Needs: $period, $months.
    Final = a completed month; As-of = start of a month up to a chosen day.
--}}
<form method="GET" class="ona-filter-bar">
    <select name="type" class="form-select form-select-sm w-auto" aria-label="Statement type">
        <option value="final" @selected($period['type'] === 'final')>Final (month-end)</option>
        <option value="as_of" @selected($period['type'] === 'as_of')>As of a date</option>
    </select>
    <select name="month" class="form-select form-select-sm w-auto" aria-label="Month (for final statements)">
        @foreach ($months as $value => $label)
            <option value="{{ $value }}" @selected($period['month'] === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <input type="date" name="date" value="{{ $period['date'] }}" max="{{ \App\Support\SampleData::TODAY }}"
        class="form-control form-control-sm w-auto" aria-label="Date (for as-of statements)">
    <button class="btn btn-sm btn-outline-secondary">Show</button>
</form>
