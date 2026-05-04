<x-app-layout>
  @php
    $modes = ['on', 'scheduled', 'off'];
    $initialMode = strtolower($json_data['maintenance'] ?? 'off');
    if (!in_array($initialMode, $modes, true)) {
        $initialMode = 'off';
    }

    $frontChecked = ($json_data['front_site'] ?? '') === 'frontend';
    $backChecked = ($json_data['back_site'] ?? '') === 'backend';

    $term = is_array($json_data['maintenance_term'] ?? null) ? $json_data['maintenance_term'] : [];
    $initialStart = $term['maintanance_term_start'] ?? ($term['maintenance_term_start'] ?? null);
    $initialEnd = $term['maintanance_term_end'] ?? ($term['maintenance_term_end'] ?? null);

    $allowIpText = isset($json_data['allow_ip']) ? implode(PHP_EOL, (array) $json_data['allow_ip']) : '';
  @endphp

  <div class="mx-auto max-w-screen-2xl bg-white p-4 md:p-6 2xl:p-10" x-data="AdminMaintenance({ initialMode: @js($initialMode) })" x-init="init()">
    <!-- … header … -->

    <div class="shadow-xs rounded-xl border border-gray-100 bg-white">
      <form action="{{ route('admin.maitenance.store') }}" enctype="multipart/form-data" id="create-tenant" method="POST">
        @csrf

        <!-- 対象サイト -->
        <section class="rounded-lg border-b border-gray-100 bg-white p-5">
          <!-- … -->
          <div class="flex flex-wrap gap-6">
            <x-admin::checkbox :checked="$frontChecked" label="{{ tenant_trans('index.text_069') }}" name="front_site"
              value="frontend" />
            <x-admin::checkbox :checked="$backChecked" label="{{ tenant_trans('index.text_070') }}" name="back_site"
              value="backend" />
          </div>
        </section>

        <!-- ラジオ（x-model は root の mode を参照） -->
        <section class="rounded-lg bg-white p-5">
          <h4 class="mb-4 text-lg font-semibold text-gray-900">{{ tenant_trans('index.text_062') }}</h4>

          <div class="space-y-3">
            <label class="inline-flex items-center gap-2">
              <input @checked(old('maintenance', $initialMode) === 'on') class="h-4 w-4 border-gray-300 text-blue-600 focus:ring-blue-500"
                name="maintenance" type="radio" value="on" x-model="mode" />
              <span class="text-xs text-gray-500">ON</span>
            </label>

            <label class="inline-flex items-center gap-2">
              <input @checked(old('maintenance', $initialMode) === 'scheduled') class="h-4 w-4 border-gray-300 text-blue-600 focus:ring-blue-500"
                name="maintenance" type="radio" value="scheduled" x-model="mode" />
              <span class="text-xs text-gray-500">{{ tenant_trans('index.text_063') }}</span>
            </label>

            <label class="inline-flex items-center gap-2">
              <input @checked(old('maintenance', $initialMode) === 'off') class="h-4 w-4 border-gray-300 text-blue-600 focus:ring-blue-500"
                name="maintenance" type="radio" value="off" x-model="mode" />
              <span class="text-xs text-gray-500">OFF</span>
            </label>
          </div>

          <div class="mt-5">
            <div class="mb-2 flex items-center gap-2">
              <span class="text-sm font-medium text-gray-800">{{ tenant_trans('index.text_064') }}</span>
              <span class="rounded-full border border-gray-200 px-2 py-0.5 text-xs text-gray-600"
                x-text="mode === 'scheduled' ? '有効' : '無効'"></span>
            </div>

            <div x-show="mode === 'scheduled'" x-transition>
              <div class="flatpickr flex items-center gap-2" id="maintenance_term-datepicker-wrap">
                <input @if ($initialEnd) data-end="{{ $initialEnd }}" @endif
                  @if ($initialStart) data-start="{{ $initialStart }}" @endif autocomplete="off"
                  class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500"
                  data-input id="maintenance_term-datepicker" name="maintenance_term"
                  placeholder="{{ tenant_trans('index.text_071') }}" type="text" />
                <!-- calendar toggle button -->
                <button aria-label="Open calendar" class="input-button rounded-md border border-gray-300 p-2"
                  data-toggle type="button">
                  <!-- simple calendar svg -->
                  <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                    xmlns="http://www.w3.org/2000/svg">
                    <path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"
                      stroke-linecap="round" stroke-linejoin="round" stroke-width="2" />
                  </svg>
                </button>
                <!-- clear button (optional) -->
                <button aria-label="Clear" class="input-button rounded-md border border-gray-300 p-2" data-clear
                  type="button">×</button>
              </div>

              @error('maintenance_term')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
              @enderror
              <p class="mt-2 text-xs text-gray-500">期間は「{{ now()->format('Y/m/d H:i') }}」以降で設定してください。</p>
            </div>

            <div x-cloak x-show="mode !== 'scheduled'">
              <div class="rounded-lg border border-dashed border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600">
                {{ tenant_trans('index.text_065') }}</div>
            </div>
          </div>

          <div class="mt-6">
            <x-admin::textareas :value="$allowIpText" description="あなたの IP：{{ request()->ip() }}"
              label="{{ tenant_trans('index.text_072') }}" name="allow_ip"
              placeholder="{{ tenant_trans('index.text_073') }}" rows="4" />
          </div>
          <div class="mt-6">
            <x-admin::textareas :value="$json_data['front_main_message'] ?? ''" class="w-full rounded-lg border border-gray-200 focus:border-blue-500"
              label="Front Site Maintenance Page Message" name="front_main_message" />
          </div>
          <div class="mt-6">
            <x-admin::textareas :value="$json_data['back_main_message'] ?? ''" class="w-full rounded-lg border border-gray-200 focus:border-blue-500"
              label="Backend Site Maintenance Page Message" name="back_main_message" />
          </div>

        </section>

        <!-- メッセージ …（省略: そのまま） -->

        <div class="flex justify-end border-t border-gray-100 p-5">
          <x-admin::button :action="[
              'label' => '保存',
              'type' => 'submit',
              'class' =>
                  'px-6 py-2.5 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors duration-200 focus:outline-hidden focus:ring-2 focus:ring-blue-500 focus:ring-offset-2',
          ]" />
        </div>
      </form>

      <!-- List (Alpine-driven) -->
      <div class="border-t border-gray-100 px-6 py-8">
        <h3 class="mb-4 text-xl font-semibold text-gray-900">{{ tenant_trans('index.text_066') }}</h3>

        <div class="overflow-hidden rounded-lg border border-gray-100">
          <table class="w-full text-left text-sm">
            <thead class="border-b border-gray-100 bg-gray-50">
              <tr>
                <th class="px-6 py-3 text-xs font-semibold uppercase tracking-wider text-gray-600">Client Name</th>
                <th class="px-6 py-3 text-xs font-semibold uppercase tracking-wider text-gray-600">
                  {{ tenant_trans('index.text_067') }}</th>
                <th class="px-6 py-3 text-xs font-semibold uppercase tracking-wider text-gray-600">
                  {{ tenant_trans('index.period') }}</th>
              </tr>
            </thead>
            <tbody class="bg-white">
              <tr x-show="loading">
                <td class="px-6 py-8 text-center text-gray-500" colspan="3">{{ tenant_trans('index.text_018') }}
                </td>
              </tr>
              <tr x-show="!loading && items.length === 0">
                <td class="px-6 py-8 text-center text-gray-500" colspan="3">{{ tenant_trans('index.text_028') }}
                </td>
              </tr>
              <template :key="row.id" x-for="row in items">
                <tr class="bg-white hover:bg-gray-50">
                  <td @click="openEdit(row.id)" class="cursor-pointer px-6 py-4 text-sm text-blue-600 underline"
                    x-text="row.account_name"></td>
                  <td class="whitespace-nowrap px-6 py-4 font-medium text-gray-700" x-text="row.status"></td>
                  <td class="whitespace-nowrap px-6 py-4 font-medium text-gray-700" x-text="row.term"></td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>

        <div class="mt-6 flex justify-center">
          <nav class="flex items-center gap-2">
            <button :disabled="currentPage <= 1" @click="go(currentPage - 1)"
              class="rounded-sm bg-red-500 px-3 py-1 text-white hover:bg-red-600 disabled:opacity-50">Previous</button>

            <template :key="page" x-for="page in pages()">
              <button :class="page === currentPage ? 'bg-blue-500' : 'bg-red-500 hover:bg-red-600'" @click="go(page)"
                class="mx-1 rounded-sm px-3 py-1 text-white" x-text="page"></button>
            </template>

            <button :disabled="currentPage >= totalPages" @click="go(currentPage + 1)"
              class="rounded-sm bg-red-500 px-3 py-1 text-white hover:bg-red-600 disabled:opacity-50">Next</button>
          </nav>
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
