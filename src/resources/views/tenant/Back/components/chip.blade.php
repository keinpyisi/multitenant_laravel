@props([
    // State (bool or Alpine expr string, e.g. "form.teams_enabled")
    'active' => false,

    // Label & icon
    'trueLabel' => '有効',
    'falseLabel' => '無効',
    'trueIcon' => 'fa-check',
    'falseIcon' => 'fa-minus',
    'showIcon' => true,

    // Theme controls (match toggle/button)
    'tone' => 'brand', // brand | accent | success | warning | danger | info | neutral
    'variant' => 'soft', // solid | soft | ghost (default chip look = soft)
    'size' => 'md', // xs | sm | md | lg

    // Optional tone palettes (same shape as your theme maps)
    'theme' => null,
    'accent' => null,
    'success' => null,
    'warning' => null,
    'danger' => null,
    'info' => null,
    'neutral' => null,
    'surface' => null,

    // Global brand tokens (same as button/toggle)
    'btn' => null,
    'btnGhost' => null,
    'chipSoft' => null,
    'text600' => null,

    // Extra classes
    'class' => '',
])

@php
  // ---------- Helpers ----------
  $extractFirst = function ($pattern, $value) {
      if (is_array($value)) {
          $value = implode(' ', array_map(fn($v) => is_string($v) ? $v : '', $value));
      }
      if (!is_string($value) || $value === '') {
          return null;
      }
      return preg_match($pattern, $value, $m) ? $m[0] : null;
  };
  $extractBg = function ($v) use ($extractFirst) {
      // First try to match gradient classes (which contain multiple bg- classes)
      if (is_string($v) && str_contains($v, 'gradient')) {
          return preg_match('/\bbg-gradient-[\w\-]+(?: from-[\w\-]+)?(?: via-[\w\-]+)?(?: to-[\w\-]+)?/', $v, $m)
              ? $m[0]
              : null;
      }
      // Fallback to regular bg-color class
      return $extractFirst('/\bbg-[\w\-]+/', $v);
  };
  $extractText = fn($v) => $extractFirst('/\btext-[\w\-]+/', $v);
  $extractBorder = fn($v) => $extractFirst('/\bborder-[\w\-]+/', $v);

  $paletteFor = function (string $t) use ($accent, $success, $warning, $danger, $info, $neutral) {
      return match ($t) {
          'accent' => $accent,
          'success' => $success,
          'warning' => $warning,
          'danger' => $danger,
          'info' => $info,
          'neutral' => $neutral,
          default => null,
      };
  };

  $pal = $paletteFor($tone);
  $neutralPal = $paletteFor('neutral') ?? [
      'chipSoft' => 'bg-gray-100 text-gray-700 ring-1 ring-gray-200',
      'btnGhost' => 'border border-gray-300 bg-white text-gray-900',
      'text' => ['600' => 'text-gray-700'],
  ];

  // ---------- Active colors (bg / text / border) ----------
  // solid: use btn (bg from $btn / pal['btn']), text=white
  // soft : use chipSoft (bg/text extracted)
  // ghost: transparent bg, border from btnGhost; text from tone text or chipSoft text
  $activeBg = match ($variant) {
      'solid' => $pal['btn'] ?? null ? $extractBg($pal['btn']) : ($btn ? $extractBg($btn) : 'bg-emerald-600'),
      'ghost' => 'bg-transparent',
      default => $pal['chipSoft'] ?? null
          ? $extractBg($pal['chipSoft'])
          : ($chipSoft
              ? $extractBg($chipSoft)
              : 'bg-emerald-100'),
  };

  $activeText = match ($variant) {
      'solid' => 'text-white',
      'ghost' => $pal['text']['600'] ?? ($extractText($pal['chipSoft'] ?? null) ?? ($text600 ?? 'text-emerald-700')),
      default => $pal['text']['600'] ?? ($extractText($pal['chipSoft'] ?? null) ?? 'text-emerald-700'),
  };

  $activeBorder = match ($variant) {
      'ghost' => ($pal['btnGhost'] ?? null ? $extractBorder($pal['btnGhost']) : null) ?? 'border currentColor',
      'solid' => 'border-transparent',
      default => ($pal['chipSoft'] ?? null ? $extractBorder($pal['chipSoft']) : null) ?? 'border-transparent',
  };

  // ---------- Inactive colors ----------
  $inactiveBg = $neutralPal['chipSoft'] ?? null ? $extractBg($neutralPal['chipSoft']) : 'bg-gray-100';
  $inactiveText = $neutralPal['text']['600'] ?? ($extractText($neutralPal['chipSoft'] ?? null) ?? 'text-gray-700');
  $inactiveBorder =
      ($neutralPal['btnGhost'] ?? null ? $extractBorder($neutralPal['btnGhost']) : null) ?? 'border-transparent';

  // ---------- Sizes ----------
  $sizes = [
      'xs' => 'px-2 py-0.5 text-[10px] gap-1',
      'sm' => 'px-2.5 py-1 text-xs gap-1',
      'md' => 'px-2.5 py-1 text-xs gap-1.5',
      'lg' => 'px-3 py-1.5 text-sm gap-2',
  ];
  $szCls = $sizes[$size] ?? $sizes['md'];

  $baseCls = trim("inline-flex items-center rounded-full font-medium {$szCls} transition");
  $rootCls = trim(($class ? "$class " : '') . $baseCls);
@endphp

@if (config('app.ui_petit_labels'))
  <div class="inline-flex flex-col items-start gap-0.5">
    @include('tenant.Back.components.ui-petit-label', ['kind' => '状態チップ'])
@endif
<span
  :class="{{ $active }}
      ?
      '{{ $activeBg }} {{ $activeText }} {{ $activeBorder }}' :
      '{{ $inactiveBg }} {{ $inactiveText }} {{ $inactiveBorder }}'"
  class="{{ $rootCls }}">

  @if ($showIcon)
    <i :class="{{ $active }} ? '{{ $trueIcon }}' : '{{ $falseIcon }}'" class="fas"></i>
  @endif

  <span x-text="{{ $active }} ? '{{ $trueLabel }}' : '{{ $falseLabel }}'">
  </span>
</span>
@if (config('app.ui_petit_labels'))
  </div>
@endif
