@props(['paginator'])

@if ($paginator->hasPages())
  <nav aria-label="Pagination Navigation" class="flex items-center justify-between" role="navigation">
    {{-- Previous Page Link --}}
    <div class="flex flex-1 justify-start">
      @if ($paginator->onFirstPage())
        <span
          class="inline-flex cursor-not-allowed items-center rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-400 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-500">
          <i class="fa fa-chevron-left mr-1"></i>前</span>
      @else
        <a class="focus:outline-hidden inline-flex items-center rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 focus:ring-2 focus:ring-emerald-500 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-200 dark:hover:bg-neutral-700"
          href="{{ $paginator->previousPageUrl() }}" rel="prev">
          <i class="fa fa-chevron-left mr-1"></i>前</a>
      @endif
    </div>

    {{-- Page Numbers --}}
    <div class="hidden md:flex">
      <ul class="inline-flex space-x-1 text-sm">
        @foreach ($elements as $element)
          {{-- Dots --}}
          @if (is_string($element))
            <li>
              <span
                class="inline-flex items-center px-3 py-2 text-gray-500 dark:text-neutral-400">{{ $element }}</span>
            </li>
          @endif

          {{-- Array of links --}}
          @if (is_array($element))
            @foreach ($element as $page => $url)
              @if ($page == $paginator->currentPage())
                <li>
                  <span
                    class="inline-flex items-center rounded-md bg-emerald-600 px-3 py-2 text-sm font-medium text-white">
                    {{ $page }}
                  </span>
                </li>
              @else
                <li>
                  <a class="focus:outline-hidden inline-flex items-center rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 focus:ring-2 focus:ring-emerald-500 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-200 dark:hover:bg-neutral-700"
                    href="{{ $url }}">
                    {{ $page }}
                  </a>
                </li>
              @endif
            @endforeach
          @endif
        @endforeach
      </ul>
    </div>

    {{-- Next Page Link --}}
    <div class="flex flex-1 justify-end">
      @if ($paginator->hasMorePages())
        <a class="focus:outline-hidden inline-flex items-center rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 focus:ring-2 focus:ring-emerald-500 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-200 dark:hover:bg-neutral-700"
          href="{{ $paginator->nextPageUrl() }}">次<i class="fa fa-chevron-right ml-1"></i>
        </a>
      @else
        <span
          class="inline-flex cursor-not-allowed items-center rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-400 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-500">次<i
            class="fa fa-chevron-right ml-1"></i>
        </span>
      @endif
    </div>
  </nav>
@endif
