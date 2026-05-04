<!-- prettier-ignore-start -->
@props([
 'label' => '',
 'error' => '', // Alpine expression or plain string (optional)
 'model' => '', // e.g. "form.order_table_list"
 'optionsVariable' => '',// Alpine var name, e.g. "orderTableList"
 'labelHtml' => '',
])

@php
 use Illuminate\Support\Str;

 $uid = 'mss_' . Str::random(6);
 $errId = $uid . '_error';

 // Theme-aware classes (safe fallbacks)
 $borderCls = $neutral['border'] ?? 'border-gray-300';
 $divideCls = $neutral['border'] ?? '';
 $radiusCls = $rounded ?? 'rounded-md';
 $ringCls = $focusRing200 ?? 'focus:ring-indigo-200';
 $fbdCls = $focusBorder500 ?? 'focus:border-indigo-500';
 $accentText = $text600 ?? 'text-indigo-600';

 $labelCls = $neutral['textSubtle'] ?? 'text-gray-700';
 $inputBg = $surface['card'] ?? 'bg-white';
 $inputText = $neutral['textMuted'] ?? 'text-gray-900';
 $headerText = $neutral['textMuted'] ?? 'text-gray-800';
 $helperText = $neutral['textFaint'] ?? 'text-gray-500';
 $hoverBg = $neutral['bgSoft'] ?? 'hover:bg-gray-50';
 $itemText = $neutral['textMuted'] ?? 'text-gray-900';
 $dragHandle = $neutral['textFaint'] ?? 'text-gray-400';
 $btnText = $neutral['textMuted'] ?? 'text-gray-600';
 $hoverText = $neutral['textSubtle'] ?? 'hover:text-gray-900';

 $hasLabelHtml = filled($labelHtml);

 // ---- Error expression (keeps your current “smart” behavior) ----
 $modelExpr = trim($model);
 $fieldKey = null;

 if (preg_match('/\\[(?:\\s*[\'"])([^\'"]+)(?:[\'"]\\s*)\\]\\s*$/', $modelExpr, $m)) {
 $fieldKey = $m[1];
 } else if (preg_match('/([A-Za-z0-9_]+)\\s*$/', $modelExpr, $m)) {
 $fieldKey = $m[1];
 }
 $fieldKey = $fieldKey ?? 'field';

 $rawError = trim($error);

 if ($rawError !== '') {
 $cleaned = preg_replace('/\.\*/', '', $rawError);
 $cleaned = preg_replace('/\[\s*([A-Za-z_][A-Za-z0-9_]*)\s*\]/', "['$1']", $cleaned);
 $looksLikeExpr = (bool) preg_match('/formErrors|this\.|\$|[\(\)\?\:\+\-\*\/]|==|!=|>=|<=|&&|\|\|/', $cleaned);
 $errorExpr = $looksLikeExpr ? $cleaned : json_encode($cleaned, JSON_UNESCAPED_UNICODE);
 } else {
 $fieldKeyJs = str_replace("'", "\\'", $fieldKey);
 $errorExpr = "(() => {
 try {
 const fe = (typeof formErrors !== 'undefined' && formErrors) ? formErrors : {};
 const key = '{$fieldKeyJs}';
 let v = fe[key];

 if (v === undefined || v === null || v === '') {
 const prefix = key + '.';
 for (const k in fe) {
 if (Object.prototype.hasOwnProperty.call(fe, k) && k && k.startsWith(prefix)) { v = fe[k]; break; }
 }
 }

 if (Array.isArray(v)) return v[0] ?? '';
 return v ?? '';
 } catch (e) { return ''; }
 })()";
 }
@endphp

<div class="space-y-2"
 x-data="multiSelectSortable('{{ $model }}', '{{ $optionsVariable }}')"
 x-init="init()">

 @if ($hasLabelHtml)
 <label class="block text-sm font-medium {{ $labelCls }}" for="{{ $uid }}_search">{!! $labelHtml !!}</label>
 @elseif ($label)
 <label class="block text-sm font-medium {{ $labelCls }}" for="{{ $uid }}_search">{{ $label }}</label>
 @endif

 @include('tenant.Back.components.ui-petit-label', ['kind' => '複数選択＋並べ替え'])

 <!-- Optional search -->
<input id="{{ $uid }}_search"
 type="text"
class="border {{ $radiusCls }} {{ $borderCls }} {{ $ringCls }} {{ $fbdCls }} {{ $inputBg }} {{ $inputText }} min-h-10 w-full px-3 py-2 text-sm shadow-sm focus:outline-hidden focus:ring-2"
 placeholder="{{ tenant_trans('select_multi_sortable.text_008') }}"
 x-model="query" />

<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">

 <!-- LEFT: Available options (multi-select) -->
 <div class="border {{ $radiusCls }} {{ $borderCls }} {{ $inputBg }} shadow-sm">
