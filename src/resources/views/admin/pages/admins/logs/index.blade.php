<x-app-layout>
  {{-- Admin Logs --}}
  <div class="mx-auto max-w-screen-2xl p-4 md:p-6 2xl:p-10" x-data="AdminLogsPage()" x-init="init()">
    <div class="mb-6 flex items-center justify-between">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-gray-900">{{ tenant_trans('index.text_051') }}</h1>
        <p class="mt-1 text-sm text-gray-600">{{ tenant_trans('index.text_052') }}</p>
      </div>
      <div class="flex items-center gap-2">
        <button :disabled="filesLoading" @click="refreshFiles()"
          class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50"
          type="button">{{ tenant_trans('index.update') }}</button>
      </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
      {{-- File list --}}
      <div class="lg:col-span-4">
        <div class="shadow-xs rounded-lg border border-gray-200 bg-white">
          <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
            <h3 class="flex items-center gap-2 text-sm font-semibold text-gray-800">
              <i class="fa fa-file-lines text-emerald-600"></i>{{ tenant_trans('index.text_053') }}
            </h3>
          </div>

          <div class="p-3">
            <div class="mb-3">
              <input @input="onFileSearch()"
                class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200"
                placeholder="{{ tenant_trans('index.text_050') }}" type="search" x-model="fileQuery" />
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
                <div class="p-3 text-center text-sm text-gray-500">{{ tenant_trans('index.text_040') }}</div>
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
                    class="text-gray-400">{{ tenant_trans('index.text_045') }}</span></template>
              </h3>
              <p class="mt-0.5 text-xs text-gray-500" x-show="current">
                <span>行数: </span><span x-text="total"></span>
              </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <div class="relative">
                <input @keydown.enter.prevent="applyGrep()"
                  class="w-48 rounded-md border border-gray-300 px-3 py-1.5 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200"
                  placeholder="{{ tenant_trans('index.text_061') }}" type="search" x-model="grep" />
                <button @click="applyGrep()"
                  class="absolute right-1 top-1.5 rounded-sm px-2 py-0.5 text-xs text-gray-600 hover:bg-gray-100"
                  type="button">{{ tenant_trans('index.search') }}</button>
              </div>

              <label
                class="inline-flex cursor-pointer select-none items-center gap-2 rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-700 hover:bg-gray-50">
                <input @change="toggleTail()" class="h-3.5 w-3.5 rounded-sm text-emerald-600 focus:ring-emerald-500"
                  type="checkbox" x-model="tailing" />
                <span>{{ tenant_trans('index.text_055') }}</span>
              </label>

              <select @change="reloadPage(1)"
                class="rounded-md border border-gray-300 px-2 py-1.5 text-xs text-gray-700 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200"
                x-model.number="perPage">
                <option :value="100">{{ tenant_trans('index.text_056') }}</option>
                <option :value="200">{{ tenant_trans('index.text_057') }}</option>
                <option :value="300">{{ tenant_trans('index.text_058') }}</option>
                <option :value="500">{{ tenant_trans('index.text_059') }}</option>
              </select>

              <button :disabled="!current" @click="download()"
                class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50"
                type="button">
                <i class="fa fa-download mr-1"></i>DL
              </button>
            </div>
          </div>

          <div class="h-[56vh] overflow-auto bg-[#0b1020] font-mono text-xs leading-5 text-gray-200" x-ref="viewer">
            <template x-if="loading">
              <div class="p-4 text-gray-400">{{ tenant_trans('index.text_018') }}</div>
            </template>

            <template x-if="!loading && lines.length === 0">
              <div class="p-4 text-gray-400">{{ tenant_trans('index.text_060') }}</div>
            </template>

            <pre class="whitespace-pre-wrap p-4" x-html="rendered"></pre>
          </div>

          <div class="flex items-center justify-between border-t border-gray-100 px-4 py-3">
            <div class="text-xs text-gray-600">
              <span x-text="rangeLabel()"></span>
              <template x-if="grep">
                <span class="ml-2 text-amber-600">/grep: <span x-text="grep"></span>/</span>
              </template>
            </div>
            <div class="flex items-center gap-1">
              <button :disabled="page <= 1" @click="go(1)"
                class="rounded-md px-3 py-1.5 text-xs text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">«</button>
              <button :disabled="page <= 1" @click="go(page - 1)"
                class="rounded-md px-3 py-1.5 text-xs text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">‹</button>
              <span class="px-2 text-xs text-gray-700" x-text="`${page} / ${pages || 1}`"></span>
              <button :disabled="page >= pages" @click="go(page + 1)"
                class="rounded-md px-3 py-1.5 text-xs text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">›</button>
              <button :disabled="page >= pages" @click="go(pages)"
                class="rounded-md px-3 py-1.5 text-xs text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">»</button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
