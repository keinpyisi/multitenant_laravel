<x-app-layout>
  <div class="mx-auto max-w-screen-2xl p-4 md:p-6 2xl:p-10" x-data="FileManagerPage()" x-init="init()">
    <!-- Header -->
    <div class="mb-6 flex items-center justify-between">
      <div>
        <h1 class="text-2xl font-bold tracking-tight text-gray-900">{{ tenant_trans('index.text_029') }}</h1>
        <p class="mt-1 text-sm text-gray-600">{{ tenant_trans('index.text_030') }}</p>
      </div>

      <!-- Global actions -->
      <div class="flex items-center gap-2">
        <!-- Up -->
        <button :disabled="!currentDir" @click="upOne()"
          class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50">{{ tenant_trans('index.text_031') }}</button>

        <!-- New folder -->
        <button @click="actionMkdir()"
          class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">{{ tenant_trans('index.text_032') }}</button>

        <!-- Upload -->
        <label
          class="cursor-pointer rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">{{ tenant_trans('index.upload') }}<input
            @change="actionUpload" class="hidden" type="file">
        </label>

        <!-- Refresh -->
        <button :disabled="filesLoading" @click="refreshFiles()"
          class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50">{{ tenant_trans('index.update') }}</button>
      </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
      <!-- Sidebar: file list -->
      <div class="lg:col-span-4">
        <div class="shadow-xs rounded-lg border border-gray-200 bg-white">
          <div class="border-b border-gray-100 px-4 py-3">
            <div class="flex items-center justify-between">
              <h3 class="flex items-center gap-2 text-sm font-semibold text-gray-800">
                <i class="fa fa-folder-open text-emerald-600"></i>{{ tenant_trans('index.text_034') }}
              </h3>
            </div>
            <!-- Breadcrumbs -->
            <nav class="mt-2 truncate text-xs text-gray-600">
              <template :key="c.path" x-for="(c,i) in breadcrumbs">
                <span>
                  <a @click.prevent="goTo(c.path)" class="hover:underline" href="#" x-text="c.name"></a>
                  <span x-show="i < breadcrumbs.length - 1"> / </span>
                </span>
              </template>
            </nav>
          </div>

          <div class="space-y-3 p-3">
            <!-- Search -->
            <input @input="onFileSearch()"
              class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200"
              placeholder="{{ tenant_trans('index.text_050') }}" type="search" x-model="fileQuery">

            <!-- Sort controls -->
            <div class="flex items-center gap-2">
              <select @change="applySort()"
                class="w-full rounded-md border border-gray-300 px-2 py-1.5 text-xs text-gray-700 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200"
                x-model="sort.key">
                <option value="name">{{ tenant_trans('index.name') }}</option>
                <option value="size">{{ tenant_trans('index.text_036') }}</option>
                <option value="mtime">{{ tenant_trans('index.updated_at') }}</option>
              </select>
              <button @click="toggleSortDir()"
                class="rounded-md border border-gray-300 bg-white px-2 py-1.5 text-xs text-gray-700 hover:bg-gray-50"
                type="button">
                <span x-show="sort.dir === 'asc'"><i
                    class="fa fa-arrow-up-wide-short mr-1"></i>{{ tenant_trans('index.text_038') }}</span>
                <span x-show="sort.dir === 'desc'"><i
                    class="fa fa-arrow-down-wide-short mr-1"></i>{{ tenant_trans('index.text_039') }}</span>
              </button>
            </div>

            <!-- List -->
            <div class="max-h-[56vh] overflow-auto">
              <template x-if="filesLoading">
                <div class="space-y-2 p-2">
                  <div class="h-4 w-3/4 animate-pulse rounded-sm bg-gray-200"></div>
                  <div class="h-4 w-1/2 animate-pulse rounded-sm bg-gray-200"></div>
                  <div class="h-4 w-2/3 animate-pulse rounded-sm bg-gray-200"></div>
                </div>
              </template>

              <template x-if="!filesLoading && sortedAndFiltered.length === 0">
                <div class="p-3 text-center text-sm text-gray-500">{{ tenant_trans('index.text_040') }}</div>
              </template>

              <ul class="">
                <template :key="f.path" x-for="f in sortedAndFiltered">
                  <li>
                    <!-- Use openItem to navigate folders, preview files -->
                    <button :class="{ 'bg-emerald-50': current?.path === f.path }" @click="openItem(f)"
                      class="group flex w-full items-start gap-3 px-3 py-2 text-left hover:bg-gray-50" type="button">
                      <div class="mt-0.5">
                        <i :class="fileIcon(f)" class="fa"></i>
                      </div>
                      <div class="min-w-0 flex-1">
                        <div class="truncate text-sm font-medium text-gray-900" x-text="f.name"></div>
                        <div class="mt-0.5 flex flex-wrap items-center gap-x-3 text-xs text-gray-500">
                          <template x-if="f.is_dir"><span
                              class="rounded-sm bg-gray-100 px-1.5 py-0.5 text-gray-700">{{ tenant_trans('index.text_041') }}</span></template>
                          <span>更新: <span x-text="f.mtime_human"></span></span>
                          <span x-show="!f.is_dir">サイズ: <span x-text="f.size_human"></span></span>
                        </div>
                      </div>
                      <!-- Row actions (rename/move/delete) -->
                      <div class="shrink-0 opacity-0 transition-opacity group-hover:opacity-100">
                        <div class="flex items-center gap-1">
                          <button @click.stop="actionRename(f)"
                            class="rounded-sm border px-2 py-1 text-xs text-gray-600 hover:bg-gray-50">{{ tenant_trans('index.text_042') }}</button>
                          <button @click.stop="actionMove(f)"
                            class="rounded-sm border px-2 py-1 text-xs text-gray-600 hover:bg-gray-50">{{ tenant_trans('index.text_043') }}</button>
                          <button @click.stop="actionDelete(f)"
                            class="rounded-sm border px-2 py-1 text-xs text-red-600 hover:bg-red-50">{{ tenant_trans('index.delete') }}</button>
                        </div>
                      </div>
                    </button>
                  </li>
                </template>
              </ul>
            </div>
          </div>
        </div>
      </div>

      <!-- Main: preview -->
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
                <span>種類: </span><span x-text="current?.mime || '不明'"></span>
                <span class="mx-2">|</span>
                <span>サイズ: </span><span x-text="current?.size_human"></span>
                <span class="mx-2">|</span>
                <span>更新: </span><span x-text="current?.mtime_human"></span>
              </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <button :disabled="!current || current.is_dir" @click="download()"
                class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                <i class="fa fa-download mr-1"></i>{{ tenant_trans('index.download') }}</button>
              <button :disabled="!current || current.is_dir" @click="openRaw()"
                class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                <i class="fa fa-up-right-from-square mr-1"></i>{{ tenant_trans('index.text_047') }}</button>
            </div>
          </div>

          <!-- Preview surface -->
          <div class="h-[56vh] overflow-auto bg-gray-50">
            <!-- Loading -->
            <template x-if="preview.loading">
              <div class="p-4 text-sm text-gray-500">{{ tenant_trans('index.text_018') }}</div>
            </template>

            <!-- Image -->
            <template x-if="preview.kind === 'image' && preview.url">
              <div class="p-4">
                <img :src="preview.url" alt="" class="mx-auto max-h-[50vh] rounded-md shadow-sm"
                  loading="lazy">
              </div>
            </template>

            <!-- PDF -->
            <template x-if="preview.kind === 'pdf' && preview.url">
              <div class="h-[56vh]">
                <iframe :src="preview.url" class="h-full w-full" title="PDF preview"></iframe>
              </div>
            </template>

            <!-- Text -->
            <template x-if="preview.kind === 'text'">
              <pre class="whitespace-pre-wrap p-4 text-xs text-gray-800" x-text="preview.text || '内容なし'"></pre>
            </template>
            <!-- Excel / ODS -->
            <template x-if="preview.kind === 'excel'">
              <div class="flex h-[56vh] flex-col">
                <!-- Sheet tabs -->
                <div class="flex flex-wrap gap-2 border-b border-gray-200 bg-white/70 p-2">
                  <template :key="i" x-for="(s, i) in preview.sheets">
                    <button
                      :class="i === preview.activeSheet ? 'bg-emerald-600 text-white' :
                          'bg-gray-100 text-gray-700 hover:bg-gray-200'"
                      @click="preview.activeSheet = i" class="rounded-md px-2 py-1 text-xs">
                      <span x-text="s.name || ('Sheet ' + (i + 1))"></span>
                    </button>
                  </template>
                  <span class="ml-auto text-xs text-gray-500"
                    x-show="preview.sheets && preview.sheets.length">{{ tenant_trans('index.text_048') }}</span>
                </div>

                <!-- Grid -->
                <div class="h-[calc(56vh-40px)] overflow-auto">
                  <table class="min-w-full border-separate border-spacing-0">
                    <thead>
                      <tr>
                        <!-- Header -->
                        <template :key="colIdx" x-for="(_, colIdx) in getHeaderRow()">
                          <th
                            class="sticky top-0 z-10 border-b border-gray-200 bg-white px-2 py-1 text-left text-xs font-semibold text-gray-600">
                            <span x-text="colName(colIdx)"></span>
                          </th>
                        </template>
                      </tr>
                    </thead>
                    <tbody>
                      <!-- Body -->
                      <template :key="r" x-for="(row, r) in getRows()">
                        <tr>
                          <template :key="c" x-for="(cell, c) in row">
                            <td class="border-b border-gray-100 px-2 py-1 text-xs text-gray-800">
                              <span x-text="cell"></span>
                            </td>
                          </template>
                        </tr>
                      </template>
                    </tbody>
                  </table>
                </div>
              </div>
            </template>

            <!-- Fallback -->
            <template x-if="preview.kind === 'none'">
              <div class="p-4 text-sm text-gray-500">{{ tenant_trans('index.text_049') }}</div>
            </template>
          </div>
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
