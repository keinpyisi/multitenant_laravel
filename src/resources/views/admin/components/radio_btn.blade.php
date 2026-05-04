@props(['name', 'title' => '', 'options', 'selected' => []])

@php
  $isSingleGroup = is_array($options) && count($options) === 1;
@endphp

@foreach ($options as $index => $optionGroup)
  <div class="mb-4">
    @if ($title !== '')
      <h3 class="mb-2 text-lg font-semibold text-gray-900">{{ $title }}</h3>
    @endif
    <div class="flex flex-wrap gap-4">
      @foreach ($optionGroup as $value => $label)
        @php
          // 単一グループなら name はそのまま、複数グループなら "_{index}" を付与
          $inputName = $isSingleGroup ? $name : $name . '_' . $index;
          $isChecked = isset($selected[$index]) && $selected[$index] == $value;
        @endphp
        <label class="flex cursor-pointer items-center">
          <input {{ $attributes }} {{ $isChecked ? 'checked' : '' }}
            class="h-4 w-4 rounded-full border-gray-300 text-blue-600 focus:ring-2 focus:ring-blue-500 focus:ring-offset-0"
            name="{{ $inputName }}" type="radio" value="{{ $value }}">
          <span class="ml-2 text-gray-700">{{ $label }}</span>
        </label>
      @endforeach
    </div>
  </div>
@endforeach
