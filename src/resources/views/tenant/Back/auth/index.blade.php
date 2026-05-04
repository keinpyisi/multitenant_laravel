@extends('tenant.Back.layouts.master')

@php
  $headingText = $text['900'] ?? 'text-gray-900';
  $subtleText = $text['600'] ?? 'text-gray-600';
  $mutedText = $text['500'] ?? 'text-gray-500';
  $panelBorder = $neutral['border'] ?? 'border-gray-200';
  $focusRing = $theme['focus_ring'] ?? 'focus-visible:ring-2 focus-visible:ring-offset-2';
  $bgClass = $theme['bg'] ?? 'bg-indigo-600';
@endphp

@section('content')
  <div class="container mx-auto px-4 py-6" x-data="Object.assign({ tableDense: false }, master_auths_index())">
    @include('tenant.Back.components.global_loading')
    <div class="space-y-6">
      <!-- Header -->
      <div class="flex items-start justify-between gap-3">
        <div>
          <h1 class="{{ $headingText }} text-2xl font-semibold tracking-tight">
            {{ tenant_trans('lang.auth_master') }}
          </h1>
          <p class="{{ $subtleText }} mt-1 text-sm">
            {{ tenant_trans('lang.auth_master_desc') }}
          </p>
        </div>
        <div class="flex items-center gap-2">

          @has_any_permission([\App\Enums\Permission::EDIT_PERMISSION_MASTER])
            <!-- Brand button (solid, themed) -->
            <x-back::button :color="true" icon="fas fa-plus" label="{{ tenant_trans('lang.new_registration') }}"
              on-click="openAddDialog()" />
          @endhas_any_permission
        </div>
      </div>

      <!-- Filters -->
      <div
        class="{{ $rounded ?? 'rounded-md' }} {{ $neutral['border'] ?? 'border-gray-200' }} {{ $surface['panel'] ?? 'bg-white/90' }} shadow-xs border">
        <div class="p-6">
          <div class="mb-4 flex items-center justify-between">
            <h2 class="{{ $headingText }} text-lg font-semibold">{{ tenant_trans('lang.search_conditions') }}</h2>
            <div class="{{ $mutedText }} text-xs">{{ tenant_trans('index.text_074') }}</div>
          </div>

          <div @keydown.window.enter="loadRoles(1)" @keydown.window.escape="searchKeyword = ''"
            @keydown.window="
 if ($event.key === '/' && !['INPUT','TEXTAREA'].includes($event.target.tagName)) {
 $event.preventDefault();
 $refs.kw?.focus()
 }
 ">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
              <div class="md:col-span-2">
                <x-back::search-input debounce="250" id="auth_kw" label="{{ tenant_trans('lang.search_keyword') }}"
                  model="searchKeyword"
                  placeholder="{{ tenant_trans('lang.col_role_name') }} / {{ tenant_trans('lang.col_permission_name') }}"
                  x-ref="kw" />
              </div>

              <div>
                <x-back::dropdown label="{{ tenant_trans('lang.auth') }}" model="selectedPermission"
                  options="availablePermissionsForFilter" text-key="display" value-key="name" />

              </div>

              <div class="mt-1 flex items-center justify-end gap-2 md:col-span-3">
                <x-back::button icon="fas fa-eraser" on-click="clear()"
                  type="button">{{ tenant_trans('index.clear') }}</x-back::button>
                <x-back::button :color="true" icon="fas fa-search" on-click="loadRoles(1)">
                  {{ tenant_trans('lang.search') }}
                </x-back::button>
              </div>
            </div>

            <!-- Active filters summary -->
            <div class="mt-3 flex flex-wrap gap-2 text-xs" x-show="searchKeyword || selectedPermission" x-transition>
              <span class="{{ $mutedText }}">{{ tenant_trans('index.applied_filters') }}:</span>
              <template x-if="searchKeyword">
                <span
                  class="{{ $neutral['border'] ?? 'border-gray-300' }} rounded-full border border-gray-200 px-2 py-0.5">
                  {{ tenant_trans('lang.search_keyword') }}: <strong x-text="searchKeyword"></strong>
                </span>
              </template>
              <template x-if="selectedPermission">
                <span
                  class="{{ $neutral['border'] ?? 'border-gray-300' }} rounded-full border border-gray-200 px-2 py-0.5">
                  {{ tenant_trans('lang.permission') }}: <strong x-text="selectedPermission"></strong>
                </span>
              </template>
            </div>
          </div>
        </div>
      </div>

      <!-- Roles list -->
      <div
        class="{{ $rounded ?? 'rounded-md' }} {{ $neutral['border'] ?? 'border-gray-200' }} {{ $surface['panel'] ?? 'bg-white/90' }} shadow-xs border">
        <div class="p-6">
          <div class="mb-4 flex items-center justify-between">
            <h2 class="{{ $headingText }} text-lg font-semibold">{{ tenant_trans('lang.roles_list') }}</h2>
          </div>

          <!-- Metrics -->
          <div class="{{ $subtleText }} mb-3 flex items-center justify-between text-sm">
            <div>
              <template x-if="loading"><span
                  class="{{ $mutedText }} ml-1">{{ tenant_trans('index.text_076') }}</span></template>
            </div>
            <div class="{{ $mutedText }} hidden md:block">{{ tenant_trans('index.text_077') }}</div>
          </div>

          <!-- Loading skeleton -->
          <template x-if="loading">
            <div class="space-y-2">
              <div class="{{ $rounded ?? 'rounded-md' }} {{ $neutral['bgSoft'] ?? 'bg-gray-100' }} h-10 animate-pulse">
              </div>
              <div class="{{ $rounded ?? 'rounded-md' }} {{ $neutral['bgSoft'] ?? 'bg-gray-100' }} h-10 animate-pulse">
              </div>
              <div class="{{ $rounded ?? 'rounded-md' }} {{ $neutral['bgSoft'] ?? 'bg-gray-100' }} h-10 animate-pulse">
              </div>
            </div>
          </template>

          <!-- Empty state -->
          <template x-if="!loading && (!roles || roles.length === 0)">
            <div
              class="{{ $rounded ?? 'rounded-md' }} {{ $panelBorder }} flex flex-col items-center justify-center border border-dashed p-10 text-center">
              <svg class="{{ $mutedText }} mb-3 h-8 w-8" fill="currentColor" viewBox="0 0 24 24">
                <path d="M12 7a5 5 0 100 10 5 5 0 000-10z" />
                <path
                  d="M19 7h-1.18A3 3 0 0015 5h-6a3 3 0 00-2.82 2H5a2 2 0 00-2 2v6a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2z" />
              </svg>
              <p class="{{ $subtleText }} text-sm">{{ tenant_trans('lang.no_setting') }}</p>
            </div>
          </template>

          <!-- Table -->
          <div :class="tableDense ? 'text-sm' : ''" class="relative overflow-x-auto"
            x-show="!loading && roles && roles.length > 0">
            @php
              $columns = [
                  ['label' => tenant_trans('lang.col_number'), 'field' => 'no'],
                  ['label' => tenant_trans('lang.col_role_name'), 'field' => 'name'],
                  [
                      'label' => tenant_trans('lang.col_permission_name'),
                      'field' => 'permissions',
                      'type' => 'badge',
                      'classFunction' => 'getPermissionClass',
                  ],
              ];
              $rowActions = [];
              if (has_any_permission([\App\Enums\Permission::EDIT_PERMISSION_MASTER])) {
                  $rowActions = [
                      [
                          'icon' => 'fas fa-copy', // ⬅ Clone icon
                          'class' =>
                              'px-2 py-1 ' .
                              ($theme['text']['600'] ?? 'text-indigo-600') .
                              ' hover:' .
                              ($theme['text']['800'] ?? 'text-indigo-800'),
                          'onClick' => 'cloneRole(record.id)', // ⬅ calls Alpine method below
                          'title' => 'コピーして新規作成',
                      ],
                      [
                          'icon' => 'fas fa-pencil',
                          'class' =>
                              'px-2 py-1 ' .
                              ($theme['text']['600'] ?? 'text-indigo-600') .
                              ' hover:' .
                              ($theme['text']['800'] ?? 'text-indigo-800'),
                          'onClick' => 'editRole(record.id)',
                      ],
                      [
                          'icon' => 'fas fa-trash',
                          'class' =>
                              'px-2 py-1 ' .
                              ($danger['text']['500'] ?? 'text-red-500') .
                              ' hover:' .
                              ($danger['text']['700'] ?? 'text-red-700'),
                          'onClick' => 'deleteRole(record.id)',
                      ],
                  ];
              }
            @endphp

            <x-back::table :actions="$rowActions" :columns="$columns" :loading="'loading'" :records="'roles'">
              <x-slot:caption>
                {{-- Left: totals / range --}}
                <div class="flex flex-wrap items-center gap-2">
                  <span
                    class="{{ $panelBorder }} {{ $subtleText }} inline-flex items-center gap-1 rounded-full border border-gray-200 px-2.5 py-1">
                    <i class="fas fa-database"></i>
                    <span>{{ tenant_trans('index.text_078') }}</span>
                    <strong class="{{ $headingText }}" x-text="totalCount?.toLocaleString()"></strong>
                  </span>

                  <span
                    class="{{ $panelBorder }} {{ $subtleText }} inline-flex items-center gap-1 rounded-full border border-gray-200 px-2.5 py-1">
                    <i class="fas fa-list-ol"></i>
                    <span>{{ tenant_trans('index.display') }}</span>
                    <strong class="{{ $headingText }}"
                      x-text="`${showing_from?.toLocaleString()}–${showing_to?.toLocaleString()}`"></strong>
                    <span class="{{ $mutedText }}">/</span>
                    <span x-text="totalCount?.toLocaleString()"></span><span>{{ tenant_trans('index.text_080') }}</span>
                  </span>

                  <template x-if="searchKeyword">
                    <span
                      class="{{ $panelBorder }} {{ $subtleText }} inline-flex items-center gap-1 rounded-full border border-gray-200 px-2.5 py-1">
                      <i class="fas fa-filter"></i>
                      <span>{{ tenant_trans('lang.search_keyword') }}:</span>
                      <strong class="{{ $headingText }}" x-text="searchKeyword"></strong>
                    </span>
                  </template>
                </div>

                {{-- Right: progress + reset --}}
                <div class="flex w-full items-center gap-3 md:w-72">
                  <div class="w-full" x-cloak x-show="metricsReady">
                    <div class="{{ $panelBorder }} h-2 overflow-hidden rounded-full border">
                      <div :aria-valuenow='percentShownSoFar' :style="'width: ' + percentShownSoFar + '%'"
                        :title='percentShownSoFar + "%"' aria-valuemax="100" aria-valuemin="0"
                        class="{{ $bgClass }} h-full transition-all duration-300" role="progressbar">
                      </div>
                    </div>

                    <div class="{{ $mutedText }} mt-1 text-right text-xs" x-text="percentShownSoFar() + '%'">
                    </div>
                  </div>

                  <button @click="clear()"
                    class="{{ $panelBorder }} {{ $subtleText }} hover:{{ $headingText }} {{ $focusRing }} focus-visible:outline-hidden inline-flex items-center justify-center rounded-md border border-gray-200 px-2.5 py-1.5 text-xs"
                    type="button">
                    <i class="fas fa-rotate-left mr-1"></i>{{ tenant_trans('index.reset') }}</button>
                </div>
              </x-slot:caption>
            </x-back::table>
          </div>

          @include('tenant.Back.layouts.paginate')

          @has_any_permission([\App\Enums\Permission::EDIT_PERMISSION_MASTER])
            {{-- @include('tenant.Back.layouts.csv_buttons') --}}
            @include('tenant.Back.modals.auth.create')
            @include('tenant.Back.modals.auth.edit')
          @endhas_any_permission
        </div>
      </div>
    </div>
  </div>
@endsection
