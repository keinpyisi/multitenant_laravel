@props([
    'label' => '',
    'labelHtml' => null, // 追加: 生HTMLで描画したいラベル用
    'error' => '', // Alpine expression or plain string. When non-empty, we render x-text and reactive error styles
    'type' => 'text',
])

@php
  use Illuminate\Support\Str;
  use Illuminate\Support\HtmlString;

  // IDs for accessibility
  $uid = $attributes->get('id') ?: 'in_' . Str::random(6);
  $errId = $uid . '_error';

  // Theme-aware classes (explicit `border` width + stronger stroke than bare $neutral['border'] color)
  $borderColor = $neutral['borderStrong'] ?? ($neutral['border'] ?? 'border-gray-300');
  $ringCls = $focusRing200 ?? 'focus:ring-indigo-200';
  $fbdCls = $focusBorder500 ?? 'focus:border-indigo-500';
  $radiusCls = $rounded ?? 'rounded-md';
  $labelCls = $neutral['textSubtle'] ?? 'text-gray-700';
  $inputBg = $surface['card'] ?? 'bg-white';
  $inputText = $neutral['textMuted'] ?? 'text-gray-900';

  $baseCls = trim(
      "w-full border {$radiusCls} {$borderColor} {$inputBg} {$inputText} px-3 py-2 text-sm shadow-sm focus:outline-hidden focus:ring-2 {$ringCls} {$fbdCls}",
  );

  // If error prop is provided, we’ll attach reactive error styling
  $hasReactiveError = trim($error) !== '';

  // Match document locale for date/datetime/time inputs (calendar and picker follow header lang)
  $dateTimeTypes = ['date', 'datetime-local', 'time'];
  $extraInputAttrs = in_array($type, $dateTimeTypes) ? ['lang' => str_replace('_', '-', app()->getLocale())] : [];

  // ラベル出力の一元化: labelHtml > HtmlString な label > 通常テキスト
  $renderLabelHtml = null;
  if (!is_null($labelHtml)) {
      $renderLabelHtml = $labelHtml instanceof HtmlString ? $labelHtml : new HtmlString($labelHtml);
  } elseif ($label instanceof HtmlString) {
      $renderLabelHtml = $label;
  }

  $petitKind = match ($type) {
      'password' => 'パスワード入力',
      'number' => '数値入力',
      'email' => 'メール入力',
      'date' => '日付入力',
      'time' => '時刻入力',
      'datetime-local' => '日時入力',
      'hidden' => '非表示入力',
      'tel' => '電話入力',
      'url' => 'URL入力',
      'search' => '検索入力',
      default => 'テキスト入力',
  };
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

  <input {{ $attributes->merge(array_merge(['class' => $baseCls], $extraInputAttrs)) }}
    @if ($hasReactiveError) :class="({{ $error }}) ? 'border-red-300 focus:border-red-500 focus:ring-red-200' : ''"
 :aria-invalid="Boolean({{ $error }})"
 aria-describedby="{{ $errId }}" @endif
    id="{{ $uid }}" type="{{ $type }}" />

  @include('tenant.Back.components.ui-petit-label', ['kind' => $petitKind])

  @if ($hasReactiveError)
    <p class="mt-1 text-sm text-red-600" id="{{ $errId }}" x-text="{{ $error }}"></p>
  @endif
</div>
