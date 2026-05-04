{{-- resources/views/components/admin/password-field.blade.php --}}
@props([
    'label',
    'name',
    'placeholder' => '',
    'required' => false,
    'description' => null,
    // pass through common attributes like maxlength, autocomplete, class, etc.
])

<div x-data="{ show: false }">
  <label class="block text-sm font-medium text-gray-800" for="{{ $name }}">
    {{ $label }}
    @if ($required)
      <span class="ml-1 align-super text-[11px] font-semibold text-red-600">*</span>
    @endif
  </label>

  <div
    class="shadow-xs mt-1 flex rounded-lg border border-gray-300 bg-white focus-within:border-emerald-500 focus-within:ring-emerald-500">
    <input :type="show ? 'text' : 'password'" {{ $required ? 'required' : '' }}
      {{ $attributes->merge([
          'class' =>
              'block w-full rounded-l-lg border-none px-3 py-2 text-sm text-gray-900 placeholder:text-gray-400 focus:outline-hidden',
      ]) }}
      id="{{ $name }}" name="{{ $name }}" placeholder="{{ $placeholder }}" />
    <button :aria-label="{{ tenant_trans('password_field.text_001') }}" @click="show = !show"
      class="inline-flex items-center rounded-r-lg border-l border-gray-200 px-3 text-sm text-gray-600 hover:bg-gray-50"
      type="button">
      <i :class="show ? 'fa fa-eye-slash' : 'fa fa-eye'"></i>
    </button>
  </div>

  @if ($description)
    <p class="mt-1 text-xs text-gray-600">{{ $description }}</p>
  @endif

  @error($name)
    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
  @enderror
</div>
