{{--
    One report table (App\Services\Reports\Report): the same rows and totals
    as its CSV. Expects $report, and $exportUrl for the Export CSV link.
    Long tables are shown 25 rows at a time, each table with its own page in
    the URL; the totals row and the CSV always cover every row.
--}}
@php($rows = \App\Support\Pages::of($report->rows, 25, str_replace('-', '_', $report->key).'_page', 'report-'.$report->key))
<x-card :title="$report->title" flush class="mb-4 ona-report" id="report-{{ $report->key }}">
    <x-slot:actions>
        {{ $actions ?? '' }}
        <a href="{{ $exportUrl }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-filetype-csv"></i> Export CSV</a>
    </x-slot:actions>

    @if ($report->note)
        <p class="small text-secondary px-3 pt-3 mb-0">{{ $report->note }}</p>
    @endif

    <x-data-table>
        <x-slot:head>
            @foreach ($report->columns as $key => $column)
                <th @class(['ona-num' => $report->isNumeric($key)])>{{ $column['label'] }}</th>
            @endforeach
        </x-slot:head>

        @forelse ($rows as $row)
            <tr>
                @foreach ($report->columns as $key => $column)
                    <td @class(['ona-num' => $report->isNumeric($key), 'text-nowrap' => $report->isUnbroken($key)])>
                        @if ($loop->first && isset($row['_link']))
                            <a href="{{ $row['_link'] }}">{{ $report->display($key, $row[$key] ?? null) }}</a>
                        @else
                            {{ $report->display($key, $row[$key] ?? null) }}
                        @endif
                    </td>
                @endforeach
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($report->columns) }}">
                    <x-empty-state icon="inbox" :title="$report->empty" />
                </td>
            </tr>
        @endforelse

        @if ($report->totals !== null && $report->rows->isNotEmpty())
            <x-slot:foot>
                <tr class="fw-semibold">
                    @foreach ($report->columns as $key => $column)
                        <td @class(['ona-num' => $report->isNumeric($key)])>
                            @if ($loop->first)
                                {{ $rows->hasPages() ? 'Total, all pages' : 'Total' }}
                            @elseif (array_key_exists($key, $report->totals))
                                {{ $report->display($key, $report->totals[$key]) }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            </x-slot:foot>
        @endif
    </x-data-table>
    <div class="d-print-none"><x-pagination :items="$rows" :noun="'row'" /></div>
</x-card>
