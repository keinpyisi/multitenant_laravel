@props([
    'label' => '',
    'icon' => null,
    'onClick' => null,
    'loading' => null,
    'loadingText' => null,
    'disabled' => null,
    'color' => false, // legacy
    'tone' => 'brand', // brand | accent | success | warning | danger | info | neutral
    'variant' => null, // solid | ghost | soft (null => infer from `color`)
    'size' => 'md', // xs | sm | md | lg
    'block' => false,
    'type' => 'button',
])

@php
  $userClass = trim($attributes->get('class', ''));
  $attrs = $attributes->except('class');

  // NEW: capture dynamic Alpine-bound attrs if present
  $dynClassRaw = $attributes->get(':class'); // e.g. record?.status === 'published' ? '...' : '...'
  $dynIconRaw = $attributes->get(':icon'); // e.g. record?.status ? 'fas fa-...' : '...'

  // Also allow "js:" prefix via props (icon/class passed as strings via PHP)
  $iconJs = is_string($icon) && str_starts_with($icon, 'js:') ? substr($icon, 3) : null;

  // ===== Theme tokens (safe fallbacks) =====
  // If a $theme array is passed in, use it. Otherwise treat everything as null/empty.
  /** @var array $theme */
  $theme = $theme ?? [];
  $surface = $surface ?? ($theme['surface'] ?? []);
  $neutral = $neutral ?? ($theme['neutral'] ?? []);
  $accent = $accent ?? ($theme['accent'] ?? null);
  $success = $success ?? ($theme['success'] ?? null);
  $warning = $warning ?? ($theme['warning'] ?? null);
  $danger = $danger ?? ($theme['danger'] ?? null);
  $info = $info ?? ($theme['info'] ?? null);

  $btn = $btn ?? ($theme['btn'] ?? null);
  $btnGhost = $btnGhost ?? ($theme['btnGhost'] ?? null);
  $chipSoft = $chipSoft ?? ($theme['chipSoft'] ?? null);

  // Fallback text-600 + radius token
  $text600 = $text600 ?? ($theme['text']['600'] ?? null);
  $rounded = $rounded ?? 'rounded-md';

  // Compute class variants as before…
  $effVariant = $variant ?: ($color ? 'solid' : 'ghost');
  $effTone = $tone ?? 'brand';

  $sizeMap = [
      'xs' => 'px-2.5 py-1.5 text-xs',
      'sm' => 'px-3 py-1.5 text-sm',
      'md' => 'px-3.5 py-2 text-sm',
      'lg' => 'px-4 py-2.5 text-base',
  ];
  $sizeCls = $sizeMap[$size] ?? $sizeMap['md'];
  $blockCls = $block ? ' w-full' : '';
  $radiusCls = $rounded;

  $paletteFor = function (string $tone) use ($accent, $success, $warning, $danger, $info) {
      return match ($tone) {
          'accent' => $accent,
          'success' => $success,
          'warning' => $warning,
          'danger' => $danger,
          'info' => $info,
          default => null,
      };
  };
  $palette = $paletteFor($effTone);

  if ($effTone === 'neutral') {
      $neutralBorder = $neutral['border'] ?? 'border-gray-300';
      $neutralRing = $neutral['ring'] ?? 'ring-gray-200';
      $neutralBgSoft = $neutral['bgMuted'] ?? 'bg-gray-50';
      $neutralText = $neutral['textMuted'] ?? 'text-gray-900';
      $surfaceCard = $surface['card'] ?? 'bg-white';
      // Extract just the color part for hover if possible, or just use bgSoft
      // Simple hack: use bgSoft for hover
      $hoverClass = 'hover:' . ($neutral['bgSoft'] ?? 'bg-gray-50');

      $solidBase =
          'bg-gray-600 text-white border border-gray-700 hover:brightness-95 focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-gray-500 disabled:opacity-50 disabled:cursor-not-allowed inline-flex items-center justify-center font-medium transition';
      $ghostBase = "border {$neutralBorder} {$surfaceCard} {$neutralText} {$hoverClass} focus-visible:ring-2 focus-visible:ring-offset-2 {$neutralRing} inline-flex items-center justify-center font-medium transition";
      $softBase = "{$neutralBgSoft} {$neutralText} ring-1 {$neutralRing} border {$neutralBorder} {$hoverClass} inline-flex items-center justify-center font-medium transition";
  } elseif ($palette) {
      $solidBase = trim(($palette['btn'] ?? '') . ' border border-black/20 dark:border-white/15');
      $ghostBase = $palette['btnGhost'] ?? '';
      $softBase = ($palette['chipSoft'] ?? '') . ' transition';
  } else {
      $solidBase = trim(($btn ?? '') . ' border border-black/20 dark:border-white/15');
      $ghostBase = $btnGhost ?? '';
      $softBase = ($chipSoft ?? '') . ' transition';
  }

  $baseByVariant = [
      'solid' => $solidBase,
      'ghost' => $ghostBase,
      'soft' => $softBase,
  ];
  $computedBase = $baseByVariant[$effVariant] ?? $solidBase;
  $defaultClass = trim(implode(' ', [$computedBase, $radiusCls, $sizeCls, $blockCls]));

  $finalClass = $userClass !== '' ? $userClass : $defaultClass;

  // Content presence
  $hasIconStatic = is_string($icon) && $icon !== '' && !$iconJs && !$dynIconRaw;
  $hasText = !$slot->isEmpty() || $label !== '';
  $iconOnly = ($hasIconStatic || $iconJs || $dynIconRaw) && !$hasText;
  if ($userClass === '' && $iconOnly && $effVariant !== 'solid') {
      $finalClass .= ' h-8 w-8 p-0 justify-center';
  }

  // disabled / loading bindings
  $parts = [];
  if (!is_null($loading)) {
      $parts[] = is_bool($loading) ? ($loading ? 'true' : 'false') : "({$loading})";
  }
  if (!is_null($disabled)) {
      $parts[] = is_bool($disabled) ? ($disabled ? 'true' : 'false') : "({$disabled})";
  }
  $disabledBind = $parts ? implode(' || ', $parts) : null;

  $loadingExpr = null;
  if (!is_null($loading)) {
      $loadingExpr = is_bool($loading) ? ($loading ? 'true' : 'false') : "{$loading}";
  }

  $toneText600 = match ($effTone) {
      'accent' => $accent['text']['600'] ?? null,
      'success' => $success['text']['600'] ?? null,
      'warning' => $warning['text']['600'] ?? null,
      'danger' => $danger['text']['600'] ?? null,
      'info' => $info['text']['600'] ?? null,
      'neutral' => 'text-gray-600',
      default => $text600 ?? null,
  };
  $spinnerCls = $userClass === '' && $effVariant === 'solid' ? 'text-white' : $toneText600 ?? 'text-indigo-600';

  // Helpers to output x-bind:class for button or icon when we see dynamic values
  $btnBindClass = null;
  if ($dynClassRaw && is_string($dynClassRaw)) {
      $btnBindClass = preg_replace('/^\s*js:\s*/', '', $dynClassRaw); // strip "js:" if present
  }

  $petitKind = match ($type) {
      'submit' => '送信ボタン',
      'reset' => 'リセットボタン',
      default => 'ボタン',
  };
