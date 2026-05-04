@props([
    'columns' => [], // [['label' => 'ID', 'field' => 'id', 'width' => '160px'], ...]
    'records' => 'users', // Alpine variable name (string)
    'loading' => 'loading', // Alpine loading boolean (string)
    'actions' => [],
    'key' => 'id',
    'approvedStatusId' => null,
    'rejectedStatusId' => null,
    'SupplierapprovedStatusId' => null,
    'SupplierrejectedStatusId' => null,
    'currentUserId' => null,
    'rowGrayCondition' => null, // Alpine expression string, evaluated with `record` in scope
])

@php
  $isDark = $theme['is_dark'] ?? false;
  // Theme-aware defaults
  $roundedCls = $rounded ?? 'rounded-md';
  $borderCls = $neutral['border'] ?? 'border-gray-200';
  $divideCls = $neutral['border'] ?? '';
  $divideStrong = $neutral['borderStrong'] ?? '';
  $headerBg = $surface['panel'] ?? 'bg-white/90';
  $tableBg = $surface['card'] ?? 'bg-white';
  $titleText = $neutral['textMuted'] ?? 'text-gray-600';
  $rowText = $neutral['textSubtle'] ?? 'text-gray-700';
  $faintText = $neutral['textFaint'] ?? 'text-gray-400';
  $skeletonBg = $neutral['bgSoft'] ?? 'bg-gray-100';

  // Handle hover color for resizer and bullet colors from palettes
  $handleHover = 'group-hover:' . ($info['bg']['200'] ?? 'bg-sky-200');
  $bulletA = $info['bg']['500'] ?? 'bg-sky-500';
  $bulletB = $success['bg']['500'] ?? 'bg-emerald-500';
  $bulletC = $warning['bg']['500'] ?? 'bg-amber-500';

  // Soft badge classes from palettes (fallbacks included)
  $badgeSuccess =
      $success['badgeSoft'] ??
      'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100 rounded-md px-2 py-0.5 text-xs font-medium';
  $badgeDanger =
      $danger['badgeSoft'] ??
      'bg-rose-50 text-rose-700 ring-1 ring-rose-100 rounded-md px-2 py-0.5 text-xs font-medium';
  $badgeAccent =
      $accent['badgeSoft'] ??
      'bg-indigo-50 text-indigo-700 ring-1 ring-indigo-100 rounded-md px-2 py-0.5 text-xs font-medium';

  // Disabled/Gray row styles
  $hue = 'gray';
  if (isset($neutral['border']) && preg_match('/border-([a-z0-9-]+)-/', $neutral['border'], $m)) {
      $hue = $m[1];
  }

  $rowDisabledBg = $isDark ? "bg-{$hue}-700" : "bg-{$hue}-400/80";
  $rowDisabledText = $neutral['textMuted'] ?? 'text-gray-600';
@endphp

