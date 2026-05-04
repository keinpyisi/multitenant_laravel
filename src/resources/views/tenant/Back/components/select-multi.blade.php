<!-- prettier-ignore-start -->
@props([
 'label' => '',
 'error' => '', // Alpine expression or plain string
 'model' => '', // e.g. "form.category_id" (Alpine expression)
 'prob' => 5,
 'optionsVariable' => '', // Alpine var name, e.g. "categoryOptions"
 'disabledIdsExpr' => null, // e.g. "window.order_status_all_rejected_ids || []"
 'labelHtml' => '',
])

@php
 use Illuminate\Support\Str;

 $uid = 'ms_' . Str::random(6);
 $errId = $uid . '_error';

 // Theme-aware classes (safe fallbacks)
 $borderCls = $neutral['border'] ?? 'border-gray-300';
 $divideCls = $neutral['border'] ?? '';
 $radiusCls = $rounded ?? 'rounded-md';
 $ringCls = $focusRing200 ?? 'focus:ring-indigo-200';
 $fbdCls = $focusBorder500 ?? 'focus:border-indigo-500';
 $accentText = $text600 ?? 'text-indigo-600';
 $labelCls = $neutral['textSubtle'] ?? 'text-gray-700'; // New
 $inputBg = $surface['card'] ?? 'bg-white'; // New
 $inputText = $neutral['textMuted'] ?? 'text-black'; // New
 $iconColor = $neutral['textFaint'] ?? 'text-gray-400'; // New
 $hoverBg = $neutral['bgSoft'] ?? 'hover:bg-gray-50'; // New

 $hasLabelHtml = filled($labelHtml);

 // NEW: derive the field key from $model (supports dot or bracket notations)
 $modelExpr = trim($model);
 $fieldKey = null;

 // Try bracket-notation first: form['category_id'] or form["category_id"]
 if (preg_match('/\\[(?:\\s*[\'"])([^\'"]+)(?:[\'"]\\s*)\\]\\s*$/', $modelExpr, $m)) {
 $fieldKey = $m[1];
 } else {
 // Fallback: last identifier after a dot: form.category_id -> category_id
 if (preg_match('/([A-Za-z0-9_]+)\\s*$/', $modelExpr, $m)) {
 $fieldKey = $m[1];
 }
 }
 $fieldKey = $fieldKey ?? 'category_id'; // safe fallback

// 既存の $errorExpr 作成部分を差し替え
$rawError = trim($error);

if ($rawError !== '') {
 // 1) ".*" を除去（Laravel 由来のワイルドカードを Alpine 向けに無効化）
 $cleaned = preg_replace('/\.\*/', '', $rawError);

 // 2) ブラケット記法の未クォートキーを自動クォート化
 // 例: formErrors[category_id] -> formErrors['category_id']
 // 変換対象: [ identifier ] 形式（identifier = [A-Za-z_][A-Za-z0-9_]*）
 $cleaned = preg_replace('/\[\s*([A-Za-z_][A-Za-z0-9_]*)\s*\]/', "['$1']", $cleaned);

 // 3) $error がプレーン文字列か式かをザックリ判定
 // formErrors, this., $, など“式っぽい”トークンを含むなら式として扱い、
 // そうでなければリテラル文字列としてエンコードして表示
 $looksLikeExpr = (bool) preg_match('/formErrors|this\.|\$|[\(\)\?\:\+\-\*\/]|==|!=|>=|<=|&&|\|\|/', $cleaned);

 if ($looksLikeExpr) {
 $errorExpr = $cleaned;
 } else {
 // プレーン文字列 → そのまま表示
 $errorExpr = json_encode($cleaned, JSON_UNESCAPED_UNICODE);
 }
} else {
 // フィールドキーを JS のシングルクォート文字列に safely 埋め込む
 $fieldKeyJs = str_replace("'", "\\'", $fieldKey);

 // デフォルト（スマート探索）: formErrors[field] または formErrors[field.N]
 $errorExpr = "(() => {
 try {
 const fe = (typeof formErrors !== 'undefined' && formErrors) ? formErrors : {};
 const key = '{$fieldKeyJs}';
 let v = fe[key];

 if (v === undefined || v === null || v === '') {
 const prefix = key + '.';
 for (const k in fe) {
 if (Object.prototype.hasOwnProperty.call(fe, k) && k && k.startsWith(prefix)) {
 v = fe[k];
 break;
 }
 }
 }

 if (Array.isArray(v)) {
 return v[0] ?? '';
 }
 return v ?? '';
 } catch (e) {
 return '';
 }
 })()";
}

 $hasReactiveError = true; // we always render an Alpine expression now