<div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
 <div class="text-sm font-semibold {{ $headerText }}">{{ tenant_trans('select_multi_sortable.text_001') }}</div>
<div class="flex flex-wrap items-center gap-2">
 <button type="button"
 class="text-xs {{ $btnText }} {{ $hoverText }}"
 @click="selectAllFiltered()">{{ tenant_trans('select_multi_sortable.text_002') }}</button>
 <button type="button"
 class="text-xs {{ $btnText }} {{ $hoverText }}"
 @click="clearAll()">{{ tenant_trans('select_multi_sortable.text_003') }}</button>
 </div>
 </div>

<div class="{{ $divideCls }} max-h-[45vh] overflow-y-auto sm:max-h-72">
 <template x-for="id in filteredAvailableIds()" :key="id">
 <label class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm {{ $hoverBg }}">
 <input type="checkbox"
 class="{{ $accentText }} {{ $ringCls }} {{ $borderCls }} rounded-sm focus:ring-2"
 :value="id"
 :checked="isSelected(id)"
 @change="toggle(id)" />
 <span class="{{ $itemText }}" x-text="labelOf(id)"></span>
 </label>
 </template>

 <div class="px-3 py-3 text-sm {{ $helperText }}" x-show="filteredAvailableIds().length === 0">{{ tenant_trans('select_multi_sortable.text_004') }}</div>
 </div>
 </div>

 <!-- RIGHT: Selected + sortable -->
 <div class="border {{ $radiusCls }} {{ $borderCls }} {{ $inputBg }} shadow-sm">
 <div class="px-3 py-2">
 <div class="text-sm font-semibold {{ $headerText }}">{{ tenant_trans('select_multi_sortable.text_005') }}<span class="ml-1 text-xs font-normal {{ $helperText }}" x-text="`(${selected.length})`"></span>
 </div>
 <div class="mt-1 text-xs {{ $helperText }}">{{ tenant_trans('select_multi_sortable.text_006') }}</div>
 </div>

<ul class="{{ $divideCls }} max-h-[45vh] overflow-y-auto sm:max-h-72"
 @dragover.prevent
 @drop.prevent="onDropList($event)">
 <template x-for="(id, idx) in selected" :key="id">
 <li class="flex items-center gap-2 px-3 py-2"
 :data-id="id"
 draggable="true"
 @dragstart="onDragStart(id)"
 @dragenter.prevent="onDragEnter(id)"
 @dragend="onDragEnd()"
 >
 <!-- drag handle -->
 <span class="cursor-grab select-none {{ $dragHandle }}" title="Drag">⋮⋮</span>

 <div class="min-w-0 flex-1">
 <div class="truncate text-sm {{ $itemText }}" x-text="labelOf(id)"></div>
 <div class="text-[11px] {{ $helperText }}" x-text="`ID: ${id}`"></div>
 </div>

 <div class="flex items-center gap-1">
 <button type="button"
 class="rounded-sm px-2 py-1 text-xs {{ $btnText }} {{ $hoverBg }} disabled:opacity-40"
 :disabled="idx === 0"
 @click="move(id, -1)"
 title="{{ tenant_trans('select_multi_sortable.text_009') }}">
 ↑
 </button>
 <button type="button"
 class="rounded-sm px-2 py-1 text-xs {{ $btnText }} {{ $hoverBg }} disabled:opacity-40"
 :disabled="idx === selected.length - 1"
 @click="move(id, 1)"
 title="{{ tenant_trans('select_multi_sortable.text_010') }}">
 ↓
 </button>
 <button type="button"
 class="rounded-sm px-2 py-1 text-xs text-red-600 hover:bg-red-50"
 @click="remove(id)"
 title="{{ tenant_trans('select_multi_sortable.delete') }}">
 ✕
 </button>
 </div>
 </li>
 </template>

 <li class="px-3 py-3 text-sm {{ $helperText }}" x-show="selected.length === 0">{{ tenant_trans('select_multi_sortable.text_007') }}</li>
 </ul>
 </div>

 </div>

 <p class="mt-1 text-sm text-red-600" id="{{ $errId }}" x-text="{!! $errorExpr !!}"></p>