<div class="{{ $roundedCls }} {{ $borderCls }} relative max-h-[65vh] overflow-auto border sm:max-h-[70vh]"
  x-data="{
      columnWidths: {},
  
      // --- 値取得（ローカル） ---
      _get(obj, path) {
          if (!obj || !path) return undefined;
  
          const norm = this._normalize(path);
  
          // ✅ Special case:
          // tenant_product_define is an ARRAY in your payload.
          // So if someone asks tenant_product_define.item_1, return a joined string (or first non-empty).
          const m = norm.match(/^tenant_product_define\.item_(\d{1,3})$/);
          if (m) {
              const key = `item_${Number(m[1])}`;
              const arr = obj?.tenant_product_define;
  
              if (Array.isArray(arr)) {
                  // pick all non-empty values and join (change joiner if you want)
                  const vals = arr
                      .map(x => x?.[key])
                      .filter(v => v != null && String(v).trim() !== '');
  
                  // return first value OR join — choose one:
                  // return vals[0] ?? undefined;
                  return vals.length ? vals.join(' / ') : undefined;
              }
          }
  
          // normal path resolution (supports arrays when numeric index is used)
          return norm.split('.').reduce((acc, key) => {
              if (acc == null) return undefined;
              const k = /^\d+$/.test(key) ? Number(key) : key;
              return acc[k];
          }, obj);
      },
  
  
      // --- パス正規化（主に camel⇔snake & 既知別名） ---
      _normalize(p) {
          let s = String(p)
              .replace(/^deliveryTime\./, 'delivery_time.')
              .replace(/^tenantDefine\./, 'tenant_define.')
              .replace(/^tenantProductDefine\./, 'tenant_product_define.')
              .replace(/^tenantProductDefine$/, 'tenant_product_define');
  
          s = s.replace(/^[a-z][A-Za-z0-9]*/, m =>
              m.replace(/([a-z0-9])([A-Z])/g, '$1_$2').toLowerCase()
          );
  
          return s;
      },
  
  
      // --- $store.global.get_table をラップ（存在すれば活かす） ---
      init() {
          try {
              if ($store?.global?.get_table) {
                  const orig = $store.global.get_table.bind($store.global);
                  $store.global.get_table = (obj, path) => {
                      // まず元のまま
                      const v = orig(obj, path);
                      if (v !== undefined && v !== null && v !== '') return v;
                      // ダメなら正規化して再試行
                      const alt = this._normalize(path);
                      const v2 = orig(obj, alt);
                      if (v2 !== undefined && v2 !== null && v2 !== '') return v2;
                      // 最後にローカルgetter
                      return this._get(obj, alt);
                  };
              } else {
                  // グローバルが無い場合のフォールバック
                  if (!$store.global) $store.global = {};
                  $store.global.get_table = (obj, path) => this._get(obj, path);
              }
          } catch (e) { /* no-op */ }
      },
  
      // --- 通貨 ---
      fmtCurrency(v) {
          if (v === null || v === undefined || v === '') return '-';
          const num = Number(String(v).replace(/,/g, ''));
          if (!Number.isFinite(num)) return v;
          return new Intl.NumberFormat('ja-JP', {
              style: 'currency',
              currency: 'JPY',
              maximumFractionDigits: 0,
              currencySign: 'accounting'
          }).format(num);
      },
  
      // --- 真偽・日付 ---
      fmtBool(v) { return v === true || v === 1 || v === '1' ? 'はい' : (v === false || v === 0 || v === '0' ? 'いいえ' : '-'); },
      fmtDate(v) { if (!v) return '-'; const d = new Date(v); return isNaN(+d) ? '-' : d.toLocaleDateString('ja-JP'); },
      fmtDateTime(v) { if (!v) return '-'; const d = new Date(v); return isNaN(+d) ? '-' : d.toLocaleString('ja-JP'); },
  
      // --- 配列分割（リストの分割表示用） ---
      chunk(arr, size) {
          if (!Array.isArray(arr) || !size || size <= 0) return [arr || []];
          const out = [];
          for (let i = 0; i < arr.length; i += size) out.push(arr.slice(i, i + size));
          return out;
      },
  }">
  @include('tenant.Back.components.ui-petit-label', [
      'kind' => 'データテーブル',
      'class' =>
          'pointer-events-none absolute left-1 top-1 z-30 rounded bg-gray-100/95 px-1 text-[10px] font-normal leading-tight text-gray-500 ring-1 ring-gray-200/90',
  ])

  {{-- Sticky caption --}}
  @isset($caption)
    <div class="{{ $headerBg }} sticky top-0 z-20" x-ref="captionWrap">
      <div class="flex flex-col gap-1 p-3 text-sm md:flex-row md:items-center md:justify-between">
        {{ $caption }}
      </div>
    </div>
  @endisset

  <table class="{{ $tableBg }} min-w-full">
    <thead class="{{ $headerBg }} sticky top-0 z-10">
      <tr>
        @if (!empty($actions))
          <th class="{{ $titleText }} px-3 py-3 text-left text-xs font-medium uppercase sm:px-6">
            {{ tenant_trans('table.text_001') }}</th>
        @endif
        @foreach ($columns as $col)
          @php
            $defaultWidth = $col['width'] ?? 'auto';
            $colKey = $col['key'] ?? ($col['field'] ?? 'col_' . $loop->index);
          @endphp
          <th class="{{ $titleText }} group relative text-left text-xs font-medium uppercase"
            style="min-width: 80px; width: {{ $defaultWidth }};">
            <div
              :style="{
                  width: (typeof columnWidths !== 'undefined' ? (columnWidths?.['{{ $colKey }}'] ?? 'auto') :
                      'auto')
              }"
              class="flex items-center justify-between pr-2">
              <span class="py-3 pl-3 sm:pl-6">{{ $col['label'] }}</span>

              {{-- Column resizer --}}
              @php $hoverCls = $handleHover; @endphp
              <div
                @mousedown.prevent="
 const th = $el.closest('th');
 const startX = $event.clientX;
 const startWidth = th.offsetWidth;

 const onMouseMove = (e) => {
 const newWidth = Math.max(startWidth + e.clientX - startX, 60);
 th.style.width = newWidth + 'px';
 if (!columnWidths) columnWidths = {};
 columnWidths['{{ $colKey }}'] = newWidth + 'px'; // ここも colKey
 };
 const onMouseUp = () => {
 document.removeEventListener('mousemove', onMouseMove);
 document.removeEventListener('mouseup', onMouseUp);
 };
 document.addEventListener('mousemove', onMouseMove);
 document.addEventListener('mouseup', onMouseUp);
 "
                class="resize-handle {{ $hoverCls }} absolute right-0 top-0 h-full w-1 cursor-col-resize"></div>
            </div>
          </th>
        @endforeach

      </tr>
    </thead>

    <tbody class="{{ $tableBg }}">
      {{-- Skeleton loading rows --}}
      <template x-if="{{ $loading }}">
        <template :key="i" x-for="i in 3">
          <tr class="animate-pulse">
            @foreach ($columns as $col)
              <td class="px-3 py-3 sm:px-6 sm:py-4">
                <div class="{{ $roundedCls }} {{ $skeletonBg }} h-3 w-full"></div>
              </td>
            @endforeach
            @if (!empty($actions))
              <td class="px-3 py-3 sm:px-6 sm:py-4">
                <div class="{{ $roundedCls }} {{ $skeletonBg }} h-3 w-1/2"></div>
              </td>
            @endif
          </tr>
        </template>
      </template>

      {{-- Real data rows --}}
      <template :key="record['{{ $key }}']" x-for="record in {{ $records }}">
        <tr
          :class="({{ $rowGrayCondition ?: 'false' }}) ?
          '{{ $rowDisabledBg }} {{ $rowDisabledText }} opacity-70 transition-opacity' :
          '{{ $rowText }}'">
          @if (!empty($actions))
            <td class="whitespace-nowrap px-3 py-3 text-xs sm:px-6 sm:py-4 sm:text-sm">
              <div class="flex space-x-2">
                @foreach ($actions as $action)
                  @php
                    $condition = trim($action['showIf'] ?? '') ?: 'true';
                  @endphp
                  <template x-if="{{ $condition }}">
                    <x-back::button :class="$action['class'] ?? ''" :disabled="$action['disabled'] ?? null" :icon="!empty($action['icon']) ? $action['icon'] : null" :label="$action['label'] ?? ''"
                      :loading="$action['loading'] ?? null" :on-click="$action['onClick'] ?? null" />
                  </template>
                @endforeach
              </div>
            </td>
          @endif
          @foreach ($columns as $col)
            @php
              $field = $col['field'] ?? null;
              $type = $col['type'] ?? 'text';
              $textKey = $col['textKey'] ?? 'name';
              $markerClass = $col['markerClass'] ?? '';
              $emptyText = $col['empty'] ?? '-';
              $classFn = $col['classFunction'] ?? '';
              // ★ slot variable name: "cell_name", "cell_code", etc.
              $cellSlotVar = $field ? 'cell_' . $field : null;
            @endphp

            <td class="whitespace-nowrap px-3 py-3 text-xs sm:px-6 sm:py-4 sm:text-sm">
              @if ($cellSlotVar && isset(${$cellSlotVar}))
                {{ ${$cellSlotVar} }}

                {{-- ★ 2) Otherwise, fall back to the existing type-based rendering --}}
                {{-- @elseif ($type === 'list')
 @php
 $emptyText = $col['empty'] ?? '-';
 $textKey = $col['textKey'] ?? 'name';
 @endphp

 <template x-if="record['{{ $field }}']?.length > 0">
 <ul class="space-y-1 pl-5">
 <template :key="index" x-for="(item, index) in record['{{ $field }}']">
 <li class="relative pl-4 text-sm leading-snug">
 <span
 :class="index % 3 === 0 ? '{{ $bulletA }}' : (index % 3 === 1 ? '{{ $bulletB }}' :
 '{{ $bulletC }}')"
 class="absolute left-0 top-1.5 block h-2 w-2 rounded-full"></span>
 <span x-text="$store.global.get_table(item, '{{ $textKey }}')"></span>
 </li>
 </template>
 </ul>
 </template>

 <template x-if="!record['{{ $field }}'] || record['{{ $field }}'].length === 0">
 <span class="{{ $faintText }}">{{ $emptyText }}</span>
 </template> --}}
              @elseif ($type === 'badge')
                <template :key="index" x-for="(item, index) in record['{{ $field }}']">
                  <span :class="'px-2 py-1 mr-1 rounded-full text-xs ' + {{ $classFn }}(item)"
                    x-text="(typeof item === 'object' && item?.value) ? item.value : item"></span>
                </template>
              @elseif ($type === 'latest')
                @php
                  $emptyText = $col['empty'] ?? '-';
                  $subField = $col['textKey'] ?? '-'; // e.g. `status.status`
                @endphp

                <template x-if="record['{{ $field }}']?.length > 0">
                  <span
                    x-text="$store.global.get_table(record['{{ $field }}'].at(-1), '{{ $subField }}') ?? '{{ $emptyText }}'">
                  </span>
                </template>
                <template x-if="!record['{{ $field }}'] || record['{{ $field }}'].length === 0">
                  <span class="{{ $faintText }}">{{ $emptyText }}</span>
                </template>
              @elseif ($type === 'list-multi')
                @php
                  $textKeys = $col['textKeys'] ?? [];
                  $emptyText = $col['empty'] ?? '-';
                @endphp

                <template x-if="record['{{ $field }}']?.length">
                  <ul class="space-y-1 pl-5">
                    <template :key="rIdx" x-for="(row, rIdx) in record['{{ $field }}']">
                      <li class="relative pl-4 text-sm leading-snug">
                        <span
                          :class="rIdx % 3 === 0 ? '{{ $bulletA }}' : (rIdx % 3 === 1 ? '{{ $bulletB }}' :
                              '{{ $bulletC }}')"
                          class="absolute left-0 top-1.5 block h-2 w-2 rounded-full"></span>
                        <template :key="rIdx + '-' + i" x-for="(key, i) in {{ json_encode($textKeys) }}">
                          <span class="block" x-text="$store.global.get_table(row, key)"></span>
                        </template>
                      </li>
                    </template>
                  </ul>
                </template>
                <template x-if="!record['{{ $field }}'] || record['{{ $field }}'].length === 0">
                  <span class="{{ $faintText }}">{{ $emptyText }}</span>
                </template>
              @elseif ($type === 'count')
                <template
                  x-if="Array.isArray(record['{{ $field }}']) && record['{{ $field }}'].length > 0">
                  <span x-text="record['{{ $field }}'].length"></span>
                </template>
                <template
                  x-if="!Array.isArray(record['{{ $field }}']) || record['{{ $field }}'].length === 0">
                  <span class="{{ $faintText }}">{{ $emptyText }}</span>
                </template>
              @elseif ($type === 'list-filtered')
                @php
                  $filterType = $col['filter'] ?? null; // 'normal' | 'supplier' | null
                @endphp

                <template x-if="record['{{ $field }}']?.length > 0">
                  <ul class="space-y-1 pl-5">
                    <template :key="i"
                      x-for="(item, i) in (() => {
 const list = record['{{ $field }}'] || [];
 if ('{{ $filterType }}' === 'supplier') {
 return list.filter(u => u?.supplier_supplier_id !== null);
 } else if ('{{ $filterType }}' === 'normal') {
 return list.filter(u => u?.supplier_supplier_id === null);
 }
 return list;
 })()">
                      <li class="relative space-y-0.5 pl-4 text-sm leading-snug">
                        <span
                          :class="i % 3 === 0 ? '{{ $bulletA }}' : (i % 3 === 1 ? '{{ $bulletB }}' :
                              '{{ $bulletC }}')"
                          class="absolute left-0 top-1.5 block h-2 w-2 rounded-full"></span>

                        <!-- Approved / Rejected (normal) -->
                        <template x-if="'{{ $filterType }}' === 'normal'">
                          <span class="{{ $badgeSuccess }}"
                            x-text="$store.global.get_table(item, 'status.status')"></span>
                        </template>
                        <template x-if="'{{ $filterType }}' === 'normal'">
                          <span class="{{ $badgeDanger }}"
                            x-text="$store.global.get_table(item, 'status.status')"></span>
                        </template>

                        <!-- Approved / Rejected (supplier) -->
                        <template x-if="'{{ $filterType }}' === 'supplier'">
                          <span class="{{ $badgeSuccess }}"
                            x-text="$store.global.get_table(item, 'status.status')"></span>
                        </template>
                        <template x-if="'{{ $filterType }}' === 'supplier'">
                          <span class="{{ $badgeDanger }}"
                            x-text="$store.global.get_table(item, 'status.status')"></span>
                        </template>

                        <!-- Current user -->
                        <template x-if="item?.user_id === {{ $currentUserId }}">
                          <span class="{{ $badgeAccent }}">{{ tenant_trans('table.text_002') }}</span>
                        </template>

                        <!-- Extra info when decided -->
                        <template
                          x-if="[{{ $approvedStatusId }}, {{ $rejectedStatusId }}, {{ $SupplierrejectedStatusId }}, {{ $SupplierapprovedStatusId }}].includes(item?.status_status_id)">
                          <div>
                            <div x-text="$store.global.get_table(item, 'user.login_id')"></div>
                            <div x-text="fmtDateTime($store.global.get_table(item, 'updated_at'))"></div>
                          </div>
                        </template>
                      </li>
                    </template>
                  </ul>
                </template>

                <template x-if="!record['{{ $field }}'] || record['{{ $field }}'].length === 0">
                  <span class="{{ $faintText }}">{{ $emptyText }}</span>
                </template>
              @elseif ($type === 'bool')
                <span x-text="fmtBool($store.global.get_table(record, '{{ $field }}'))"></span>
              @elseif ($type === 'date')
                <span x-text="fmtDate($store.global.get_table(record, '{{ $field }}'))"></span>
              @elseif ($type === 'datetime')
                <span x-text="fmtDateTime($store.global.get_table(record, '{{ $field }}'))"></span>
              @elseif ($type === 'currency')
                <span class="inline-block w-full text-right tabular-nums"
                  x-text="fmtCurrency($store.global.get_table(record, '{{ $field }}'))"></span>
              @elseif ($type === 'list')
                @php
                  $emptyText = $col['empty'] ?? '-';
                  $textKey = $col['textKey'] ?? 'name';
                  $split = (int) ($col['split_list_into'] ?? 0);
                  $hdrFmt = $col['split_header_fmt'] ?? '';
                  $filterKey = $col['filterKey'] ?? null; // e.g. 'store_delivery' or 'store.store_delivery'
                  $filterValue = array_key_exists('filterValue', $col) ? $col['filterValue'] : null; // allow false
                @endphp

                <template
                  x-if="(() => {
 const list = $store.global.get_table(record, '{{ $field }}') || [];
 if (!'{{ $filterKey }}') return list.length > 0;

 const key = '{{ $filterKey }}';
 const want = {{ json_encode($filterValue) }};

 const filtered = list.filter(item => $store.global.get_table(item, key) === want);
 return filtered.length > 0;
})()">

                  <div class="space-y-2">
                    <template :key="'grp-' + gi"
                      x-for="(grp, gi) in (() => {
 const list = $store.global.get_table(record, '{{ $field }}') || [];
 const key = '{{ $filterKey }}';
 const want = {{ json_encode($filterValue) }};

 const filtered = key ? list.filter(item => $store.global.get_table(item, key) === want) : list;
 return chunk(filtered, {{ $split ?: 0 }});
 })()">

                      <div>
                        <template x-if="{{ $split ? 'true' : 'false' }}">
                          <div class="{{ $titleText }} mb-1 text-xs"
                            x-text="`{{ $hdrFmt ? str_replace(['{label}', '{n}'], [$col['label'] ?? '', '${gi+1}'], $hdrFmt) : '' }}`">
                          </div>
                        </template>

                        <ul class="space-y-1 pl-5">
                          <template :key="'row-' + gi + '-' + i" x-for="(item, i) in grp">
                            <li class="relative pl-4 text-sm leading-snug">
                              <span
                                :class="i % 3 === 0 ? '{{ $bulletA }}' : (i % 3 === 1 ? '{{ $bulletB }}' :
                                    '{{ $bulletC }}')"
                                class="absolute left-0 top-1.5 block h-2 w-2 rounded-full"></span>
                              <span x-text="$store.global.get_table(item, '{{ $textKey }}')"></span>
                            </li>
                          </template>
                        </ul>
                      </div>
                    </template>
                  </div>
                </template>

                <template
                  x-if="(() => {
 const list = $store.global.get_table(record, '{{ $field }}') || [];
 const key = '{{ $filterKey }}';
 const want = {{ json_encode($filterValue) }};
 const filtered = key ? list.filter(item => $store.global.get_table(item, key) === want) : list;
 return filtered.length === 0;
})()">
                  <span class="{{ $faintText }}">{{ $emptyText }}</span>
                </template>

                {{-- 既存の分岐の中に追加 --}}
                {{-- New Image Types --}}
              @elseif ($type === 'image-list')
                @php
                  $srcKey = $col['srcKey'] ?? 'path';
                  $emptyText = $col['empty'] ?? '-';
                @endphp
                <template x-if="record['{{ $field }}']?.length > 0">
                  <div class="flex flex-wrap gap-1">
                    <template :key="index" x-for="(item, index) in record['{{ $field }}']">
                      <img :src="'/tenant/' + $store.global.get_table(item, '{{ $srcKey }}')"
                        class="{{ $panelBorder }} h-24 w-24 min-w-[6rem] rounded-sm border border-gray-200 bg-white object-contain p-0.5"
                        loading="lazy" />
                    </template>
                  </div>
                </template>
                <template x-if="!record['{{ $field }}'] || record['{{ $field }}'].length === 0">
                  <span class="{{ $faintText }}">{{ $emptyText }}</span>
                </template>
              @elseif ($type === 'image-latest')
                @php
                  $srcKey = $col['srcKey'] ?? 'path';
                  $emptyText = $col['empty'] ?? '-';
                @endphp
                <template x-if="record['{{ $field }}']?.length > 0">
                  <img
                    :src="'/tenant/' + $store.global.get_table(record['{{ $field }}'].at(-1),
                        '{{ $srcKey }}')"
                    class="{{ $panelBorder }} h-32 w-32 min-w-[6rem] rounded-sm border border-gray-200 bg-white object-contain p-0.5"
                    loading="lazy" />
                </template>
                <template x-if="!record['{{ $field }}'] || record['{{ $field }}'].length === 0">
                  <span class="{{ $faintText }}">{{ $emptyText }}</span>
                </template>
              @elseif ($type === 'image-at')
                @php
                  $srcKey = $col['srcKey'] ?? 'path';
                  $emptyText = $col['empty'] ?? '-';
                  $idx = $col['index'] ?? 0;
                @endphp
                <template x-if="record['{{ $field }}']?.length > {{ $idx }}">
                  <img
                    :src="'/tenant/' + $store.global.get_table(record['{{ $field }}'][{{ $idx }}],
                        '{{ $srcKey }}')"
                    class="{{ $panelBorder }} h-32 w-32 min-w-[6rem] rounded-sm border border-gray-200 bg-white object-contain p-0.5"
                    loading="lazy" />
                </template>
                <template
                  x-if="!record['{{ $field }}'] || record['{{ $field }}'].length <= {{ $idx }}">
                  <span class="{{ $faintText }}">{{ $emptyText }}</span>
                </template>
              @elseif ($type === 'compose')
                @php
                  $emptyText = $col['empty'] ?? '-';
                  $composeKeys = $col['composeKeys'] ?? []; // e.g. ['prefecture_name','city_name','address']
                  $separator = $col['separator'] ?? ''; // Allow customization if needed
                @endphp
                <span
                  x-text="(() => {
 const keys = {{ json_encode($composeKeys) }};
 const separator = '{{ $separator }}';
 // Fetch all parts and remove null/empty
 let parts = keys
 .map(k => $store.global.get_table(record, k))
 .filter(v => v != null && String(v).trim() !== '')
 .map(v => String(v).trim());

 // ---- Generic deduplication: remove consecutive substring overlaps ----
 if (parts.length > 1) {
 const cleaned = [];
 for (let i = 0; i < parts.length; i++) {
 const current = parts[i];
 const prev = cleaned[cleaned.length - 1] || '';
 // If the current starts with the previous value, trim overlap
 if (prev && current.startsWith(prev)) {
 cleaned.push(current.slice(prev.length).trim());
 } else {
 cleaned.push(current);
 }
 }
 parts = cleaned.filter(v => v !== '');
 }

 return parts.length ? parts.join(separator) : '{{ $emptyText }}';
 })()">
                </span>
              @elseif ($type === 'json')
                <span
                  x-text="(() => {
 const v = $store.global.get_table(record, '{{ $field }}');
 return v ? JSON.stringify(v) : '{{ $emptyText }}';
 })()"></span>
              @else
                <span x-text="$store.global.get_table(record, '{{ $field }}') ?? '-'"></span>
              @endif
            </td>
          @endforeach

        </tr>
      </template>
    </tbody>
  </table>
</div>
