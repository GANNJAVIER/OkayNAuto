@extends('layouts.app')

@section('title', $category['label'].' reports')

@section('content')
    <x-page-header :title="$category['label'].' reports'" :subtitle="$category['description']"
        :breadcrumbs="['Reports' => route('reports.index'), $category['label'] => null]">
        <button onclick="window.print()" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>Print</button>
        <a href="{{ route('reports.export', [$key, 'pdf']) }}" class="btn btn-outline-danger"><i class="bi bi-filetype-pdf me-1"></i>PDF</a>
        <a href="{{ route('reports.export', [$key, 'excel']) }}" class="btn btn-outline-success"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Excel</a>
    </x-page-header>

    <x-card flush>
        <x-slot:actions>
            <x-filter-bar dates :search="false">
                <select name="report" class="form-select form-select-sm w-auto" aria-label="Report">
                    @foreach ($category['reports'] as $report)
                        <option @selected(request('report') === $report)>{{ $report }}</option>
                    @endforeach
                </select>
            </x-filter-bar>
        </x-slot:actions>

        <x-data-table>
            <x-slot:head>
                @foreach ($preview['columns'] as $column)
                    <th @class(['ona-num' => $loop->index > 1])>{{ $column }}</th>
                @endforeach
            </x-slot:head>
            @foreach ($preview['rows'] as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td @class(['ona-num' => $loop->index > 1])>{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </x-data-table>
        <x-slot:footer><span class="small text-secondary">Sample preview. Report queries will be connected in the backend phase.</span></x-slot:footer>
    </x-card>
@endsection
