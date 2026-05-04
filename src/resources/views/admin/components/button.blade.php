@props(['action' => []])

@php
  // Props / defaults
  $label = $action['label'] ?? $slot;
  // accept both 'which_type' and 'type' (backward compatible)
  $type = $action['which_type'] ?? ($action['type'] ?? 'button');
  $id = $action['id'] ?? null;
  $form = $action['form'] ?? null;
  $icon = $action['icon'] ?? null;

  // Base styles (include disabled states for Alpine x-bind:disabled)
  $base = 'inline-flex items-center gap-2 rounded-md px-4 py-2 text-sm font-medium
 focus:outline-hidden focus:ring-2 focus:ring-emerald-500 transition
 disabled:opacity-50 disabled:cursor-not-allowed';
  $userClass = $action['class'] ?? 'bg-gray-900 text-white hover:bg-gray-800';
@endphp

<button {{ $attributes->merge(['class' => $base . ' ' . $userClass]) }} {{-- Merge ALL incoming attributes so Alpine directives work --}}
  @if ($id) id="{{ $id }}" @endif
  @if ($form) form="{{ $form }}" @endif type="{{ $type }}">
  @if ($icon)
    <i class="{{ $icon }}"></i>
  @endif
  {{ $label }}
</button>
