{{-- resources/views/admin/health/graphs/index.blade.php --}}
<x-app-layout>
  <div class="mx-auto max-w-screen-2xl bg-white p-4 md:p-6 2xl:p-10" x-data="HealthGraphs({
      seriesUrl: '{{ route('admin.api.health.graphs.series') }}',
      initialChecks: @js($checks ?? []),
      defaultRange: @js($defaultRange ?? '24h'),
  })" x-init="init()">
    {{-- Header --}}
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <h2 class="text-2xl font-bold text-gray-800">{{ tenant_trans('index.text_001') }}</h2>
      <div class="flex items-center gap-2">
        <button @click="refresh"
          class="focus:outline-hidden inline-flex items-center gap-2 rounded-md bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 focus:ring-2 focus:ring-emerald-500"
          type="button">
          <i class="fa fa-rotate"></i>{{ tenant_trans('index.update') }}</button>
      </div>
    </div>

    {{-- Filters --}}
    <div class="shadow-xs mb-6 rounded-lg border border-gray-200 bg-white p-4">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        {{-- Range --}}
        <div>
          <label class="mb-1 block text-sm font-medium text-gray-700">{{ tenant_trans('index.text_003') }}</label>
          <select @change="refresh()"
            class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200"
            x-model="range">
            <option value="24h">{{ tenant_trans('index.text_004') }}</option>
            <option value="7d">{{ tenant_trans('index.text_005') }}</option>
            <option value="30d">{{ tenant_trans('index.text_006') }}</option>
            <option value="90d">{{ tenant_trans('index.text_007') }}</option>
          </select>
        </div>

        {{-- Checks multi-select --}}
        <div class="md:col-span-2">
          <label class="mb-1 block text-sm font-medium text-gray-700">{{ tenant_trans('index.text_008') }}</label>
          <div class="flex flex-wrap gap-2">
            <template :key="name" x-for="name in checks">
              <label
                class="inline-flex items-center gap-2 rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-700 hover:bg-gray-50">
                <input :checked="selected.has(name)" :value="name" @change="toggleCheck(name, $event)"
                  class="h-3.5 w-3.5 rounded-sm text-emerald-600 focus:ring-emerald-500" type="checkbox" />
                <span x-text="name"></span>
              </label>
            </template>
            <template x-if="checks.length === 0">
              <span class="text-sm text-gray-500">{{ tenant_trans('index.text_009') }}</span>
            </template>
          </div>
          <div class="mt-2 flex gap-2 text-xs">
            <button @click="selectAll()" class="text-emerald-700 underline"
              type="button">{{ tenant_trans('index.text_010') }}</button>
            <button @click="clearAll()" class="text-gray-600 underline"
              type="button">{{ tenant_trans('index.text_011') }}</button>
          </div>
        </div>
      </div>
    </div>

    {{-- Overview Cards --}}
    <div class="mb-6 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
      <div class="shadow-xs rounded-lg border border-gray-100 bg-white p-5">
        <h3 class="mb-2 text-sm font-semibold text-gray-700">{{ tenant_trans('index.text_012') }}</h3>
        <p class="text-sm text-gray-600">
          <span x-text="sinceHuman || '—'"></span>{{ tenant_trans('index.text_013') }}<span
            x-text="nowHuman || '—'"></span>
        </p>
      </div>
      <div class="shadow-xs rounded-lg border border-gray-100 bg-white p-5">
        <h3 class="mb-2 text-sm font-semibold text-gray-700">{{ tenant_trans('index.text_014') }}</h3>
        <p class="text-2xl font-bold text-gray-900" x-text="datasets.length"></p>
      </div>
      <div class="shadow-xs rounded-lg border border-gray-100 bg-white p-5">
        <h3 class="mb-2 text-sm font-semibold text-gray-700">{{ tenant_trans('index.text_015') }}</h3>
        <div class="flex items-center gap-2">
          <span :class="overallColorClass()" class="h-2.5 w-2.5 rounded-full"></span>
          <span class="text-sm font-medium" x-text="overallLabel()"></span>
        </div>
      </div>
      <div class="shadow-xs rounded-lg border border-gray-100 bg-white p-5">
        <h3 class="mb-2 text-sm font-semibold text-gray-700">{{ tenant_trans('index.text_016') }}</h3>
        <p class="text-2xl font-bold text-gray-900" x-text="totalPoints"></p>
      </div>
    </div>

    {{-- Charts --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
      {{-- Status chart --}}
      <div class="lg:col-span-7">
        <div class="shadow-xs rounded-lg border border-gray-200 bg-white p-5">
          <div class="mb-3 flex items-center justify-between">
            <h3 class="text-lg font-semibold text-gray-800">
              <i class="fa fa-heart-pulse mr-2 text-emerald-600"></i>{{ tenant_trans('index.text_017') }}
            </h3>
            <div class="text-xs text-gray-500">OK=1 / Warning=0 / Failed=-1</div>
          </div>

          <div class="h-72">
            <div class="h-full w-full" x-ref="statusChart" x-show="!loading"></div>
            <div class="flex h-full items-center justify-center text-gray-400" x-show="loading">
              {{ tenant_trans('index.text_018') }}</div>
          </div>
        </div>
      </div>

      {{-- Latency chart --}}
      <div class="lg:col-span-5">
        <div class="shadow-xs rounded-lg border border-gray-200 bg-white p-5">
          <div class="mb-3 flex items-center justify-between">
            <h3 class="text-lg font-semibold text-gray-800">
              <i class="fa fa-gauge-high mr-2 text-purple-600"></i>{{ tenant_trans('index.text_019') }}
            </h3>
            <div class="text-xs text-gray-500">{{ tenant_trans('index.text_020') }}</div>
          </div>

          <div class="h-72">
            <div class="h-full w-full" x-ref="latencyChart" x-show="!loading"></div>
            <div class="flex h-full items-center justify-center text-gray-400" x-show="loading">
              {{ tenant_trans('index.text_021') }}</div>
          </div>
        </div>
      </div>

      {{-- Per-check tables (last N) --}}
      <div class="lg:col-span-12">
        <div class="shadow-xs rounded-lg border border-gray-200 bg-white p-5">
          <div class="mb-3 flex items-center justify-between">
            <h3 class="text-lg font-semibold text-gray-800">
              <i class="fa fa-list-check mr-2 text-blue-600"></i>{{ tenant_trans('index.text_022') }}
            </h3>
            <div class="text-xs text-gray-500" x-text="`最新 ${recentLimit} 件`"></div>
          </div>

          <div class="overflow-x-auto">
            <table class="min-w-full">
              <thead class="bg-gray-50">
                <tr class="text-left text-xs font-semibold text-gray-600">
                  <th class="px-4 py-3">{{ tenant_trans('index.text_023') }}</th>
                  <th class="px-4 py-3">{{ tenant_trans('index.text_024') }}</th>
                  <th class="px-4 py-3">{{ tenant_trans('index.status') }}</th>
                  <th class="px-4 py-3">{{ tenant_trans('index.text_026') }}</th>
                  <th class="px-4 py-3">elapsed_ms</th>
                </tr>
              </thead>
              <tbody class="text-sm">
                <template x-if="loading">
                  <tr>
                    <td class="px-4 py-8 text-center text-gray-500" colspan="5">
                      {{ tenant_trans('index.text_027') }}</td>
                  </tr>
                </template>

                <template :key="row.key" x-for="row in recentRows">
                  <tr class="hover:bg-gray-50">
                    <td class="px-4 py-2 font-medium text-gray-800" x-text="row.name"></td>
                    <td class="px-4 py-2 text-gray-600" x-text="row.t_human"></td>
                    <td class="px-4 py-2">
                      <span :class="statusPill(row.label)"
                        class="inline-flex items-center gap-2 rounded-full border px-2.5 py-1 text-xs">
                        <span :class="statusDot(row.label)" class="h-2 w-2 rounded-full"></span>
                        <span x-text="row.label"></span>
                      </span>
                    </td>
                    <td class="px-4 py-2 text-gray-700" x-text="row.summary || ''"></td>
                    <td class="px-4 py-2 tabular-nums" x-text="row.elapsed_ms ?? '-'"></td>
                  </tr>
                </template>

                <template x-if="!loading && recentRows.length === 0">
                  <tr>
                    <td class="px-4 py-8 text-center text-gray-500" colspan="5">
                      {{ tenant_trans('index.text_028') }}</td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