</div>
<!-- prettier-ignore-end -->
<script>
  function multiSelectSortable(modelPath, optionsVar) {
    return {
      modelPath,
      optionsVar,

      // state
      selected: [],
      query: '',
      draggedId: null,
      dragOverId: null,

      init() {
        // initial sync from model -> local
        const v = this.getByPath(this.$data, this.modelPath);
        this.selected = Array.isArray(v) ? v.map(n => Number(n)).filter(n => !Number.isNaN(n)) : [];
        this.syncToModel();

        // keep local in sync if model changes externally
        this.$watch(
          () => this.getByPath(this.$data, this.modelPath),
          (nv) => {
            const next = Array.isArray(nv) ? nv.map(n => Number(n)).filter(n => !Number.isNaN(n)) : [];
            if (!this.sameArray(next, this.selected)) this.selected = [...next];
          }
        );
      },

      // ----- data access -----
      options() {
        return (this.$data && this.optionsVar && this.$data[this.optionsVar]) ? this.$data[this.optionsVar] : {};
      },
      allIds() {
        return Object.keys(this.options()).map(k => Number(k)).filter(n => !Number.isNaN(n));
      },
      labelOf(id) {
        const o = this.options();
        return o && o[id] !== undefined ? o[id] : String(id);
      },

      // ----- model sync -----
      syncToModel() {
        this.setByPath(this.$data, this.modelPath, [...this.selected]);
      },

      // ----- selection -----
      isSelected(id) {
        return Array.isArray(this.selected) && this.selected.includes(Number(id));
      },
      toggle(id) {
        id = Number(id);
        if (this.isSelected(id)) {
          this.selected = this.selected.filter(x => x !== id);
        } else {
          this.selected = [...this.selected, id];
        }
        this.syncToModel();
      },
      remove(id) {
        id = Number(id);
        this.selected = this.selected.filter(x => x !== id);
        this.syncToModel();
      },
      clearAll() {
        this.selected = [];
        this.syncToModel();
      },
      selectAllFiltered() {
        const ids = this.filteredAvailableIds();
        const set = new Set(this.selected);
        ids.forEach(id => set.add(Number(id)));
        this.selected = Array.from(set);
        this.syncToModel();
      },

      // ----- reorder -----
      move(id, dir) {
        id = Number(id);
        const i = this.selected.indexOf(id);
        if (i < 0) return;
        const j = i + dir;
        if (j < 0 || j >= this.selected.length) return;

        const arr = [...this.selected];
        const tmp = arr[i];
        arr[i] = arr[j];
        arr[j] = tmp;

        this.selected = arr;
        this.syncToModel();
      },

      // drag & drop
      onDragStart(id) {
        this.draggedId = Number(id);
      },
      onDragEnter(id) {
        this.dragOverId = Number(id);
      },
      onDragEnd() {
        this.draggedId = null;
        this.dragOverId = null;
      },
      onDropList() {
        if (this.draggedId == null || this.dragOverId == null) return;
        if (this.draggedId === this.dragOverId) return;

        const from = this.selected.indexOf(this.draggedId);
        const to = this.selected.indexOf(this.dragOverId);
        if (from < 0 || to < 0) return;

        const arr = [...this.selected];
        arr.splice(from, 1);
        arr.splice(to, 0, this.draggedId);

        this.selected = arr;
        this.syncToModel();
        this.onDragEnd();
      },

      // ----- filtering -----
      filteredAvailableIds() {
        const q = (this.query || '').trim().toLowerCase();
        const ids = this.allIds();
        if (!q) return ids;

        return ids.filter(id => (this.labelOf(id) || '').toString().toLowerCase().includes(q));
      },

      // ----- utils -----
      sameArray(a, b) {
        if (!Array.isArray(a) || !Array.isArray(b)) return false;
        if (a.length !== b.length) return false;
        for (let i = 0; i < a.length; i++)
          if (a[i] !== b[i]) return false;
        return true;
      },

      // path helpers: supports dot + bracket like form.items[0].id or form['key']
      getByPath(obj, path) {
        try {
          if (!obj || !path) return undefined;
          const parts = this.pathToParts(path);
          let cur = obj;
          for (const p of parts) {
            if (cur == null) return undefined;
            cur = cur[p];
          }
          return cur;
        } catch (e) {
          return undefined;
        }
      },
      setByPath(obj, path, value) {
        try {
          if (!obj || !path) return;
          const parts = this.pathToParts(path);
          let cur = obj;
          for (let i = 0; i < parts.length - 1; i++) {
            const p = parts[i];
            if (cur[p] == null || typeof cur[p] !== 'object') cur[p] = {};
            cur = cur[p];
          }
          cur[parts[parts.length - 1]] = value;
        } catch (e) {}
      },
      pathToParts(path) {
        // Convert bracket notation to dots:
        // form['a-b'] -> form.a-b (kept as string key via tokenization)
        const tokens = [];
        let s = String(path).trim();

        // tokenize: dots + [..]
        // Examples supported:
        // form.order_table_list
        // form['order_table_list']
        // form["order_table_list"]
        // form.items[0].id
        const re = /([^\.\[\]]+)|\[(\d+)\]|\[(?:'([^']+)'|"([^"]+)")\]/g;
        let m;
        while ((m = re.exec(s)) !== null) {
          if (m[1] !== undefined) tokens.push(m[1]);
          else if (m[2] !== undefined) tokens.push(Number(m[2]));
          else if (m[3] !== undefined) tokens.push(m[3]);
          else if (m[4] !== undefined) tokens.push(m[4]);
        }
        return tokens;
      },
    };
  }
</script>
