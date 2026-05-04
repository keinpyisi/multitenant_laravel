@props([
    'label' => '',
    'error' => '', // Alpine expression or plain string
    'id' => null,
    'required' => false,
    'disabled' => false,
    'size' => 'md', // xs | sm | md | lg
    'labelHtml' => null,
    // NEW: optional reactive props (do not break existing usage)
    'model' => null, // e.g. "form.calculated_third_table_list"
    'optionsVariable' => null, // e.g. "thirdTableList" (Alpine $data key)
])

@php
  use Illuminate\Support\Str;
  use Illuminate\Support\HtmlString;

  $selectId = $attributes->get('id') ?: ($id ?: 'sel_' . Str::random(6));

  // Theme-aware classes (outer ring distinguishes select from plain text inputs)
  $borderColor = $neutral['borderStrong'] ?? ($neutral['border'] ?? 'border-gray-300');
  $ringOuter = $neutral['ring'] ?? 'ring-gray-200';
  $ringCls = $focusRing200 ?? 'focus:ring-indigo-200';
  $fbdCls = $focusBorder500 ?? 'focus:border-indigo-500';
  $radiusCls = $rounded ?? 'rounded-md';
  $labelCls = $neutral['textSubtle'] ?? 'text-gray-700';
  $inputBg = $surface['card'] ?? 'bg-white';
  $inputText = $neutral['textMuted'] ?? 'text-gray-900';

  $sizeMap = [
      'xs' => 'px-2.5 py-1.5 text-xs',
      'sm' => 'px-3 py-1.5 text-sm',
      'md' => 'px-3 py-2 text-sm',
      'lg' => 'px-4 py-2.5 text-base',
  ];
  $sizeCls = $sizeMap[$size] ?? $sizeMap['md'];

  $baseCls = trim(
      "w-full border {$radiusCls} {$borderColor} ring-1 {$ringOuter} {$sizeCls} {$inputBg} {$inputText} shadow-sm focus:outline-hidden focus:ring-2 {$ringCls} {$fbdCls}",
  );

  $hasReactiveError = trim($error) !== '';
  $errId = $selectId . '_error';

  // ラベル出力の一元化: labelHtml > HtmlString な label > 通常テキスト
  $renderLabelHtml = null;
  if (!is_null($labelHtml)) {
      $renderLabelHtml = $labelHtml instanceof HtmlString ? $labelHtml : new HtmlString($labelHtml);
  } elseif ($label instanceof HtmlString) {
      $renderLabelHtml = $label;
  }

  // for 属性用 (既存仕様を壊さないようにそのまま)
  $uid = 'ms_' . Str::random(6);

  // NEW: dynamic-options フラグ
  $useDynamicOptions = filled($optionsVariable);
@endphp

<div class="space-y-1">
  @if ($label || $labelHtml)
    <label class="{{ $labelCls }} block text-sm font-medium" for="{{ $uid }}">
      @if ($renderLabelHtml)
        {!! $renderLabelHtml !!}
      @else
        {{ $label }}
      @endif
    </label>
  @endif

  <select {{ $attributes->merge(['class' => $baseCls]) }} {{-- NEW: x-model (optional / backward compatible) --}}
    @if ($required) required @endif @if ($disabled) disabled @endif
    @if (filled($model)) x-model="{{ $model }}" @endif
    @if ($hasReactiveError) :class="({{ $error }}) ? 'border-red-300 focus:border-red-500 focus:ring-red-200' : ''"
 :aria-invalid="Boolean({{ $error }})"
 aria-describedby="{{ $errId }}" @endif
    id="{{ $selectId }}">
    @if ($useDynamicOptions)
      <template x-if="$data['{{ $optionsVariable }}']">
        <template :key="key" x-for="(item, key) in $data['{{ $optionsVariable }}']">
          <option
            :selected="String(
                    (typeof item === 'object' && item?.id !== undefined) ? item.id : key
                ) ===
                String({{ $model }})"
            {{-- compute final option value --}} {{-- resolve final label --}} {{-- PRE-SELECT FIX --}}
            x-bind:value="(typeof item === 'object' && item?.id !== undefined) ? item.id: key"
            x-text="(typeof item === 'object' && item?.label !== undefined) ? item.label : item"></option>
        </template>
      </template>
    @else
      {{ $slot }}
    @endif

  </select>

  @include('tenant.Back.components.ui-petit-label', [
      'kind' => $useDynamicOptions ? 'セレクト（動的）' : 'セレクト',
  ])

  @if ($hasReactiveError)
    <p class="mt-1 text-sm text-red-600" id="{{ $errId }}" x-text="{{ $error }}"></p>
  @endif
</div>
