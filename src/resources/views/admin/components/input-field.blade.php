@props([
    'label',
    'name',
    'type' => 'text',
    'placeholder' => '',
    'description' => null,
    'value' => null,
    'required' => false,
    'maxlength' => null,
    'autocomplete' => null,
])

@php
  $id = $attributes->get('id', $name);
  $error = $errors->first($name);
  $hasCounter = !is_null($maxlength) && in_array($type, ['text', 'email', 'url', 'password', 'search']);
  $describedBy = trim(($description ? "{$id}-desc " : '') . ($error ? "{$id}-error" : ''));
@endphp

<div
  @if ($type === 'file') x-data="{
 fileName: '',
 preview: null,
 onFileChange(e){
 const f = e.target.files?.[0];
 if(!f){ this.fileName=''; this.preview=null; return; }
 this.fileName = f.name;
 if(f.type.startsWith('image/')){
 const r = new FileReader();
 r.onload = () => this.preview = r.result;
 r.readAsDataURL(f);
 } else {
 this.preview = null;
 }
 }
 }"
 @elseif($hasCounter)
 x-data="{ count: {{ strlen(old($name, (string) ($value ?? ''))) }}, max: {{ (int) $maxlength }} }" @endif
  class="w-full">
  <label class="block text-sm font-medium text-gray-800" for="{{ $id }}">
    {{ $label }}
    @if ($required)
      <span class="ml-1 align-super text-[11px] font-semibold text-red-600">*</span>
    @endif
  </label>

  {{-- INPUT --}}
  <div class="mt-1">
    @if ($type === 'file')
      <label
        class="{{ $error ? 'border-red-300' : 'border-gray-300' }} group relative flex cursor-pointer items-center gap-3 rounded-lg border bg-white p-3 transition hover:bg-gray-50">
        <div class="flex h-12 w-12 items-center justify-center rounded-md bg-gray-100">
          <template x-if="preview">
            <img :src="preview" alt="preview" class="h-12 w-12 rounded-sm object-cover ring-1 ring-black/5" />
          </template>
          <template x-if="!preview">
            <i class="fa fa-image text-gray-500"></i>
          </template>
        </div>

        <div class="min-w-0 flex-1">
          <p class="truncate text-sm text-gray-700">
            <span x-text="fileName || 'ファイルを選択またはドロップ'"></span>
          </p>
          <p class="text-xs text-gray-500">{{ tenant_trans('input_field.text_001') }}</p>
        </div>

        <input @change="onFileChange" {{ $required ? 'required' : '' }} {{ $attributes->except(['id', 'class']) }}
          aria-describedby="{{ $describedBy ?: null }}" class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
          id="{{ $id }}" name="{{ $name }}" type="file" />
      </label>
    @else
      <input {{ $required ? 'required' : '' }}
        {{ $attributes->merge([
            'class' =>
                'block w-full rounded-lg border ' .
                ($error
                    ? 'border-red-300 focus:border-red-500 focus:ring-red-500'
                    : 'border-gray-300 focus:border-emerald-500 focus:ring-emerald-500') .
                ' bg-white px-3 py-2 text-sm text-gray-800 placeholder:text-gray-400 shadow-xs',
        ]) }}
        @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        @if ($hasCounter) @input="count = $event.target.value.length" maxlength="{{ (int) $maxlength }}" @endif
        aria-describedby="{{ $describedBy ?: null }}" aria-invalid="{{ $error ? 'true' : 'false' }}"
        id="{{ $id }}" name="{{ $name }}" placeholder="{{ $placeholder }}"
        type="{{ $type }}" value="{{ old($name, $value) }}" />
    @endif
  </div>

  {{-- Helper + counter --}}
  <div class="mt-1 flex items-start justify-between gap-3">
    @if ($description)
      <p class="text-xs text-gray-600" id="{{ $id }}-desc">{{ $description }}</p>
    @else
      <span></span>
    @endif

    @if ($hasCounter)
      <span class="text-xs tabular-nums text-gray-500" x-text="`${count}/${max}`"></span>
    @endif
  </div>

  {{-- Error --}}
  @if ($error)
    <p class="mt-1 text-sm text-red-600" id="{{ $id }}-error">{{ $error }}</p>
  @endif
</div>
