{{-- resources/views/admin/pages/admins/users/list.blade.php --}}
<x-app-layout>
  {{-- Vite のエントリ --}}

  <div class="mx-auto max-w-screen-2xl bg-gray-50 p-4 md:p-6 2xl:p-10">
    <div class="mx-auto max-w-7xl" x-data="adminUsers()" x-init="init()">
      <!-- Header -->
      <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h2 class="text-2xl font-bold text-gray-900">{{ tenant_trans('list.text_006') }}</h2>
        <div class="flex flex-wrap gap-2">
          <x-admin::button :action="[
              'label' => '新規',
              'type' => 'button',
              'class' => 'px-5 py-2.5 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 shadow-xs',
          ]" x-on:click="openCreateModal()" />

          <x-admin::button :action="[
              'label' => '削除',
              'type' => 'button',
              'class' => 'px-5 py-2.5 bg-red-600 text-white rounded-lg hover:bg-red-700 shadow-xs',
          ]" x-bind:disabled="selected.size === 0" x-on:click="bulkDelete()" />

        </div>
      </div>

      <!-- Search -->
      <div class="mb-6">
        <x-admin::input-field
          class="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 pr-10 text-gray-900 placeholder-gray-400 transition-colors duration-200 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200"
          label="{{ tenant_trans('list.search') }}" name="searchInput" placeholder="{{ tenant_trans('list.text_016') }}"
          type="search" x-model="query" x-on:input="onSearch()" />
      </div>

      <!-- Table -->
      <div class="shadow-xs rounded-xl border border-gray-200 bg-white">
        <div class="max-h-[70vh] overflow-auto">
          <table class="w-full text-left text-sm">
            <thead class="sticky top-0 z-10 border-b border-gray-200 bg-gray-50">
              <tr>
                <th class="w-12 px-4 py-3">
                  <input aria-label="{{ tenant_trans('list.text_017') }}"
                    class="h-4 w-4 rounded-sm border-gray-300 text-emerald-600 focus:ring-emerald-500" type="checkbox"
                    x-on:change="toggleAll($event)" x-ref="selectAll">
                </th>
                <th class="px-6 py-3 text-xs font-semibold tracking-wider text-gray-600">ID</th>
                <th class="px-6 py-3 text-xs font-semibold tracking-wider text-gray-600">
                  {{ tenant_trans('list.text_007') }}</th>
                <th class="px-6 py-3 text-xs font-semibold tracking-wider text-gray-600">
                  {{ tenant_trans('list.text_008') }}</th>
                <th class="px-6 py-3 text-xs font-semibold tracking-wider text-gray-600">
                  {{ tenant_trans('list.text_009') }}</th>
                <th class="px-6 py-3 text-xs font-semibold tracking-wider text-gray-600">
                  {{ tenant_trans('list.text_010') }}</th>
              </tr>
            </thead>
            <tbody class="admin_table">
              <template x-if="loading">
                <tr>
                  <td class="px-6 py-6" colspan="6">
                    <div class="animate-pulse space-y-3">
                      <div class="h-4 w-3/4 rounded-sm bg-gray-200"></div>
                      <div class="h-4 w-1/2 rounded-sm bg-gray-200"></div>
                      <div class="h-4 w-2/3 rounded-sm bg-gray-200"></div>
                    </div>
                  </td>
                </tr>
              </template>

              <template x-if="!loading && pageItems.length === 0">
                <tr>
                  <td class="px-6 py-12" colspan="6">
                    <div class="text-center">
                      <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-gray-100">
                        <i class="fa fa-user text-gray-500"></i>
                      </div>
                      <h3 class="text-base font-semibold">{{ tenant_trans('list.text_011') }}</h3>
                      <p class="mt-1 text-sm text-gray-600">{{ tenant_trans('list.text_012') }}</p>
                    </div>
                  </td>
                </tr>
              </template>

              <template :key="row.id" x-for="row in pageItems">
                <tr @dblclick="openEditModal(row.id)" class="hover:bg-gray-50">
                  <td class="px-4 py-3">
                    <input :aria-label="`選択: ${row.user_name}`" :checked="selected.has(row.id)" :value="row.id"
                      @change="toggle(row.id, $event)"
                      class="h-4 w-4 rounded-sm border-gray-300 text-emerald-600 focus:ring-emerald-500"
                      type="checkbox">
                  </td>

                  <td class="px-6 py-3 font-medium text-gray-900" x-text="row.id"></td>

                  <!-- Clickable LoginId -->
                  <td class="px-6 py-3">
                    <span :title="`編集: ${row.login_id}`" @click.stop="openEditModal(row.id)"
                      @keydown.enter.prevent="openEditModal(row.id)" @keydown.space.prevent="openEditModal(row.id)"
                      class="inline-flex cursor-pointer items-center gap-1 text-emerald-700 hover:text-emerald-800 hover:underline"
                      role="button" tabindex="0">
                      <i aria-hidden="true" class="fa fa-pen-to-square text-[11px]"></i>
                      <span class="tabular-nums" x-text="row.login_id"></span>
                    </span>
                  </td>

                  <td class="px-6 py-3 text-gray-700" x-text="row.user_name"></td>
                  <td class="px-6 py-3 text-gray-700" x-text="row.updated_at"></td>
                  <td class="px-6 py-3 text-gray-700" x-text="row.edited_by || '—'"></td>
                </tr>
              </template>

            </tbody>
          </table>
        </div>
      </div>

      <!-- Pagination -->
      <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="text-sm text-gray-600" x-text="rangeLabel()"></div>
        <nav class="flex items-center gap-1">
          <button
            class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50"
            type="button" x-bind:disabled="page === 1"
            x-on:click="go(page-1)">{{ tenant_trans('list.text_013') }}</button>
          <template :key="n" x-for="n in pages">
            <button
              :class="n === page ? 'bg-emerald-600 text-white' :
                  'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50'"
              class="rounded-md px-3 py-2 text-sm" type="button" x-on:click="go(n)" x-text="n"></button>
          </template>
          <button
            class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50"
            type="button" x-bind:disabled="page === pages"
            x-on:click="go(page+1)">{{ tenant_trans('list.text_014') }}</button>
        </nav>
      </div>
    </div>
  </div>
</x-app-layout>
