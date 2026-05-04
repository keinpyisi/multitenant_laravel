@props([
    'action' => '#',
    'inputRef' => 'csvInput',
    'formRef' => 'csvForm',
    'name' => 'csv_file',
    'accept' => '.csv', // tip: consider ".csv,text/csv"
    'method' => 'POST', // GET | POST | PUT | PATCH | DELETE
    'spoof' => null, // override spoofed method if needed
    'multiple' => false, // allow multiple files
])

@php
  $httpMethod = strtoupper($method);
  $needsSpoof = !in_array($httpMethod, ['GET', 'POST']) || !empty($spoof);
  $spoofMethod = strtoupper($spoof ?? $httpMethod);
@endphp

<form {{-- Visually hidden but still clickable via JS on all major browsers --}} action="{{ $action }}" aria-hidden="true"
  class="pointer-events-none absolute -m-px h-px w-px overflow-hidden p-0 opacity-0" enctype="multipart/form-data"
  method="{{ in_array($httpMethod, ['GET', 'POST']) ? $httpMethod : 'POST' }}" tabindex="-1" x-ref="{{ $formRef }}">
  @csrf
  @if ($needsSpoof)
    @method($spoofMethod)
  @endif

  <input @change="if ($event.target.files && $event.target.files.length) { $refs.{{ $formRef }}.submit() }"
    @if ($multiple) multiple @endif accept="{{ $accept }}" name="{{ $name }}"
    type="file" x-ref="{{ $inputRef }}" />
</form>
