@php
  $start = $paginator->firstItem();
  $end = $paginator->lastItem();
  $total = $paginator->total();
@endphp

@if ($paginator->hasPages())
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
    <nav aria-label="{!! __('Pagination Navigation') !!}" class="mb-4 flex justify-center sm:order-1 sm:mb-0" role="navigation">
      {{-- Previous Page Link --}}
      <div class="mr-2">
        @if ($paginator->onFirstPage())
          <span
            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-gray-100 px-2.5 py-2 leading-5 text-gray-400">
            <span class="sr-only">{!! __('pagination.previous') !!}</span><wbr />
            <svg class="fill-current" height="16" viewBox="0 0 16 16" width="16">
              <path d="M9.4 13.4l1.4-1.4-4-4 4-4-1.4-1.4L4 8z" />
            </svg>
          </span>
        @else
          <a class="shadow-xs inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-2.5 py-2 leading-5 text-blue-600 hover:bg-gray-50"
            href="{{ $paginator->previousPageUrl() }}">
            <span class="sr-only">{!! __('pagination.previous') !!}</span><wbr />
            <svg class="fill-current" height="16" viewBox="0 0 16 16" width="16">
              <path d="M9.4 13.4l1.4-1.4-4-4 4-4-1.4-1.4L4 8z" />
            </svg>
          </a>
        @endif
      </div>

      {{-- Pagination Elements --}}
      <ul class="shadow-xs inline-flex -space-x-px rounded-lg text-sm font-medium">
        @foreach ($paginator->getUrlRange(1, $paginator->lastPage()) as $page => $url)
          @if ($page == $paginator->currentPage())
            <li aria-current="page">
              <span
                class="inline-flex items-center justify-center border border-blue-500 bg-blue-50 px-3.5 py-2 font-semibold leading-5 text-blue-600">{{ $page }}</span>
            </li>
          @else
            <li>
              <a class="inline-flex items-center justify-center border border-gray-300 bg-white px-3.5 py-2 leading-5 text-gray-700 hover:bg-gray-50"
                href="{{ $url }}">{{ $page }}</a>
            </li>
          @endif
        @endforeach
      </ul>

      {{-- Next Page Link --}}
      <div class="ml-2">
        @if ($paginator->hasMorePages())
          <a class="shadow-xs inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-2.5 py-2 leading-5 text-blue-600 hover:bg-gray-50"
            href="{{ $paginator->nextPageUrl() }}">
            <span class="sr-only">{!! __('pagination.next') !!}</span><wbr />
            <svg class="fill-current" height="16" viewBox="0 0 16 16" width="16">
              <path d="M6.6 13.4L5.2 12l4-4-4-4 1.4-1.4L12 8z" />
            </svg>
          </a>
        @else
          <span
            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-gray-100 px-2.5 py-2 leading-5 text-gray-400">
            <span class="sr-only">{!! __('pagination.next') !!}</span><wbr />
            <svg class="fill-current" height="16" viewBox="0 0 16 16" width="16">
              <path d="M6.6 13.4L5.2 12l4-4-4-4 1.4-1.4L12 8z" />
            </svg>
          </span>
        @endif
      </div>
    </nav>

    <div class="text-center text-sm text-gray-700 sm:text-left">
      <h1 class="text-title-md2 font-bold text-gray-900">
        {!! __('lang.pagination.showing', ['start' => $start, 'end' => $end, 'total' => $total]) !!}
      </h1>
    </div>
  </div>
@endif
