{{-- resources/views/components/textareas.blade.php --}}
@props([
    'label',
    'name',
    'placeholder' => '',
    'description' => '',
    'value' => '',
    'rows' => 4,
    'cols' => null,
    'maxlength' => null, // optional: show counter if provided
    'class' => 'w-full rounded-lg border border-gray-200 p-3
 focus:border-blue-500 focus:ring focus:ring-blue-100 transition duration-200',
])

@php $id = Str::slug($name ?: 'ta'); @endphp

<div x-data="{ v: @js($value), max: @js($maxlength) }">
  <label class="mb-2 block text-sm font-medium text-gray-800" for="{{ $id }}">
    {{ $label }}
  </label>

  <textarea {{ $attributes->merge(['class' => $class]) }}
    @if ($cols) cols="{{ $cols }}" @endif
    @if ($maxlength) maxlength="{{ $maxlength }}" @endif id="{{ $id }}"
    name="{{ $name }}" placeholder="{{ $placeholder }}" rows="{{ $rows }}" x-model="v">{{ old($name, $value) }}</textarea>

  <div class="mt-2 flex items-center justify-between">
    @if ($description)
      <p class="text-xs text-gray-500">{{ $description }}</p>
    @else
      <span></span>
    @endif
    <template x-if="max">
      <p class="text-xs tabular-nums text-gray-500" x-text="`${(v||'').length} / ${max}`"></p>
    </template>
  </div>
</div>
