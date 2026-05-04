@props([
    'label' => '',
    'model' => '', // Alpine model name (e.g., "selectedPermission")
    'options' => '[]', // Alpine array/observable (e.g., "availablePermissions")
    'textKey' => 'name', // property to display
    'valueKey' => 'id', // property for value
    'nullable' => true, // show "すべて"
    'nullableLabel' => tenant_trans('index.all'),
    'id' => null,
    'disabled' => false,
    'required' => false,

    // Cast model value: 'string' | 'number'
    'cast' => 'string',

    // Optional size tweaks
    'size' => 'md', // xs|sm|md|lg (affects padding/text size)
])

@php
  use Illuminate\Support\Str;

  $selectId = $id ?: 'sel_' . Str::random(6);

  $borderColor = $neutral['borderStrong'] ?? ($neutral['border'] ?? 'border-gray-300');
  $ringOuter = $neutral['ring'] ?? 'ring-gray-200';
  $ringCls = $focusRing200 ?? 'focus:ring-indigo-200';
  $fbdCls = $focusBorder500 ?? 'focus:border-indigo-500';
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
      "w-full border {$rounded} {$borderColor} ring-1 {$ringOuter} {$sizeCls} {$inputBg} {$inputText} shadow-sm focus:outline-hidden focus:ring-2 {$ringCls} {$fbdCls}",
  );

  // x-model modifier for numeric casting
  $modelDirective = $cast === 'number' ? "x-model.number=\"{$model}\"" : "x-model=\"{$model}\"";
@endphp

<div>
  @if ($label !== '')
    <label class="mb-1 block text-sm font-medium" for="{{ $selectId }}">{{ $label }}</label>
  @endif

  <select {{ $attributes->merge(['class' => $baseCls]) }} @if ($disabled) disabled @endif
    @if ($required) required @endif {!! $modelDirective !!} id="{{ $selectId }}">
    @if ($nullable)
      {{-- Use empty-string value to avoid submitting literal "null" --}}
      <option value="">{{ $nullableLabel }}</option>
    @endif

    {{-- Use (item, idx) to provide a stable fallback key; key by valueKey when present --}}
    <template :key="item['{{ $valueKey }}'] ?? idx" x-for="(item, idx) in {{ $options }}">
      <option :value="item['{{ $valueKey }}']" x-text="item['{{ $textKey }}'] ?? ''">
      </option>
    </template>
  </select>

  @include('tenant.Back.components.ui-petit-label', ['kind' => 'セレクト（動的）'])
</div>