@endphp

<div class="space-y-1"
 x-data="multiSelectDropdown(() => {{ $model }}, () => $data['{{ $optionsVariable }}'], {{ (int) $prob }})"
 x-effect="
 const val = getSelectedRef();
 selected = Array.isArray(val) ? [...val] : [];
 "
 x-init="init()">
 @if ($hasLabelHtml)
 <label class="block text-sm font-medium {{ $labelCls }}" for="{{ $uid }}_button">{!! $labelHtml !!}</label>
 @elseif ($label)
 <label class="block text-sm font-medium {{ $labelCls }}" for="{{ $uid }}_button">{{ $label }}</label>
 @endif

 @include('tenant.Back.components.ui-petit-label', ['kind' => '複数選択（リスト）'])

 <div class="relative">
 <!-- Toggle button -->
 <button
 :aria-expanded="open ? 'true' : 'false'"
 @click="open = !open"
 @keydown.arrow-down.prevent="open = true; $nextTick(() => { $refs.firstOption?.focus() })"
 @keydown.enter.prevent="open = !open"
 @keydown.escape.stop.prevent="open = false"
 @keydown.space.prevent="open = !open"
 aria-controls="{{ $uid }}_listbox"
 aria-describedby="{{ $errId }}"
 aria-haspopup="listbox"
 class="border {{ $radiusCls }} {{ $borderCls }} ring-1 {{ $neutral['ring'] ?? 'ring-gray-200' }} {{ $ringCls }} {{ $fbdCls }} {{ $inputBg }} {{ $inputText }} min-h-10 w-full px-3 py-2 text-left text-sm shadow-sm focus:outline-hidden focus:ring-2"
 id="{{ $uid }}_button"
 type="button">
 <span x-text="labelText()"></span>
 <i class="fas fa-chevron-down absolute right-2 top-1/2 -translate-y-1/2 {{ $iconColor }}"></i>
 </button>

 <!-- Dropdown -->
 <div
 @click.outside="open = false"
 aria-multiselectable="true"
 class="{{ $radiusCls }} {{ $borderCls }} {{ $inputBg }} absolute z-30 mt-1 max-h-[60vh] w-full overflow-y-auto shadow-sm sm:max-h-96"
 id="{{ $uid }}_listbox"
 role="listbox"
 x-cloak
 x-show="open">
 <ul class="{{ $divideCls }} text-sm {{ $inputText }}">
 <template :key="id" x-for="(label, id) in $data['{{ $optionsVariable }}']">
 <li
 :aria-selected="Array.isArray(selected) && selected.includes(Number(id))"
 class="flex items-center gap-2 px-3 py-2"
 :class="( ({{ $disabledIdsExpr ?? 'false' }}) && Array.isArray({{ $disabledIdsExpr ?? '[]' }}) && ({{ $disabledIdsExpr ?? '[]' }}).includes(Number(id)) ) ? 'opacity-50 cursor-not-allowed bg-gray-50' : '{{ $hoverBg }}'"
 tabindex="-1"
 x-ref="firstOption">
 <input
 :checked="Array.isArray(selected) && selected.includes(Number(id))"
 :disabled="( ({{ $disabledIdsExpr ?? 'false' }}) && Array.isArray({{ $disabledIdsExpr ?? '[]' }}) && ({{ $disabledIdsExpr ?? '[]' }}).includes(Number(id)) )"
 :value="id"
 @change="toggle(Number(id))"
 class="{{ $accentText }} {{ $ringCls }} {{ $borderCls }} mr-2 rounded-sm focus:ring-2 disabled:cursor-not-allowed"
 type="checkbox" />
 <span x-text="label"></span>
 </li>
 </template>
 </ul>
 </div>
 </div>

 @if ($hasReactiveError)
 <p class="mt-1 text-sm text-red-600" id="{{ $errId }}" x-text="{!! $errorExpr !!}"></p>
 @endif
</div>
<!-- prettier-ignore-end -->
