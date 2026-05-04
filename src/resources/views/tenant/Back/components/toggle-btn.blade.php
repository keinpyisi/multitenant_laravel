@props([
    'name',
    'model', // e.g. "form.email_enabled"
    'onChange' => null, // e.g. "onToggleEmail()"
    'labelOn' => 'ON',
    'labelOff' => 'OFF',
    'icon' => 'fas fa-power-off',
    'toneOn' => 'success',
    'toneOff' => 'neutral',
    'variantOn' => 'solid',
    'variantOff' => 'soft',
    'size' => 'sm',
    'loading' => null,
    'disabled' => null,
])

@php
  // Normalize Blade props into Alpine-friendly expressions (strings like 'false' or 'foo && bar')
  $loadingExpr = is_bool($loading) ? ($loading ? 'true' : 'false') : $loading ?? null;
  $disabledExpr = is_bool($disabled) ? ($disabled ? 'true' : 'false') : $disabled ?? null;

  $loadingBind = $loadingExpr ?? 'false';
  $disabledBind = $disabledExpr ?? 'false';
@endphp

@php $uiPetit = (bool) config('app.ui_petit_labels'); @endphp
<div class="{{ $uiPetit ? 'inline-flex flex-col items-stretch gap-0.5' : 'inline-flex items-center gap-2' }}">
  @if ($uiPetit)
    @include('tenant.Back.components.ui-petit-label', ['kind' => 'トグルボタン'])
    <div class="inline-flex items-center gap-2">
  @endif
  {{-- Hidden fallback so unchecked submits as 0 --}}
  <input name="{{ $name }}" type="hidden" value="0">

  {{-- Real checkbox (hidden visually), drives state & fires change --}}
  <input @change="{{ $onChange ?? '' }}" class="sr-only" name="{{ $name }}" type="checkbox" value="1"
    x-bind:disabled="{{ $disabledBind }}" x-model="{{ $model }}" x-ref="cb_{{ $name }}">

  {{-- Visible button styled by your component --}}
  <x-back::button :icon="$icon" :size="$size" :tone="false" :variant="null"
    @click="if (!({{ $disabledBind }})) $refs['cb_{{ $name }}'].click()" role="switch"
    x-bind:aria-busy="{{ $loadingBind }}" x-bind:aria-checked="{{ $model }} ? 'true' : 'false'"
    x-bind:aria-pressed="{{ $model }} ? 'true' : 'false'"
    x-bind:class="({{ $disabledBind }}) ? 'cursor-not-allowed opacity-60' : ''" x-bind:disabled="{{ $disabledBind }}"
    x-bind:tone="{{ $model }} ? '{{ $toneOn }}' : '{{ $toneOff }}'"
    x-bind:variant="{{ $model }} ? '{{ $variantOn }}' : '{{ $variantOff }}'">
    @if ($labelOn || $labelOff)
      <span x-text="{{ $model }} ? '{{ $labelOn }}' : '{{ $labelOff }}'"></span>
    @endif
  </x-back::button>
  @if ($uiPetit)
</div>
@endif
</div>
