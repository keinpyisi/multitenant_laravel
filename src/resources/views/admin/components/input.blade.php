@props(['name', 'type' => 'text', 'placeholder' => '', 'description' => '', 'value' => ''])

<div>
  <input
    class="shadow-xs mt-1 block w-full rounded-md border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"
    id="{{ $name }}" name="{{ $name }}" placeholder="{{ $placeholder }}" type="{{ $type }}"
    value="{{ $value }}">
  @if ($description)
    <p class="mt-1 text-sm text-gray-500">{{ $description }}</p>
  @endif
</div>
