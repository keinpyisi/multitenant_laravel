{{-- resources/views/components/back/search-input.blade.php --}}
@props([
    'label' => '',
    'placeholder' => '検索キーワードを入力',
    'model' => '', // Alpine model name, e.g. "searchKeyword"
    'id' => null,
    'cast' => 'string', // 'string' | 'number'
    'debounce' => null, // e.g. 300 (ms)
    'clearable' => true, // show clear (×) button
    'size' => 'md', // xs | sm | md | lg
])

@php
  use Illuminate\Support\Str;

  $inputId = $id ?: 'srch_' . Str::random(6);

  // Theme-aware classes (with safe fallbacks)
  $isDark = $theme['is_dark'] ?? false;
  $hue = $neutralHue ?? 'slate';
  $headingText = $neutral['textStrong'] ?? 'text-gray-900';
  $subtleText = $neutral['textSubtle'] ?? 'text-gray-700';
  $mutedText = $neutral['textMuted'] ?? 'text-gray-500';
  $faintText = $neutral['textFaint'] ?? 'text-gray-400';
  $surfaceCard = $surface['card'] ?? 'bg-white';
  $borderColor = $neutral['borderStrong'] ?? ($neutral['border'] ?? 'border-gray-300');
  $bgSoft = $neutral['bgSoft'] ?? 'bg-gray-50';
  $inputBg = $isDark ? "bg-{$hue}-950/40" : 'bg-white';

  $ringCls = $focusRing200 ?? 'focus:ring-emerald-200';
  $fbdCls = $focusBorder500 ?? 'focus:border-emerald-500';
  $radiusCls = $rounded ?? 'rounded-md';

  $sizeMap = [
      'xs' => 'py-1.5 text-xs',
      'sm' => 'py-1.5 text-sm',
      'md' => 'py-2 text-sm',
      'lg' => 'py-2.5 text-base',
  ];
  $sizeCls = $sizeMap[$size] ?? $sizeMap['md'];

  $baseCls = trim(
      "w-full border {$radiusCls} {$borderColor} {$inputBg} {$headingText} {$sizeCls} pl-8 pr-9 shadow-sm focus:outline-hidden focus:ring-2 {$ringCls} {$fbdCls}",
  );

  // Build x-model directive with optional casting and debounce
  $modelDirective = '';
  if ($model !== '') {
      $mod = $cast === 'number' ? 'x-model.number' : 'x-model';
      if (is_numeric($debounce)) {
          $mod .= ".debounce.{$debounce}ms";
      }
      $modelDirective = $mod . '="' . e($model) . '"';
  }
@endphp

<div class="space-y-1" x-data="{}">
  @if ($label !== '')
    <label class="{{ $subtleText }} block text-sm font-medium" for="{{ $inputId }}">{{ $label }}</label>
  @endif

  <div @if ($model !== '') @keydown.window.escape.prevent="{{ $model }} = ''" @endif
    class="relative">
    <i
      class="fas fa-search {{ $faintText }} pointer-events-none absolute left-2 top-1/2 h-4 w-4 -translate-y-1/2"></i>

    <input {{ $attributes->merge(['class' => $baseCls]) }} {!! $modelDirective !!}
      aria-label="{{ $label ?: $placeholder }}" id="{{ $inputId }}" placeholder="{{ $placeholder }}" type="text" />

    @if ($clearable && $model !== '')
      <button aria-label="{{ tenant_trans('search_input.clear') }}"
        class="{{ $faintText }} hover:{{ $subtleText }} absolute right-2 top-1/2 -translate-y-1/2" type="button"
        x-on:click="{{ $model }} = ''" x-show="{{ $model }} && {{ $model }}.length">
        <i class="fas fa-times-circle h-4 w-4"></i>
      </button>
    @endif
  </div>

  @include('tenant.Back.components.ui-petit-label', ['kind' => '検索入力'])
</div>
