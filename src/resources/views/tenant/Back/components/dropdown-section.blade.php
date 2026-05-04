@props([
    'title' => '',
    'icon' => 'store',
    'items' => [],
    'itemKey' => '',
    'itemSecondary' => null,
    'emptyMessage' => '',

    // Optional enhancements
    'formatSecondary' => true, // format secondary as currency/number
    'secondaryPrefix' => '¥', // currency prefix
    'secondaryDecimals' => 0, // decimals for number_format
    'listHeight' => 'max-h-24', // allow override (e.g., 'max-h-40')
])

@php
  // Theme-safe defaults
  $borderCls = $neutral['border'] ?? 'border-gray-200';
  $titleCls = $neutral['textMuted'] ?? 'text-gray-700';
  $emptyCls = $neutral['textMuted'] ?? 'text-gray-500';
  $rowTextCls = $neutral['textSubtle'] ?? 'text-gray-600';

  // Normalize items (array|Collection|null -> Collection)
  $list = $items instanceof \Illuminate\Support\Collection ? $items : collect($items ?? []);

  // Pre-check to avoid rendering wrapper markup for entirely empty/blank rows
  $hasRenderable = $list->contains(function ($pivot) use ($itemKey) {
      return filled(data_get($pivot, $itemKey));
  });
@endphp

<div class="{{ $borderCls }} relative border-b px-4 py-3">
  @include('tenant.Back.components.ui-petit-label', [
      'kind' => 'リスト塊',
      'class' =>
          'pointer-events-none absolute right-2 top-2 rounded bg-gray-100/95 px-1 text-[10px] font-normal leading-tight text-gray-500 ring-1 ring-gray-200/90',
  ])
  <h3 class="{{ $titleCls }} mb-2 text-sm font-semibold">{{ $title }}</h3>

  @if (!$hasRenderable)
    <p class="{{ $emptyCls }} text-xs">{{ $emptyMessage }}</p>
  @else
    <ul aria-live="polite" class="{{ $listHeight }} space-y-1 overflow-y-auto">
      @foreach ($list as $pivot)
        @php
          $primary = data_get($pivot, $itemKey);
          $secondary = $itemSecondary ? data_get($pivot, $itemSecondary) : null;
        @endphp

        @if (filled($primary))
          <li class="{{ $rowTextCls }} flex justify-between text-sm">
            <span class="flex min-w-0 items-center">
              <i class="fas fa-{{ $icon }} mr-2 shrink-0"></i>
              <span class="truncate">{{ $primary }}</span>
            </span>

            @if (!is_null($secondary))
              <span class="shrink-0">
                @if ($formatSecondary)
                  {{ $secondaryPrefix }}{{ number_format((float) $secondary, $secondaryDecimals) }}
                @else
                  {{ $secondary }}
                @endif
              </span>
            @endif
          </li>
        @endif
      @endforeach
    </ul>
  @endif
</div>
