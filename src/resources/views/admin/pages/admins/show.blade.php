<x-app-layout>
  <div class="mx-auto max-w-screen-2xl bg-white p-4 md:p-6 2xl:p-10" x-data="AdminTenantUsers('{{ $tenant->domain }}')" x-init="init()">
    {{-- Header --}}
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <h2 class="text-2xl font-bold text-gray-800">{{ tenant_trans('show.text_001') }}</h2>
    </div>

    {{-- Tabs (URL hash-aware) --}}
    <div class="mb-6" x-data="tenantTabs()" x-init="init()">
      <h2 class="shadow-xs mb-4 rounded-lg bg-white p-4 text-xl font-bold text-gray-800">
        {{ $tenant->client_name }}（{{ $tenant->domain }}）
      </h2>

      {{-- Tablist --}}
      <div aria-label="Tenant sections"
        class="flex overflow-x-auto rounded-t-lg border-b border-gray-100 bg-white px-2 sm:px-4" role="tablist">
        <template :key="t.key" x-for="(t, i) in tabs">
          <button :aria-controls="`panel-${t.key}`" :aria-selected="active === i"
            :class="active === i ?
                'border-b-2 border-emerald-600 text-emerald-600' :
                'text-gray-500 hover:text-emerald-600'"
            :id="`tab-${t.key}`" :tabindex="active === i ? 0 : -1" @click="go(i)" @keydown.left.prevent="focusPrev()"
            @keydown.right.prevent="focusNext()" class="px-5 py-4 text-sm font-medium transition" role="tab"
            type="button">
            <span x-text="t.label"></span>
          </button>
        </template>
      </div>

      <div class="shadow-xs rounded-b-lg bg-white">
        {{-- ================= Details ================= --}}
        <section :aria-labelledby="'tab-' + tabs[index('details')].key" :id="'panel-' + tabs[index('details')].key"
          class="p-6" role="tabpanel" x-show="active === index('details')" x-transition>
          <form action="{{ route('admin.tenants.update', $tenant->id) }}" class="space-y-6"
            enctype="multipart/form-data" method="POST">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
              {{-- Account Name (read-only but submitted) --}}
              <div>
                <label class="mb-1 block text-sm font-medium text-gray-700">{{ tenant_trans('show.text_002') }}<span
                    class="ml-1 text-red-600">*</span>
                </label>
                <div class="rounded-md border border-gray-200 bg-gray-50 px-4 py-2.5 text-gray-700">
                  {{ $tenant->account_name }}
                </div>
                <input name="account_name" type="hidden" value="{{ $tenant->account_name }}">
              </div>

              {{-- Client Name --}}
              <div>
                <x-admin::input-field :value="old('client_name', $tenant->client_name)" id="client_name" label="クライアント名" maxlength="64"
                  name="client_name" placeholder="{{ tenant_trans('show.text_054') }}" required />
              </div>

              {{-- Kana --}}
              <div>
                <x-admin::input-field :value="old('kana', $tenant->kana)" description="全角カタカナ推奨。" id="kana"
                  label="{{ tenant_trans('show.text_055') }}" maxlength="64" name="kana"
                  placeholder="{{ tenant_trans('show.text_056') }}" required />
              </div>

              {{-- PIC --}}
              <div>
                <x-admin::input-field :value="old('person_in_charge', $tenant->person_in_charge)" id="person_in_charge" label="責任者名" maxlength="64"
                  name="person_in_charge" placeholder="{{ tenant_trans('show.text_057') }}" />
              </div>

              {{-- Logo --}}
              <div>
                <x-admin::input-field accept="image/*" description="PNG/SVG推奨。正方形に近いと一覧が綺麗です。" id="logo"
                  label="{{ tenant_trans('show.text_058') }}" name="logo" type="file" />
                @php
                  $logoPath = $tenant->logo;
                  $domain = $logoPath ? explode('/', $logoPath)[0] : null;
                  $file = $logoPath ? basename($logoPath) : null;
                @endphp
                @if ($file)
                  <div class="mt-2 w-fit rounded-lg border bg-white p-2">
                    <img alt="{{ tenant_trans('show.text_059') }}" class="h-20 w-auto object-contain"
                      src="{{ route('tenant.logo', ['domain' => $domain, 'file' => $file]) }}">
                  </div>
                @endif
                @error('logo')
                  <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
              </div>

              {{-- Support Mail --}}
              <div>
                <x-admin::input-field :value="old('support_mail', $tenant->support_mail)" autocomplete="email" id="support_mail" label="お問い合わせメールアドレス"
                  maxlength="120" name="support_mail" placeholder="{{ tenant_trans('show.text_060') }}"
                  type="email" />
              </div>

              {{-- General Email --}}
              <div>
                <x-admin::input-field :value="old('e_mail', $tenant->e_mail)" autocomplete="email" id="e_mail" label="メールアドレス"
                  maxlength="120" name="e_mail" placeholder="{{ tenant_trans('show.text_061') }}" type="email" />
              </div>

              {{-- Tel --}}
              <div>
                <x-admin::input-field :value="old('tel', $tenant->tel)" autocomplete="tel" id="tel" label="電話番号" maxlength="20"
                  name="tel" placeholder="01-123-3345" type="tel" />
              </div>

              {{-- Fax --}}
              <div>
                <x-admin::input-field :value="old('fax_number', $tenant->fax_number)" id="fax_number" label="FAX番号" maxlength="20" name="fax_number"
                  placeholder="01-123-3345" type="tel" />
              </div>

              {{-- Website --}}
              <div>
                <x-admin::input-field :value="old('homepage', $tenant->homepage ?? '')" autocomplete="url" id="homepage" label="ホームページ" maxlength="200"
                  name="homepage" placeholder="https://www.example.com" type="url" />
              </div>

              {{-- Zip --}}
              <div>
                <x-admin::input-field :value="old('post_code', $tenant->post_code)" id="post_code" label="郵便番号" maxlength="16" name="post_code"
                  placeholder="134-0084" />
              </div>

              {{-- Address --}}
              <div class="md:col-span-2">
                <x-admin::textareas :rows="3" :value="old('address', $tenant->address)"
                  class="w-full rounded-lg border border-gray-200 p-3 transition duration-200 focus:border-emerald-500 focus:ring focus:ring-emerald-100"
                  id="address" label="{{ tenant_trans('show.address') }}" name="address"
                  placeholder="{{ tenant_trans('show.text_063') }}" />
                @error('address')
                  <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
              </div>

              {{-- Note --}}
              <div class="md:col-span-2">
                <x-admin::textareas :rows="3" :value="old('note', $tenant->note)"
                  class="w-full rounded-lg border border-gray-200 p-3 transition duration-200 focus:border-emerald-500 focus:ring focus:ring-emerald-100"
                  id="note" label="{{ tenant_trans('show.remarks') }}" name="note"
                  placeholder="{{ tenant_trans('show.text_065') }}" />
                @error('note')
                  <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
              </div>
            </div>

            <div class="flex justify-end">
              <button
                class="shadow-xs focus:outline-hidden inline-flex items-center gap-2 rounded-md bg-emerald-600 px-6 py-2.5 text-sm font-medium text-white transition hover:bg-emerald-700 focus:ring-2 focus:ring-emerald-500"
                type="submit">
                <i class="fa fa-check"></i>{{ tenant_trans('show.text_003') }}</button>
            </div>
          </form>
        </section>

        {{-- ================= Usage ================= --}}
        <section :aria-labelledby="'tab-' + tabs[index('usage')].key" :id="'panel-' + tabs[index('usage')].key"
          class="p-6" role="tabpanel" x-show="active === index('usage')" x-transition>
          <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
            {{-- Overall --}}
            <div class="shadow-xs rounded-lg border border-gray-100 bg-white p-6 transition hover:shadow-md">
              <h3 class="mb-4 flex items-center text-lg font-semibold text-gray-800">
                <i class="fa fa-database mr-2 text-emerald-600"></i>{{ tenant_trans('show.text_004') }}
              </h3>
              <div class="space-y-3">
                <div class="flex items-center justify-between">
                  <span class="text-gray-600">{{ tenant_trans('show.text_005') }}</span>
                  <span class="font-medium text-gray-900">{{ $all_usage['total_size'] }}</span>
                </div>
                <div class="flex items-center justify-between">
                  <span class="text-gray-600">{{ tenant_trans('show.text_006') }}</span>
                  <span class="font-medium text-gray-900">{{ $all_usage['free_space'] }}</span>
                </div>
                <div class="flex items-center justify-between">
                  <span class="text-gray-600">{{ tenant_trans('show.text_007') }}</span>
                  <span class="font-medium text-gray-900">{{ $all_usage['used_space'] }}</span>
                </div>
                <div class="flex items-center justify-between">
                  <span class="text-gray-600">{{ tenant_trans('show.text_008') }}</span>
                  <span class="font-medium text-gray-900">{{ $all_usage['usage_rate'] }}</span>
                </div>
              </div>
            </div>

            {{-- Client attachments --}}
            <div class="shadow-xs rounded-lg border border-gray-100 bg-white p-6 transition hover:shadow-md">
              <h3 class="mb-4 flex items-center text-lg font-semibold text-gray-800">
                <i class="fa fa-paperclip mr-2 text-blue-600"></i>{{ tenant_trans('show.text_009') }}
              </h3>
              <div class="flex items-center justify-between">
                <span class="text-gray-600">{{ tenant_trans('show.text_010') }}</span>
                <span class="font-medium text-gray-900">{{ $client_usage['total_size'] }}</span>
              </div>
            </div>

            {{-- Donut chart (ApexChart.js via Alpine) --}}
            <div
              class="shadow-xs rounded-lg border border-gray-100 bg-white p-6 transition hover:shadow-md lg:col-span-2"
              x-data="usageDonut(@js($all_usage['usage_rate'] ?? null))" x-init="render()">
              <h3 class="mb-4 flex items-center text-lg font-semibold text-gray-800">
                <i class="fa fa-chart-pie mr-2 text-purple-600"></i>{{ tenant_trans('show.text_011') }}
              </h3>
              <div class="flex h-56 w-full items-center justify-center text-gray-400">
                <div class="h-full w-full" x-ref="holder"></div>
              </div>
            </div>

        </section>

        {{-- ================= Auth ================= --}}
        <section :aria-labelledby="'tab-' + tabs[index('auth')].key" :id="'panel-' + tabs[index('auth')].key"
          class="p-6" role="tabpanel" x-show="active === index('auth')" x-transition>
          <div class="mx-auto max-w-3xl">
            <div class="shadow-xs mb-6 rounded-r-lg border-l-4 border-red-400 bg-red-50 p-4">
              <div class="space-y-1 text-sm text-red-700">
                <p>{{ tenant_trans('show.text_012') }}</p>
                <p>{{ tenant_trans('show.text_013') }}</p>
              </div>
            </div>

            <div class="shadow-xs rounded-lg border border-gray-200 bg-white p-6">
              <h2 class="mb-6 flex items-center text-xl font-semibold text-gray-800">
                <i class="fa fa-key mr-2 text-emerald-600"></i>{{ tenant_trans('show.text_014') }}
              </h2>

              <div class="space-y-4">
                <div>
                  <label class="text-sm font-medium text-gray-700">{{ tenant_trans('show.text_015') }}</label>
                  <div class="mt-1 flex items-center justify-between rounded-lg border border-gray-200 bg-white p-3">
                    <span class="text-gray-600">{{ tenant_trans('show.text_016') }}</span>
                    <span class="font-semibold text-gray-900">{{ $tenant->domain }}</span>
                  </div>
                </div>
                <form action="{{ route('admin.tenants.reset', $tenant->domain) }}" method="POST" x-ref="resetForm">
                  @csrf
                  <div>
                    <label class="text-sm font-medium text-gray-700">{{ tenant_trans('show.password') }}</label>
                    <div class="mt-1 flex items-center justify-between rounded-lg border border-gray-200 bg-white p-3">
                      @php
                        $success = session('success') ?? [];
                        $basic = is_array($success) ? $success['basic_pass'] ?? null : null;
                      @endphp
                      <span class="text-gray-600">{{ tenant_trans('show.text_018') }}</span>
                      <span class="font-semibold text-gray-900">{{ $basic ? $basic : '********' }}</span>
                    </div>
                  </div>

                  <div class="mt-8 flex justify-end">
                    <button @click="confirmBasicReset"
                      class="focus:outline-hidden inline-flex items-center gap-2 rounded-md bg-red-600 px-6 py-2.5 text-sm font-medium text-white transition hover:bg-red-700 focus:ring-2 focus:ring-red-500"
                      type="button">
                      <i class="fa fa-rotate-right"></i>{{ tenant_trans('show.text_019') }}</button>
                  </div>
                </form>

              </div>
            </div>
          </div>
        </section>

        {{-- ================= Users ================= --}}
        <section :aria-labelledby="'tab-' + tabs[index('users')].key" :id="'panel-' + tabs[index('users')].key"
          class="p-6" role="tabpanel" x-show="active === index('users')" x-transition>
          <div class="shadow-xs rounded-lg bg-white">
            <div class="p-6">
              <div class="mb-6 flex items-center justify-between">
                <h2 class="flex items-center text-xl font-semibold text-gray-800">
                  <i class="fa fa-users mr-2 text-emerald-600"></i>{{ tenant_trans('show.text_020') }}
                </h2>
                <div class="flex gap-2">
                  <button @click="addUser()"
                    class="focus:outline-hidden inline-flex items-center gap-2 rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 focus:ring-2 focus:ring-emerald-500"
                    type="button">
                    <i class="fa fa-plus"></i>{{ tenant_trans('show.text_021') }}</button>
                  <button @click="bulkDelete()"
                    class="focus:outline-hidden inline-flex items-center gap-2 rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 focus:ring-2 focus:ring-red-500"
                    type="button">
                    <i class="fa fa-trash"></i>{{ tenant_trans('show.delete') }}</button>
                  {{-- ここを追加：権限リセット --}}
                  <button :disabled="resettingAcl" @click="resetAcl()"
                    class="focus:outline-hidden inline-flex items-center gap-2 rounded-md bg-amber-600 px-4 py-2 text-sm font-medium text-white hover:bg-amber-700 focus:ring-2 focus:ring-amber-500 disabled:opacity-60"
                    type="button">
                    <i class="fa fa-shield"></i>
                    <span x-text="resettingAcl ? '実行中…' : '権限リセット'"></span>
                  </button>
                </div>
              </div>

              {{-- Search --}}
              <div class="mb-6">
                <div class="relative">
                  <x-admin::input-field @input="onSearch()" id="user_search"
                    label="{{ tenant_trans('show.text_066') }}" name="user_search"
                    placeholder="{{ tenant_trans('show.text_067') }}" x-model.debounce.400ms="query" />
                  <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <i class="fa fa-search text-gray-400"></i>
                  </div>
                </div>
              </div>

              {{-- Table --}}
              <div class="shadow-xs overflow-x-auto rounded-lg border border-gray-200">
                <table class="min-w-full" id="dataTable">
                  <thead class="bg-gray-50">
                    <tr>
                      <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">
                        <input :disabled="pageItems.length === 0" @change="toggleAll($event)"
                          class="h-4 w-4 cursor-pointer rounded-sm border-gray-300 text-emerald-600 focus:ring-emerald-500"
                          type="checkbox" x-ref="selectAll">
                      </th>
                      <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">ID
                      </th>
                      <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">
                        {{ tenant_trans('show.text_023') }}</th>
                      <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">
                        {{ tenant_trans('show.text_024') }}</th>
                      <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">
                        {{ tenant_trans('show.updated_at') }}</th>
                      <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">
                        {{ tenant_trans('show.text_026') }}</th>
                    </tr>
                  </thead>
                  <tbody class="tenent_user_table bg-white">
                    <template x-if="loading">
                      <tr>
                        <td class="px-6 py-10 text-center text-sm text-gray-500" colspan="6">
                          {{ tenant_trans('show.text_027') }}</td>
                      </tr>
                    </template>

                    <template x-if="!loading && pageItems.length === 0">
                      <tr>
                        <td class="px-6 py-10" colspan="6">
                          <div class="rounded-lg border border-dashed border-gray-300 p-10 text-center">
                            <div
                              class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-gray-100">
                              <i class="fa fa-user text-gray-500"></i>
                            </div>
                            <h3 class="text-base font-semibold">{{ tenant_trans('show.text_028') }}</h3>
                            <p class="mt-1 text-sm text-gray-600">{{ tenant_trans('show.text_029') }}</p>
                          </div>
                        </td>
                      </tr>
                    </template>

                    <template :key="row.id" x-for="row in pageItems">
                      <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3">
                          <input :checked="selected.has(row.id)" @change="toggle(row.id, $event)"
                            class="h-4 w-4 rounded-sm border-gray-300 text-emerald-600 focus:ring-emerald-500"
                            type="checkbox">
                        </td>
                        <td class="px-6 py-3 text-sm text-gray-800" x-text="row.id"></td>
                        <td @click="openEdit(row.id)"
                          class="cursor-pointer px-6 py-3 text-sm text-emerald-700 underline" x-text="row.login_id">
                        </td>
                        <td class="px-6 py-3 text-sm text-gray-800" x-text="row.user_name"></td>
                        <td class="px-6 py-3 text-sm text-gray-600" x-text="row.updated_at"></td>
                        <td class="px-6 py-3 text-sm text-gray-600" x-text="row.edited_by || '-'"></td>
                      </tr>
                    </template>
                  </tbody>
                </table>
              </div>

              {{-- Pagination --}}
              <div class="mt-6 flex items-center justify-between gap-3">
                <div class="text-sm text-gray-600" x-text="rangeLabel()"></div>
                <nav class="flex items-center gap-1">
                  <button :disabled="currentPage <= 1" @click="go(1)"
                    class="rounded-md px-3 py-1.5 text-sm text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50 disabled:opacity-40">«</button>
                  <button :disabled="currentPage <= 1" @click="go(currentPage-1)"
                    class="rounded-md px-3 py-1.5 text-sm text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50 disabled:opacity-40">‹</button>
                  <span class="px-2 text-sm text-gray-700" x-text="`${currentPage} / ${lastPage}`"></span>
                  <button :disabled="currentPage >= lastPage" @click="go(currentPage+1)"
                    class="rounded-md px-3 py-1.5 text-sm text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50 disabled:opacity-40">›</button>
                  <button :disabled="currentPage >= lastPage" @click="go(lastPage)"
                    class="rounded-md px-3 py-1.5 text-sm text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50 disabled:opacity-40">»</button>
                </nav>
              </div>
            </div>
          </div>
        </section>

        {{-- ================= Logs ================= --}}
        <section :aria-labelledby="'tab-' + tabs[index('logs')].key" :id="'panel-' + tabs[index('logs')].key"
          class="p-6" x-data="logsViewer('{{ $tenant->domain }}')" x-init="init()" x-show="active === index('logs')"
          x-transition>
          <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {{-- File list --}}
            <div class="lg:col-span-4">
              <div class="shadow-xs rounded-lg border border-gray-200 bg-white">
                <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
                  <h3 class="flex items-center gap-2 text-sm font-semibold text-gray-800">
                    <i class="fa fa-file-lines text-emerald-600"></i>{{ tenant_trans('show.text_030') }}
                  </h3>
                  <div class="flex items-center gap-2">
                    <button :disabled="filesLoading" @click="refreshFiles()"
                      class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50"
                      type="button">{{ tenant_trans('show.update') }}</button>
                  </div>
                </div>

                <div class="p-3">
                  <div class="mb-3">
                    <input @input="onFileSearch()"
                      class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200"
                      placeholder="{{ tenant_trans('show.text_068') }}" type="search" x-model="fileQuery" />
                  </div>

                  <div class="max-h-[56vh] overflow-auto">
                    <template x-if="filesLoading">
                      <div class="space-y-2 p-2">
                        <div class="h-4 w-3/4 animate-pulse rounded-sm bg-gray-200"></div>
                        <div class="h-4 w-1/2 animate-pulse rounded-sm bg-gray-200"></div>
                        <div class="h-4 w-2/3 animate-pulse rounded-sm bg-gray-200"></div>
                      </div>
                    </template>

                    <template x-if="!filesLoading && filteredFiles.length === 0">
                      <div class="p-3 text-center text-sm text-gray-500">{{ tenant_trans('show.text_032') }}</div>
                    </template>

                    <ul class="">
                      <template :key="f.name" x-for="f in filteredFiles">
                        <li>
                          <button :class="{ 'bg-emerald-50': current?.name === f.name }" @click="openFile(f)"
                            class="flex w-full items-start gap-3 px-3 py-2 text-left hover:bg-gray-50" type="button">
                            <div class="mt-0.5">
                              <i class="fa fa-file-alt text-gray-400"></i>
                            </div>
                            <div class="min-w-0 flex-1">
                              <div class="truncate text-sm font-medium text-gray-900" x-text="f.name"></div>
                              <div class="mt-0.5 flex flex-wrap items-center gap-x-3 text-xs text-gray-500">
                                <span>更新: <span x-text="f.mtime_human"></span></span>
                                <span>サイズ: <span x-text="f.size_human"></span></span>
                              </div>
                            </div>
                            <div class="shrink-0">
                              <i class="fa fa-chevron-right text-gray-300"></i>
                            </div>
                          </button>
                        </li>
                      </template>
                    </ul>
                  </div>
                </div>
              </div>
            </div>

            {{-- Viewer --}}
            <div class="lg:col-span-8">
              <div class="shadow-xs rounded-lg border border-gray-200 bg-white">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3">
                  <div class="min-w-0">
                    <h3 class="truncate text-sm font-semibold text-gray-800">
                      <template x-if="current"><span x-text="current?.name"></span></template>
                      <template x-if="!current"><span
                          class="text-gray-400">{{ tenant_trans('show.text_033') }}</span></template>
                    </h3>
                    <p class="mt-0.5 text-xs text-gray-500" x-show="current">
                      <span>行数: </span><span x-text="total"></span>
                    </p>
                  </div>
                  <div class="flex flex-wrap items-center gap-2">
                    <div class="relative">
                      <input @keydown.enter.prevent="applyGrep()"
                        class="w-48 rounded-md border border-gray-300 px-3 py-1.5 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200"
                        placeholder="{{ tenant_trans('show.text_069') }}" type="search" x-model="grep" />
                      <button @click="applyGrep()"
                        class="absolute right-1 top-1.5 rounded-sm px-2 py-0.5 text-xs text-gray-600 hover:bg-gray-100"
                        type="button">{{ tenant_trans('show.search') }}</button>
                    </div>

                    <label
                      class="inline-flex cursor-pointer select-none items-center gap-2 rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-700 hover:bg-gray-50">
                      <input @change="toggleTail()"
                        class="h-3.5 w-3.5 rounded-sm text-emerald-600 focus:ring-emerald-500" type="checkbox"
                        x-model="tailing" />
                      <span>{{ tenant_trans('show.text_035') }}</span>
                    </label>

                    <select @change="reloadPage(1)"
                      class="rounded-md border border-gray-300 px-2 py-1.5 text-xs text-gray-700 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200"
                      x-model.number="perPage">
                      <option :value="100">{{ tenant_trans('show.text_036') }}</option>
                      <option :value="200">{{ tenant_trans('show.text_037') }}</option>
                      <option :value="300">{{ tenant_trans('show.text_038') }}</option>
                      <option :value="500">{{ tenant_trans('show.text_039') }}</option>
                    </select>

                    <button :disabled="!current" @click="download()"
                      class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50"
                      type="button">
                      <i class="fa fa-download mr-1"></i>DL
                    </button>
                  </div>
                </div>

                <div class="h-[56vh] overflow-auto bg-[#0b1020] font-mono text-xs leading-5 text-gray-200"
                  x-ref="viewer">
                  <template x-if="loading">
                    <div class="p-4 text-gray-400">{{ tenant_trans('show.text_040') }}</div>
                  </template>

                  <template x-if="!loading && lines.length === 0">
                    <div class="p-4 text-gray-400">{{ tenant_trans('show.text_041') }}</div>
                  </template>

                  <pre class="whitespace-pre-wrap p-4" x-html="rendered">
 </pre>
                </div>

                <div class="flex items-center justify-between border-t border-gray-100 px-4 py-3">
                  <div class="text-xs text-gray-600">
                    <span x-text="rangeLabel()"></span>
                    <template x-if="grep"><span class="ml-2 text-amber-600">/grep: <span
                          x-text="grep"></span>/</span></template>
                  </div>
                  <div class="flex items-center gap-1">
                    <button :disabled="page <= 1" @click="go(1)"
                      class="rounded-md px-3 py-1.5 text-xs text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">«</button>
                    <button :disabled="page <= 1" @click="go(page-1)"
                      class="rounded-md px-3 py-1.5 text-xs text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">‹</button>
                    <span class="px-2 text-xs text-gray-700" x-text="`${page} / ${pages || 1}`"></span>
                    <button :disabled="page >= pages" @click="go(page+1)"
                      class="rounded-md px-3 py-1.5 text-xs text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">›</button>
                    <button :disabled="page >= pages" @click="go(pages)"
                      class="rounded-md px-3 py-1.5 text-xs text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">»</button>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        {{-- ================= Files ================= --}}
        <section :aria-labelledby="'tab-' + tabs[index('files')].key" :id="'panel-' + tabs[index('files')].key"
          class="p-6" role="tabpanel" x-data="FileManagerPage({ root: '{{ $tenant->domain }}' })" x-init="init()"
          x-show="active === index('files')" x-transition>
          <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {{-- Left: list & actions --}}
            <div class="lg:col-span-4">
              <div class="shadow-xs rounded-lg border border-gray-200 bg-white">
                <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
                  <h3 class="flex items-center gap-2 text-sm font-semibold text-gray-800">
                    <i class="fa fa-folder text-emerald-600"></i>{{ tenant_trans('show.file') }}
                  </h3>
                  <div class="flex items-center gap-2">
                    <button :disabled="filesLoading" @click="refreshFiles()"
                      class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50"
                      type="button">{{ tenant_trans('show.update') }}</button>

                    <button @click="actionMkdir()"
                      class="rounded-md bg-emerald-600 px-3 py-1.5 text-xs text-white hover:bg-emerald-700"
                      type="button"><i
                        class="fa fa-folder-plus mr-1"></i>{{ tenant_trans('show.text_043') }}</button>

                    <label
                      class="inline-flex cursor-pointer items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50">
                      <i class="fa fa-upload"></i>{{ tenant_trans('show.upload') }}<input
                        @change="actionUpload($event)" class="hidden" type="file">
                    </label>
                  </div>
                </div>

                {{-- breadcrumbs --}}
                <div class="border-b border-gray-100 px-4 py-2 text-xs text-gray-600">
                  <template :key="c.path" x-for="(c,i) in breadcrumbs">
                    <span>
                      <button @click="goTo(c.path)" class="underline hover:text-emerald-700" type="button"
                        x-text="c.name"></button>
                      <span x-show="i < breadcrumbs.length-1"> / </span>
                    </span>
                  </template>
                </div>

                <div class="p-3">
                  <div class="mb-3 flex gap-2">
                    <input @input="onFileSearch()"
                      class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200"
                      placeholder="{{ tenant_trans('show.text_070') }}" type="search" x-model="fileQuery" />
                    <select @change="applySort()"
                      class="rounded-md border border-gray-300 px-2 py-2 text-xs text-gray-700" x-model="sort.key">
                      <option value="name">{{ tenant_trans('show.name') }}</option>
                      <option value="mtime">{{ tenant_trans('show.updated_at') }}</option>
                      <option value="size">{{ tenant_trans('show.text_046') }}</option>
                    </select>
                    <button @click="toggleSortDir()" class="rounded-md border border-gray-300 px-2 py-2 text-xs">
                      <i :class="sort.dir === 'asc' ? 'fa-arrow-up' : 'fa-arrow-down'" class="fa"></i>
                    </button>
                  </div>

                  <div class="max-h-[56vh] overflow-auto">
                    <template x-if="filesLoading">
                      <div class="space-y-2 p-2">
                        <div class="h-4 w-3/4 animate-pulse rounded-sm bg-gray-200"></div>
                        <div class="h-4 w-1/2 animate-pulse rounded-sm bg-gray-200"></div>
                        <div class="h-4 w-2/3 animate-pulse rounded-sm bg-gray-200"></div>
                      </div>
                    </template>

                    <template x-if="!filesLoading && sortedAndFiltered.length === 0">
                      <div class="p-3 text-center text-sm text-gray-500">{{ tenant_trans('show.text_047') }}</div>
                    </template>

                    <ul class="">
                      <template :key="f.path" x-for="f in sortedAndFiltered">
                        <li>
                          <div class="flex w-full items-center px-3 py-2 hover:bg-gray-50">
                            <button @click="openItem(f)" class="flex flex-1 items-center gap-3 text-left"
                              type="button">
                              <i :class="fileIcon(f)" class="fa"></i>
                              <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium text-gray-900" x-text="f.name"></div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-x-3 text-xs text-gray-500">
                                  <template x-if="!f.is_dir">
                                    <span>サイズ: <span x-text="f.size_human"></span></span>
                                  </template>
                                  <span>更新: <span x-text="f.mtime_human"></span></span>
                                  <span x-text="f.is_dir ? 'フォルダ' : f.mime"></span>
                                </div>
                              </div>
                            </button>
                            <div class="flex shrink-0 items-center gap-1">
                              <button @click="actionRename(f)"
                                class="rounded-md border border-gray-300 bg-white px-2 py-1 text-xs text-gray-700 hover:bg-gray-50"
                                type="button">{{ tenant_trans('show.text_048') }}</button>
                              <button @click="actionDelete(f)"
                                class="rounded-md border border-gray-300 bg-white px-2 py-1 text-xs text-red-600 hover:bg-red-50"
                                type="button">{{ tenant_trans('show.delete') }}</button>
                            </div>
                          </div>
                        </li>
                      </template>
                    </ul>
                  </div>

                  <div class="mt-3 flex items-center justify-between">
                    <button @click="upOne()" class="text-xs text-gray-600 underline hover:text-emerald-700"
                      type="button">{{ tenant_trans('show.text_049') }}</button>
                  </div>
                </div>
              </div>
            </div>

            {{-- Right: preview --}}
            <div class="lg:col-span-8">
              <div class="shadow-xs rounded-lg border border-gray-200 bg-white">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3">
                  <div class="min-w-0">
                    <h3 class="truncate text-sm font-semibold text-gray-800">
                      <template x-if="current"><span x-text="current?.name"></span></template>
                      <template x-if="!current"><span
                          class="text-gray-400">{{ tenant_trans('show.text_050') }}</span></template>
                    </h3>
                  </div>
                  <div class="flex flex-wrap items-center gap-2">
                    <button :disabled="!current" @click="download()"
                      class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50"
                      type="button"><i class="fa fa-download mr-1"></i>DL</button>
                    <button :disabled="!current" @click="openRaw()"
                      class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50"
                      type="button">{{ tenant_trans('show.text_051') }}</button>
                  </div>
                </div>

                <div class="min-h-[56vh]">
                  {{-- Loading --}}
                  <div class="p-4 text-gray-400" x-show="preview.loading">{{ tenant_trans('show.text_052') }}</div>

                  {{-- Image --}}
                  <div class="flex items-center justify-center p-4"
                    x-show="!preview.loading && preview.kind==='image'">
                    <img :src="preview.url" alt="" class="max-h-[56vh] max-w-full object-contain" />
                  </div>

                  {{-- PDF --}}
                  <div class="h-[56vh]" x-show="!preview.loading && preview.kind==='pdf'">
                    <iframe :src="preview.url" class="h-full w-full" title="PDF"></iframe>
                  </div>

                  {{-- Text --}}
                  <pre class="h-[56vh] overflow-auto bg-slate-900 p-4 font-mono text-xs text-slate-100"
                    x-show="!preview.loading && preview.kind==='text'" x-text="preview.text"></pre>

                  {{-- Excel --}}
                  <div class="p-4" x-show="!preview.loading && preview.kind==='excel'">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                      <template :key="i" x-for="(s,i) in preview.sheets">
                        <button
                          :class="i === preview.activeSheet ? 'border-emerald-500 text-emerald-700' :
                              'border-gray-300 text-gray-700'"
                          @click="preview.activeSheet = i" class="rounded-md border px-2 py-1 text-xs" type="button"
                          x-text="s.name || `Sheet${i+1}`"></button>
                      </template>
                    </div>

                    <div class="overflow-auto rounded-sm border">
                      <table class="min-w-full border-collapse">
                        <thead class="bg-gray-50">
                          <tr>
                            <th class="sticky left-0 z-10 bg-gray-50 px-2 py-1 text-left text-xs text-gray-500">#</th>
                            <template :key="colIdx" x-for="(h, colIdx) in getHeaderRow()">
                              <th class="px-2 py-1 text-left text-xs font-semibold text-gray-700"
                                x-text="h || colName(colIdx)"></th>
                            </template>
                          </tr>
                        </thead>
                        <tbody>
                          <template :key="rIdx" x-for="(row, rIdx) in getRows()">
                            <tr>
                              <td class="sticky left-0 z-0 bg-white px-2 py-1 text-xs text-gray-500" x-text="rIdx+1">
                              </td>
                              <template :key="cIdx" x-for="(cell, cIdx) in row">
                                <td class="border-t px-2 py-1 text-xs" x-text="cell"></td>
                              </template>
                            </tr>
                          </template>
                        </tbody>
                      </table>
                    </div>
                  </div>

                  {{-- None --}}
                  <div class="p-4 text-gray-400" x-show="!preview.loading && preview.kind==='none'">
                    {{ tenant_trans('show.text_053') }}</div>
                </div>
              </div>
            </div>
          </div>
        </section>

      </div>
    </div>
  </div>
</x-app-layout>
