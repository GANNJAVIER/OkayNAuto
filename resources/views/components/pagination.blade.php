{{--
    Page links under a list, as the last thing inside its <x-card flush>:
    <x-pagination :items="$sales" noun="sale" />
    $items comes from App\Support\Pages::of() (or ->paginate() later).
    Shows "Showing 16–30 of 43 sales" and, when there is more than one page,
    previous / page numbers / next. Filters stay in every link.
--}}
@props(['items', 'noun' => 'row'])

@if ($items->total() > 0)
    <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="small text-secondary">
            @php($label = \Illuminate\Support\Str::plural($noun, $items->total()))
            @if ($items->hasPages())
                Showing {{ $items->firstItem() }}–{{ $items->lastItem() }} of {{ $items->total() }} {{ $label }}
            @else
                Showing all {{ $items->total() }} {{ $label }}
            @endif
        </span>

        @if ($items->hasPages())
            <nav aria-label="Pages">
                <ul class="pagination pagination-sm mb-0">
                    <li @class(['page-item', 'disabled' => $items->onFirstPage()])>
                        <a class="page-link" href="{{ $items->previousPageUrl() ?? '#' }}" aria-label="Previous page" @if ($items->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>
                            <i class="bi bi-chevron-left"></i>
                        </a>
                    </li>
                    @foreach (array_slice($items->onEachSide(1)->linkCollection()->all(), 1, -1) as $link)
                        @if ($link['url'] === null)
                            <li class="page-item disabled"><span class="page-link">…</span></li>
                        @else
                            <li @class(['page-item', 'active' => $link['active']])>
                                <a class="page-link" href="{{ $link['url'] }}" @if ($link['active']) aria-current="page" @endif>{{ $link['label'] }}</a>
                            </li>
                        @endif
                    @endforeach
                    <li @class(['page-item', 'disabled' => ! $items->hasMorePages()])>
                        <a class="page-link" href="{{ $items->nextPageUrl() ?? '#' }}" aria-label="Next page" @if (! $items->hasMorePages()) aria-disabled="true" tabindex="-1" @endif>
                            <i class="bi bi-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
        @endif
    </div>
@endif
