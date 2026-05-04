@props([
    'label' => '',
    'error' => '', // Alpine expression or plain string for reactive errors
    'id' => null,
    'rows' => 3,
    'resize' => 'y', // none | x | y | both
])

@php
  use Illuminate\Support\Str;

  $textareaId = $attributes->get('id') ?: ($id ?: 'ta_' . Str::random(6));
  $errId = $textareaId . '_error';

  // Theme-aware classes (thicker border than single-line inputs → reads as multiline field)
  $borderColor = $neutral['borderStrong'] ?? ($neutral['border'] ?? 'border-gray-300');
  $ringCls = $focusRing200 ?? 'focus:ring-indigo-200';
  $fbdCls = $focusBorder500 ?? 'focus:border-indigo-500';
  $radiusCls = $rounded ?? 'rounded-md';
  $labelCls = $neutral['textSubtle'] ?? 'text-gray-700';
  $inputBg = $surface['card'] ?? 'bg-white';
  $inputText = $neutral['textMuted'] ?? 'text-gray-900';

  $resizeMap = [
      'none' => 'resize-none',
      'x' => 'resize-x',
      'y' => 'resize-y',
      'both' => 'resize',
  ];
  $resizeCls = $resizeMap[$resize] ?? $resizeMap['y'];

  $baseCls = trim(
      "w-full border-2 {$radiusCls} {$borderColor} px-3 py-2 text-sm shadow-sm {$resizeCls} {$inputBg} {$inputText} focus:outline-hidden focus:ring-2 {$ringCls} {$fbdCls}",
  );

  $hasReactiveError = trim($error) !== '';
@endphp

<div class="space-y-1">
  @if ($label !== '')
    <label class="{{ $labelCls }} block text-sm font-medium" for="{{ $textareaId }}">
      {{ $label }}
    </label>
  @endif

  <textarea {{ $attributes->merge(['class' => $baseCls]) }}
    @if ($hasReactiveError) :class="({{ $error }}) ? 'border-red-300 focus:border-red-500 focus:ring-red-200' : ''"
 :aria-invalid="Boolean({{ $error }})"
 aria-describedby="{{ $errId }}" @endif
    id="{{ $textareaId }}" rows="{{ (int) $rows }}">{{ $slot }}</textarea>

  @include('tenant.Back.components.ui-petit-label', ['kind' => '複数行入力'])

  @if ($hasReactiveError)
    <p class="mt-1 text-sm text-red-600" id="{{ $errId }}" x-text="{{ $error }}"></p>
  @endif
</div>