@endphp

@if (config('app.ui_petit_labels'))
  <div class="inline-flex flex-col items-stretch align-top">
    @include('tenant.Back.components.ui-petit-label', ['kind' => $petitKind])
@endif
<button {{ $attrs->merge(['class' => trim($finalClass)]) }}
  @if ($onClick) @click="{{ $onClick }}" @endif
  @if ($btnBindClass) :class="{{ $btnBindClass }}" @endif
  @if ($disabledBind) :disabled="{{ $disabledBind }}" @endif
  @if ($loadingExpr) :aria-busy="{{ $loadingExpr }}" @endif type="{{ $type }}">
  {{-- Spinner --}}
  @if ($loadingExpr)
    <template x-if="{{ $loadingExpr }}">
      <svg aria-hidden="true" class="{{ $spinnerCls }} mr-2 h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke-width="4" stroke="currentColor" />
        <path class="opacity-75" d="M4 12a8 8 0 018-8v8z" fill="currentColor" />
      </svg>
    </template>
  @endif

  {{-- Icon (supports static, :icon=, and 'js:' icon) --}}
  @php $needsIconGap = ($hasText || $label) ? ' mr-2' : ''; @endphp

  @if ($dynIconRaw || $iconJs)
    @php $iconExpr = $dynIconRaw ? $dynIconRaw : $iconJs; @endphp
    <i :class="({{ $iconExpr }}) + ' {{ $needsIconGap }} h-4 w-4'"
      @if ($loadingExpr) x-show="!({{ $loadingExpr }})" @endif></i>
  @elseif ($hasIconStatic)
    @if ($loadingExpr)
      <i class="{{ $icon }}{{ $needsIconGap }} h-4 w-4" x-show="!({{ $loadingExpr }})"></i>
    @else
      <i class="{{ $icon }}{{ $needsIconGap }} h-4 w-4"></i>
    @endif
  @endif

  {{-- Label / loading text --}}
  @if ($loadingExpr && $loadingText)
    <span x-show="!({{ $loadingExpr }})">
      {{ $slot->isEmpty() ? $label : $slot }}
    </span>
    <span x-cloak x-show="{{ $loadingExpr }}">
      {{ $loadingText }}
    </span>
  @else
    {{ $slot->isEmpty() ? $label : $slot }}
  @endif
</button>
@if (config('app.ui_petit_labels'))
  </div>
@endif
