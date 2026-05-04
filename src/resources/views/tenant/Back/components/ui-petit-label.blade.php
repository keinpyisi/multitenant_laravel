{{-- Tiny JP hint for control type; enable with UI_PETIT_LABELS=true --}}
@if (config('app.ui_petit_labels') && filled($kind ?? null))
  @php
    $__petitClass = $class ?? 'mt-0.5 block text-[10px] font-normal leading-tight text-gray-400';
  @endphp
  <span aria-hidden="true" class="{{ $__petitClass }}" title="UI: {{ $kind }}">{{ $kind }}</span>
@endif
