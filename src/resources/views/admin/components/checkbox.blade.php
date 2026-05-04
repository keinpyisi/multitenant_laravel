{{-- resources/views/components/checkbox.blade.php --}}
@props(['name', 'value' => '', 'label', 'checked' => false, 'hint' => null, 'disabled' => false, 'id' => Str::slug(($name ?? 'cb') . '-' . ($value !== '' ? $value : 'on'))])

<label class="inline-flex items-start gap-3" for="{{ $id }}">
  <input
    {{ $attributes->merge([
        'class' =>
            'h-4 w-4 rounded-sm border-gray-300 text-blue-60 focus:ring-2 focus:ring-blue-500 focus:ring-offset-0 disabled:opacity-50 disabled:cursor-not-allowed',
    ]) }}
    @checked($checked) @disabled($disabled) id="{{ $id }}" name="{{ $name }}"
    type="checkbox" value="{{ $value }}" />
  <span class="select-none">
    <span class="block text-sm font-medium text-gray-900">{{ $label }}</span>
    @if ($hint)
      <span class="mt-0.5 block text-xs text-gray-500">{{ $hint }}</span>
    @endif
  </span>
</label>
