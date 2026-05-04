@props([
    'name',
    'model',
    'onChange' => null,
    'tone' => 'brand',
    'variant' => 'solid',
    'size' => 'md',
    'disabled' => null,

    // Optional tone palettes
    'accent' => null,
    'success' => null,
    'warning' => null,
    'danger' => null,
    'info' => null,
    'neutral' => null,

    // 👇 Global theme tokens (same as button)
    'btn' => null,
    'btnGhost' => null,
    'chipSoft' => null,
    'text600' => null,

    'class' => '',
])

@php
  // ===== Helpers =====
  $extractFirst = function ($pattern, $value) {
      if (is_array($value)) {
          $value = implode(' ', array_map(fn($v) => is_string($v) ? $v : '', $value));
      }
      if (!is_string($value) || $value === '') {
          return null;
      }
      return preg_match($pattern, $value, $m) ? $m[0] : null;
  };
  $extractBg = fn($v) => $extractFirst('/\bbg-[\w\-\/]+/', $v);
  $extractBorder = fn($v) => $extractFirst('/\bborder-[\w\-\/]+/', $v);
  $extractRing = fn($v) => $extractFirst('/\bring-[\w\-\/]+/', $v);

  // Determine current tone palette
  $tonePal = match ($tone) {
      'accent' => $accent,
      'success' => $success,
      'warning' => $warning,
      'danger' => $danger,
      'info' => $info,
      'neutral' => $neutral,
      default => null,
  };

  $getToneToken = function ($pal, $key, $fallback = '') {
      if (!$pal) {
          return $fallback;
      }
      return $pal[$key] ?? $fallback;
  };

  // ===== Active Styles =====
  if ($variant === 'soft') {
      $softToken = $getToneToken($tonePal, 'chipSoft', $chipSoft ?? 'bg-emerald-50 text-emerald-700 ring-emerald-100');
      $activeTrack = $extractBg($softToken) ?? 'bg-emerald-100';
      $activeBorder = $extractBorder($softToken) ?? 'border-transparent';
      $activeRing = $extractRing($softToken) ?? $getToneToken($tonePal, 'ring100', 'ring-emerald-200');
  } elseif ($variant === 'ghost') {
      $ghostToken = $getToneToken($tonePal, 'btnGhost', $btnGhost ?? 'border-emerald-300 bg-white');
      $activeTrack = $extractBg($ghostToken) ?? 'bg-transparent';
      $activeBorder = $extractBorder($ghostToken) ?? 'border-emerald-500';
      $activeRing = $getToneToken($tonePal, 'ring100', 'ring-emerald-200');
  } else {
      // Solid (default)
      $activeTrack = $extractBg($getToneToken($tonePal, 'btn', $btn ?? 'bg-emerald-600'));
      $activeBorder = 'border-transparent';
      $activeRing = $getToneToken($tonePal, 'focus_ring', 'ring-emerald-500');
  }

  // ===== Inactive Styles (Always Neutral) =====
  $inactiveSoftToken = $getToneToken($neutral, 'chipSoft', 'bg-gray-100 text-gray-700 ring-gray-200');
  $inactiveTrack = $extractBg($inactiveSoftToken) ?? 'bg-gray-200';
  $inactiveBorder = 'border-transparent';
  $inactiveRing = $getToneToken($neutral, 'ring100', 'ring-gray-200');

  // ===== Sizes =====
  $sizes = [
      'sm' => ['track' => 'h-5 w-9', 'thumb' => 'h-4 w-4', 'shift' => 'translate-x-4'],
      'md' => ['track' => 'h-6 w-11', 'thumb' => 'h-5 w-5', 'shift' => 'translate-x-5'],
      'lg' => ['track' => 'h-7 w-14', 'thumb' => 'h-6 w-6', 'shift' => 'translate-x-7'],
  ];
  $sz = $sizes[$size] ?? $sizes['md'];

  // ===== Disabled Binding =====
  $disabledExpr = is_bool($disabled) ? ($disabled ? 'true' : 'false') : $disabled ?? null;
  $disabledBind = $disabledExpr ?? 'false';
@endphp

@if (config('app.ui_petit_labels'))
  <div class="inline-flex flex-col items-start gap-0.5">
    @include('tenant.Back.components.ui-petit-label', ['kind' => 'トグル'])
@endif
<label class="{{ $class }} relative inline-flex select-none items-center"
  x-bind:class="{{ $disabledBind }} ? 'cursor-not-allowed opacity-60' : 'cursor-pointer'">

  {{-- Hidden fallback for unchecked value --}}
  <input name="{{ $name }}" type="hidden" value="0">

  {{-- Real checkbox --}}
  <input @change="{{ $onChange ?? '' }}" class="peer sr-only" name="{{ $name }}" type="checkbox" value="1"
    x-bind:disabled="{{ $disabledBind }}" x-model="{{ $model }}">

  {{-- Track --}}
  <div
    class="{{ $sz['track'] }} relative rounded-full border-gray-200 ring-offset-2 transition-all duration-200 ease-in-out focus-within:ring-2"
    x-bind:class="{{ $model }}
        ?
        '{{ $activeTrack }} {{ $activeBorder }} {{ $activeRing }}' :
        '{{ $inactiveTrack }} {{ $inactiveBorder }} {{ $inactiveRing }}'">

    {{-- Thumb --}}
    <div
      class="{{ $sz['thumb'] }} absolute left-0.5 top-0.5 rounded-full bg-white shadow-sm transition-transform duration-200 ease-in-out"
      x-bind:class="{{ $model }} ? '{{ $sz['shift'] }}' : 'translate-x-0'"></div>
  </div>
</label>
@if (config('app.ui_petit_labels'))
  </div>
@endif
