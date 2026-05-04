// ─── Imports ────────────────────────────────────────────────────────────────
import axios from 'axios';
// Ensure langs helper exists
window.langs =
  window.langs ||
  ((jpOrKey, en) => {
    if (en === undefined) {
      const key = jpOrKey.startsWith('lang.') ? jpOrKey.slice(5) : jpOrKey;
      return window.Lang?.[key] || jpOrKey;
    }
    return window.Laravel?.lang === 'en' ? en : jpOrKey;
  });
const langs = window.langs;

import Swal from '../utils/sweetalert2';
import '@fortawesome/fontawesome-free/css/all.min.css';
import Quill from 'quill';
window.Quill = Quill;
import './alphine';
import flatpickr from 'flatpickr';
import { Japanese } from 'flatpickr/dist/l10n/ja.js';
import monthSelectPlugin from 'flatpickr/dist/plugins/monthSelect/index';
// styles (important)
import 'flatpickr/dist/flatpickr.css';
import 'flatpickr/dist/plugins/monthSelect/style.css';
import ApexCharts from 'apexcharts';
import toastr from 'toastr';
import { EditorState, Compartment } from '@codemirror/state';
import { EditorView } from '@codemirror/view';
import { basicSetup } from 'codemirror'; // basicSetup is included in the codemirror package
import { html } from '@codemirror/lang-html';
import { css } from '@codemirror/lang-css';
import { javascript } from '@codemirror/lang-javascript';
import { oneDark, oneDarkHighlightStyle } from '@codemirror/theme-one-dark';
import { php } from '@codemirror/lang-php';
import { syntaxHighlighting } from '@codemirror/language';
import { cobalt2 } from '@fsegurai/codemirror-theme-cobalt2';

const languageConf = new Compartment();
window.languageConf = languageConf;
window.cobalt2 = cobalt2;
window.EditorState = EditorState;
window.EditorView = EditorView;
window.syntaxHighlighting = syntaxHighlighting;

window.basicSetup = basicSetup;
window.codemirror_html = html;
window.codemirror_css = css;
window.codemirror_js = javascript;
window.codemirror_theme_dark = oneDark;
window.oneDarkHighlightStyle = oneDarkHighlightStyle;
window.codemirror_php = php;
window.__swalOpenCount = 0;

const autoLanguage = EditorState.transactionExtender.of((tr) => {
  if (!tr.docChanged) return null;
  const text = tr.newDoc.sliceString(0, 200).trim();
  let newLang = javascript; // default
  if (/^\s*</.test(text)) newLang = html;
  else if (/^\s*(@import|:root|[.#]?[a-zA-Z_-]+\s*\{)/.test(text)) newLang = css;

  const stateLang = tr.startState.facet(EditorState.languageDataAt(0, 'name'));
  const currentLang = stateLang.length > 0 ? stateLang[0] : null;

  if (
    (newLang === html && currentLang === 'html') ||
    (newLang === css && currentLang === 'css') ||
    (newLang === javascript && currentLang === 'javascript')
  )
    return null;

  return { effects: languageConf.reconfigure(newLang()) };
});
window.autoLanguage = autoLanguage;

// ─── Barcode + PDF imports ───────────────────────────────────────────────────
import { BrowserMultiFormatReader } from '@zxing/browser';
import { DecodeHintType, BarcodeFormat, NotFoundException } from '@zxing/library';
window.NotFoundException = NotFoundException;
const hints = new Map();
hints.set(DecodeHintType.TRY_HARDER, true);
hints.set(DecodeHintType.POSSIBLE_FORMATS, [
  BarcodeFormat.QR_CODE,
  BarcodeFormat.CODE_128,
  BarcodeFormat.CODE_39,
  BarcodeFormat.EAN_13,
  BarcodeFormat.EAN_8,
  BarcodeFormat.ITF,
  BarcodeFormat.UPC_A,
  BarcodeFormat.UPC_E,
  BarcodeFormat.PDF_417,
  BarcodeFormat.DATA_MATRIX,
]);
const ZXReader = new BrowserMultiFormatReader();
ZXReader.setHints(hints);
window.ZXReader = ZXReader;

import * as pdfjsLib from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;

window.ApexCharts = ApexCharts;

import mermaid from 'mermaid';
mermaid.initialize({
  startOnLoad: false,
  securityLevel: 'loose',
  theme: 'base',
  flowchart: { htmlLabels: true },
});
window.mermaid = mermaid;

import JsBarcode from 'jsbarcode';
window.JsBarcode = JsBarcode;

// ─── Date Pickers (flatpickr) ───────────────────────────────────────────────
// Locale follows header language (window.Laravel.lang set in tenant Back master)
const fpLocale = window.Laravel?.lang === 'ja' ? Japanese : undefined;
const fpDateFormat = window.Laravel?.lang === 'ja' ? 'Y年n月j日' : 'M j, Y';

/** Keep calendar inside modal DOM so Alpine @click.away does not fire when changing month/year. */
function fpModalAppendHost(el) {
  if (!el || typeof el.closest !== 'function') return undefined;
  return el.closest('[role="dialog"]') || el.closest('[aria-modal="true"]') || undefined;
}

document.querySelectorAll('.datepicker').forEach((fpEl) => {
  const appendTo = fpModalAppendHost(fpEl);
  flatpickr(fpEl, {
    mode: 'range',
    static: true,
    monthSelectorType: 'static',
    locale: fpLocale,
    dateFormat: fpDateFormat,
    defaultDate: [new Date().setDate(new Date().getDate() - 6), new Date()],
    ...(appendTo ? { appendTo } : {}),
    prevArrow:
      '<svg class="fill-current" width="7" height="11" viewBox="0 0 7 11"><path d="M5.4 10.8l1.4-1.4-4-4 4-4L5.4 0 0 5.4z" /></svg>',
    nextArrow:
      '<svg class="fill-current" width="7" height="11" viewBox="0 0 7 11"><path d="M1.4 10.8L0 9.4l4-4-4-4L1.4 0l5.4 5.4z" /></svg>',
    onReady: (selectedDates, dateStr, instance) => {
      instance.element.value = dateStr.replace('to', '-');
      const customClass = instance.element.getAttribute('data-class');
      if (customClass) instance.calendarContainer.classList.add(customClass);
    },
    onChange: (selectedDates, dateStr, instance) => {
      instance.element.value = dateStr.replace('to', '-');
    },
  });
});
// Month picker (YYYY-MM)
document.querySelectorAll('.monthpicker').forEach((fpEl) => {
  const appendTo = fpModalAppendHost(fpEl);
  flatpickr(fpEl, {
    disableMobile: true,
    allowInput: false,
    locale: fpLocale,
    ...(appendTo ? { appendTo } : {}),
    plugins: [
      new monthSelectPlugin({
        shorthand: true,
        dateFormat: 'Y-m', // value sent to backend
        altFormat: window.langs('lang.label_4381f704'), // Japanese display
        theme: 'light',
      }),
    ],
  });
});

function guessTenantFromPath() {
  try {
    const path = window.location?.pathname || '';
    const parts = path.split('/').filter(Boolean); // e.g. ["backend","fuji","order","list"]
    if (!parts.length) return null;
    const backendPrefix = window.Laravel?.access?.BACKEND || 'backend';
    const idx = parts.indexOf(backendPrefix);
    if (idx >= 0 && parts.length > idx + 1) {
      return parts[idx + 1];
    }
    return parts.length >= 2 ? parts[1] : parts[0] || null;
  } catch {
    return null;
  }
}

function dispatchInputEvents(el) {
  try {
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  } catch {
    // noop
  }
}

// ─── Global Assignments ─────────────────────────────────────────────────────
window.axios = axios;

// SweetAlert2: Confirm = Primary (brand/green), Cancel = Ghost, Danger/Deny = Red. Resolved at fire-time so Theme is always current.
function getSwalThemeCustomClass() {
  const T = window.Theme || {};
  const root = document.documentElement;

  // Check if theme uses gradients
  const isGradientTheme =
    T.btn && (String(T.btn).includes('gradient') || String(T.btn).includes('from-') || String(T.btn).includes('to-'));

  const colorMap = {
    'purple-400': '#c084fc',
    'purple-500': '#a855f7',
    'purple-600': '#9333ea',
    'pink-400': '#f472b6',
    'pink-500': '#ec4899',
    'pink-600': '#db2777',
    'red-400': '#f87171',
    'red-500': '#ef4444',
    'red-600': '#dc2626',
    'orange-400': '#fb923c',
    'orange-500': '#f97316',
    'orange-600': '#ea580c',
    'yellow-400': '#facc15',
    'yellow-500': '#eab308',
    'yellow-600': '#ca8a04',
    'indigo-400': '#818cf8',
    'indigo-500': '#6366f1',
    'indigo-600': '#4f46e5',
    'indigo-700': '#4338ca',
    'indigo-800': '#3730a3',
    'indigo-900': '#312e81',
    'blue-400': '#60a5fa',
    'blue-500': '#3b82f6',
    'blue-600': '#2563eb',
    'emerald-400': '#34d399',
    'emerald-500': '#10b981',
    'emerald-600': '#059669',
    'sky-400': '#38bdf8',
    'sky-500': '#0ea5e9',
    'sky-600': '#0284c7',
  };

  const darkenHex = (hex, factor = 0.82) => {
    const h = hex.replace('#', '');
    if (h.length !== 6) return hex;
    const r = Math.max(0, Math.round(parseInt(h.slice(0, 2), 16) * factor));
    const g = Math.max(0, Math.round(parseInt(h.slice(2, 4), 16) * factor));
    const b = Math.max(0, Math.round(parseInt(h.slice(4, 6), 16) * factor));
    return `#${r.toString(16).padStart(2, '0')}${g.toString(16).padStart(2, '0')}${b.toString(16).padStart(2, '0')}`;
  };

  const darkenGradient = (gradientCss) => {
    if (!gradientCss) return gradientCss;
    return gradientCss.replace(/#[a-fA-F0-9]{6}/g, (hex) => darkenHex(hex, 0.82));
  };

  const convertTailwindGradient = (twClass, prefix = 'confirm') => {
    if (!twClass || typeof twClass !== 'string') return null;

    let direction = '135deg';
    if (twClass.includes('to-r')) direction = '90deg';
    else if (twClass.includes('to-l')) direction = '270deg';
    else if (twClass.includes('to-t')) direction = '0deg';
    else if (twClass.includes('to-b')) direction = '180deg';
    else if (twClass.includes('to-tr')) direction = '45deg';
    else if (twClass.includes('to-tl')) direction = '315deg';
    else if (twClass.includes('to-br')) direction = '135deg';
    else if (twClass.includes('to-bl')) direction = '225deg';

    const fromMatch = twClass.match(/from-([a-z0-9-]+)/);
    const viaMatch = twClass.match(/via-([a-z0-9-]+)/);
    const toMatch = twClass.match(/to-([a-z0-9-]+)/);

    const fromColor = fromMatch ? colorMap[fromMatch[1]] || '#6366f1' : '#6366f1';
    const viaColor = viaMatch ? colorMap[viaMatch[1]] || null : null;
    const toColor = toMatch ? colorMap[toMatch[1]] || '#ec4899' : '#ec4899';

    let gradient = `linear-gradient(${direction}, ${fromColor} 0%`;
    if (viaColor) gradient += `, ${viaColor} 50%`;
    gradient += `, ${toColor} 100%)`;

    root.style.setProperty(`--swal-gradient-${prefix}-start`, fromColor);
    root.style.setProperty(`--swal-gradient-${prefix}-end`, toColor);
    return gradient;
  };

  let primaryBtn, ghostBtn, dangerBtn;

  if (isGradientTheme) {
    const confirmGradient = convertTailwindGradient(T.btn, 'confirm');
    const dangerGradient = convertTailwindGradient(
      T.btn_danger || 'bg-gradient-to-r from-red-600 to-red-400',
      'danger',
    );

    if (confirmGradient) {
      root.style.setProperty('--swal-gradient-confirm', confirmGradient);
      root.style.setProperty('--swal-gradient-confirm-hover', darkenGradient(confirmGradient));
    }
    if (dangerGradient) {
      root.style.setProperty('--swal-gradient-danger', dangerGradient);
      root.style.setProperty('--swal-gradient-danger-hover', darkenGradient(dangerGradient));
    }

    primaryBtn = 'swal-gradient-confirm';
    ghostBtn = (T.btnGhost && String(T.btnGhost).trim()) || 'bg-white text-gray-700 border border-gray-300';
    dangerBtn = 'swal-gradient-deny';
  } else {
    primaryBtn = (T.btn && String(T.btn).trim()) || 'bg-emerald-600 text-white rounded-md hover:brightness-95';
    ghostBtn =
      (T.btnGhost && String(T.btnGhost).trim()) || 'bg-white text-gray-700 border border-gray-300 hover:bg-gray-50';
    dangerBtn = (T.btnDanger && String(T.btnDanger).trim()) || 'bg-red-600 text-white rounded-md';
  }

  const loaderCls = (T.text && T.text['600']) || 'text-emerald-600';
  const sameSize = ' min-w-[140px] px-4 py-2';

  return {
    container: 'z-[100000]',
    popup: 'z-[100001] swal2-theme-buttons',
    backdrop: 'z-[100000]',
    confirmButton: isGradientTheme
      ? primaryBtn + sameSize
      : primaryBtn + sameSize + ' focus:outline-none focus:ring-2 focus:ring-offset-2',
    cancelButton: isGradientTheme ? ghostBtn + sameSize : ghostBtn + sameSize,
    denyButton: isGradientTheme ? dangerBtn + sameSize : dangerBtn + sameSize,
    loader: loaderCls,
    icon: 'swal-icon-in',
  };
}

function isDeleteConfirm(opts) {
  const title = String(opts.title || '');
  const text = String(opts.text || '');
  const confirm = String(opts.confirmButtonText || '');
  if (/削除/.test(title) || /削除/.test(text)) return true;
  if (/削除|delete/i.test(confirm)) return true;
  if (
    (opts.icon === 'warning' || opts.icon === 'error') &&
    opts.showCancelButton &&
    /取り消せません|cannot be undone|undo/i.test(text)
  )
    return true;
  return false;
}

const SoftSwal = Swal.mixin({
  showClass: { popup: 'swal-soft-in', backdrop: 'swal-backdrop-in', icon: 'swal-icon-in' },
  hideClass: { popup: 'swal-soft-out', backdrop: 'swal-backdrop-out', icon: 'swal-icon-out' },
  customClass: getSwalThemeCustomClass(),
  buttonsStyling: false,
  reverseButtons: false,
  allowEscapeKey: false,
  allowOutsideClick: false,
  returnFocus: false,
});

const SWAL_BUTTON_SIZE = ' min-w-[140px] px-4 py-2';
const SWAL_YES_JA = () =>
  window.Lang?.yes ?? (typeof window.langs === 'function' ? window.langs('lang.yes') : null) ?? 'はい';

const SWAL_TITLE_JA = (icon) => {
  const i = String(icon || '').toLowerCase();
  if (i === 'success') return window.langs('lang.success_title') || '成功';
  if (i === 'error') return window.langs('lang.error_title') || 'エラー';
  if (i === 'warning') return window.langs('lang.label_138a6766') || '注意';
  if (i === 'info') return window.langs('lang.label_e45f66e0') || '情報';
  if (i === 'question') return '質問';
  return icon;
};

const originalFire = SoftSwal.fire.bind(SoftSwal);
SoftSwal.fire = function (arg1, arg2, arg3) {
  const themeClass = getSwalThemeCustomClass();
  let opts = typeof arg1 === 'object' && arg1 !== null ? { ...arg1 } : { title: arg1, text: arg2, icon: arg3 };

  // Localize status titles to Japanese by default
  const isEn = window.Laravel?.lang === 'en';
  if (!isEn) {
    const icon = String(opts.icon || '').toLowerCase();
    const title = String(opts.title || '').trim();
    const statusWords = ['success', 'error', 'warning', 'info', 'question'];

    if (statusWords.includes(title.toLowerCase())) {
      opts.title = SWAL_TITLE_JA(title.toLowerCase());
    } else if (!title && icon && statusWords.includes(icon)) {
      opts.title = SWAL_TITLE_JA(icon);
    }
  }

  const confirmText = String(opts.confirmButtonText ?? '').trim();
  if (confirmText === '' || /^yes$/i.test(confirmText)) {
    opts.confirmButtonText = SWAL_YES_JA();
  }

  const callerClass = opts.customClass || {};
  const merged = { ...themeClass, ...callerClass };

  const T = window.Theme || {};
  const isGradientTheme =
    T.btn && (String(T.btn).includes('gradient') || String(T.btn).includes('from-') || String(T.btn).includes('to-'));

  const icon = String(opts.icon || '').toLowerCase();
  const brandIcons = ['success', 'info', 'question'];
  const dangerIcons = ['warning', 'error'];

  if (!callerClass.confirmButton) {
    if (isGradientTheme) {
      if (isDeleteConfirm(opts) || icon === 'error') merged.confirmButton = 'swal-gradient-danger';
      else if (icon === 'success') merged.confirmButton = 'swal-gradient-success';
      else if (icon === 'info') merged.confirmButton = 'swal-gradient-info';
      else if (icon === 'warning') merged.confirmButton = 'swal-gradient-warning';
      else if (icon === 'question') merged.confirmButton = 'swal-gradient-confirm';
    } else {
      if (isDeleteConfirm(opts) || dangerIcons.includes(icon)) {
        merged.confirmButton = themeClass.denyButton;
      } else if (brandIcons.includes(icon)) {
        merged.confirmButton = themeClass.confirmButton;
      }
    }
  }

  ['confirmButton', 'cancelButton', 'denyButton'].forEach((key) => {
    if (typeof merged[key] !== 'string' || merged[key].trim() === '') {
      merged[key] = themeClass[key];
    }
    if (merged[key] && merged[key].indexOf('min-w-[140px]') === -1) {
      merged[key] = merged[key].trim() + SWAL_BUTTON_SIZE;
    }
  });

  if (merged.popup && merged.popup.indexOf('swal2-theme-buttons') === -1) {
    merged.popup = (merged.popup.trim() + ' swal2-theme-buttons').trim();
  }
  if (merged.icon && merged.icon.indexOf('swal-icon-in') === -1) {
    merged.icon = (merged.icon.trim() + ' swal-icon-in').trim();
  }

  opts.customClass = merged;
  delete opts.confirmButtonColor;
  delete opts.cancelButtonColor;
  delete opts.denyButtonColor;
  return originalFire(opts);
};
window.Swal = SoftSwal;
window.swal = SoftSwal;
window.Swals = SoftSwal;

// ─── Cookie / Session utilities ─────────────────────────────────────────────
function pathParts() {
  return location.pathname.replace(/\/+$/, '').split('/').filter(Boolean);
}
function tenantFromPath() {
  const p = pathParts();
  return p[1] || 'admin';
}
function isBackend() {
  const p = pathParts();
  return p[0] === 'backend' && p.length >= 2;
}
function lastSegLower() {
  const p = pathParts();
  return (p[2] || '').toLowerCase(); // "/backend/{tenant}/{here}"
}

// Cookie name: admin vs others
const TOKEN_COOKIE = tenantFromPath() === 'admin' ? 'authToken-laravel-admin' : 'authToken-laravel';

// IMPORTANT: keep path consistent with server-set cookie
function cookieScopePath() {
  return `/backend/${tenantFromPath()}`; // e.g., /backend/admin
}

const SESSION_FLAG = '__browser_open_ts__';
const INACTIVITY_LIMIT_MS = 30 * 24 * 60 * 60 * 1000; // 30 days

function getCookie(name) {
  const match = document.cookie
    .split('; ')
    .find((row) => row.startsWith(name + '='))
    ?.split('=')[1];
  if (!match) return null;
  const val = decodeURIComponent(match);
  if (val === '' || val.toLowerCase() === 'null' || val.toLowerCase() === 'undefined') return null;
  return val;
}
function setCookieSliding(name, value, minutes = 60) {
  // aligned with server path
  const d = new Date(Date.now() + minutes * 60 * 1000);
  const path = cookieScopePath();
  document.cookie = `${name}=${encodeURIComponent(value)}; expires=${d.toUTCString()}; path=${path}; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''
    }`;
}
function deleteCookie(name, path = cookieScopePath()) {
  document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=${path}`;
}
function getAuthToken() {
  return getCookie(TOKEN_COOKIE);
}
function markBrowserOpen() {
  try {
    localStorage.setItem(SESSION_FLAG, String(Date.now()));
  } catch (_) { }
}
function wasBrowserClosedLong() {
  try {
    const last = Number(localStorage.getItem(SESSION_FLAG) || 0);
    return last > 0 && Date.now() - last > INACTIVITY_LIMIT_MS;
  } catch (_) {
    return false;
  }
}

// ─── Auth-like + protection helpers ─────────────────────────────────────────
const AUTHLIKE_ROUTES = new Set(['login', 'logout', 'sso_login']);
const WHITELIST = [
  '/backend/admin', // covers /backend/admin and subpaths (unprotected shell if you want)
];
function deleteAllCookiesForTenant() {
  const names = (document.cookie || '')
    .split(';')
    .map((c) => c.trim().split('=')[0])
    .filter(Boolean);

  const tenantPath = cookieScopePath(); // /backend/{tenant}
  const pathsToTry = [
    tenantPath,
    `/backend/${tenantFromPath()}`,
    '/backend',
    '/', // fallback
  ];

  for (const name of names) {
    for (const p of pathsToTry) {
      // try delete with/without Secure flag doesn’t matter for delete
      document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=${p}; SameSite=Lax`;
      document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=${p}; SameSite=Lax; Secure`;
    }
  }
}

function tenantNameSafe() {
  return window.tenant?.tenant_name || tenantFromPath() || '';
}

/**
 * localStorage を全部消さずに、必要なものだけ消す
 * - preserveKeys / preservePrefixes に一致するものは残す
 */
function clearStorageExcept({ preserveKeys = [], preservePrefixes = [], storage = window.localStorage } = {}) {
  try {
    const keys = [];
    for (let i = 0; i < storage.length; i++) {
      const k = storage.key(i);
      if (k) keys.push(k);
    }

    const shouldPreserve = (k) => preserveKeys.includes(k) || preservePrefixes.some((p) => k.startsWith(p));

    for (const k of keys) {
      if (!shouldPreserve(k)) storage.removeItem(k);
    }
  } catch (_) { }
}

function resetClientState({ keepSidebarCache = true } = {}) {
  const tn = tenantNameSafe();

  // ✅ 残したい localStorage キー
  const preserveKeys = [
    // your known flag (if you want to keep it too)
    SESSION_FLAG,

    // ✅ sidebar local cache keys (your watcher uses these)
    `sidebar:all_main_categories:${tn}`,
    `sidebar:main_categories_version:${tn}`,
  ];

  // ✅ もし sidebar 系が tenant prefix で増えるなら、prefix preserve も便利
  const preservePrefixes = keepSidebarCache
    ? [`sidebar:all_main_categories:${tn}`, `sidebar:main_categories_version:${tn}`]
    : [];

  // ❌ localStorage.clear() はやめる
  clearStorageExcept({
    preserveKeys,
    preservePrefixes,
    storage: window.localStorage,
  });

  // sessionStorage は「毎回消してOK」ならそのまま
  try {
    sessionStorage.clear();
  } catch (_) { }

  // remove specific flags only（必要なら）
  // try { localStorage.removeItem(SESSION_FLAG); } catch (_) {}

  // cookie cleanup（これは auth のために残してOK）
  try {
    deleteCookie(TOKEN_COOKIE);
  } catch (_) { }

  try {
    deleteAllCookiesForTenant();
  } catch (_) { }
}

function shouldResetOnThisRoute() {
  if (!isBackend()) return false;
  return isAnyLoginRoute(); // login/logout/sso_login
}

if (shouldResetOnThisRoute()) {
  resetClientState();
  // optional: ensure clean URL state if you want
  // const tenant = tenantFromPath();
  // location.replace(`/backend/${tenant}/login`);
}

function isProtectedRoute() {
  if (!isBackend()) return false;
  const last = lastSegLower();
  const path = location.pathname;
  if (WHITELIST.some((prefix) => path.startsWith(prefix))) return false;
  // Protected = /backend/*/* except auth-like
  return !AUTHLIKE_ROUTES.has(last) && pathParts().length >= 3;
}
function isAnyLoginRoute() {
  if (!isBackend() || pathParts().length < 3) return false;
  return AUTHLIKE_ROUTES.has(lastSegLower());
}

// ─── Navigation type detection (reload vs direct) ───────────────────────────
function navType() {
  let t = 'navigate';
  try {
    const nav = performance.getEntriesByType('navigation')[0];
    if (nav && nav.type) t = nav.type;
    else if (performance.navigation) {
      if (performance.navigation.type === 1) t = 'reload';
      else if (performance.navigation.type === 2) t = 'back_forward';
      else t = 'navigate';
    }
  } catch (_) { }
  return t;
}
function isReloadOrBFCache() {
  const t = navType();
  return t === 'reload' || t === 'back_forward';
}

// ─── Guard at bootstrap ─────────────────────────────────────────────────────
if (!isAnyLoginRoute() && getAuthToken() && wasBrowserClosedLong()) {
  // Drop scoped cookie only (we keep paths consistent everywhere)
  deleteCookie(TOKEN_COOKIE);
}
markBrowserOpen();

// Wait briefly at first boot to avoid 401s before cookie is visible to JS
(async function waitForTokenOnce() {
  if (isAnyLoginRoute()) return;
  for (let i = 0; i < 30; i++) {
    // up to ~300ms
    if (getAuthToken()) break;
    // eslint-disable-next-line no-await-in-loop
    await new Promise((r) => setTimeout(r, 10));
  }
})();

// On direct navigation to a protected route without a token → redirect
(function guardProtectedAtLoad() {
  if (isAnyLoginRoute()) return;
  if (!isProtectedRoute()) return;
  const token = getAuthToken();
  if (!token && !isReloadOrBFCache()) {
    const tenant = tenantFromPath();
    deleteCookie(TOKEN_COOKIE); // clear scoped cookie
    location.replace(`/backend/${tenant}/login`);
  }
})();

// 3) Sliding cookie renewal while user is active
let lastActivity = Date.now();
['click', 'mousemove', 'keydown', 'scroll', 'touchstart', 'visibilitychange'].forEach((evt) => {
  window.addEventListener(
    evt,
    () => {
      lastActivity = Date.now();
      markBrowserOpen();
    },
    { passive: true },
  );
});

setInterval(() => {
  const token = getAuthToken();
  if (!token) return;
  const activeRecently = Date.now() - lastActivity < 15_000; // 15s window
  if (activeRecently) {
    // 1 month sliding (≈30 days)
    setCookieSliding(TOKEN_COOKIE, token, 43_200);
    markBrowserOpen();
  }
}, 10_000);
// ─── Axios Defaults ─────────────────────────────────────────────────────────
axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
axios.defaults.withCredentials = true;

// Avoid double-install (in case this bundle loads twice)
if (!window.__axiosInterceptorsInstalled) {
  window.__axiosInterceptorsInstalled = true;

  // ------------------------------------------------------------
  // Session expire handler (UI + redirect) - do NOT block requests
  // ------------------------------------------------------------
  let sessionAlertShown = false;
  let sessionRedirecting = false;

  function triggerSessionExpired(message = window.langs('lang.label_182e67f3')) {
    if (sessionAlertShown || sessionRedirecting) return;
    sessionAlertShown = true;

    resetClientState();

    SoftSwal.fire({
      icon: 'error',
      title: window.langs('lang.error_title'),
      text: message,
      confirmButtonText: window.langs('lang.yes'),
      allowOutsideClick: false,
      allowEscapeKey: false,
    }).then(() => {
      if (!sessionRedirecting) {
        sessionRedirecting = true;
        const tenant = tenantFromPath();
        location.replace(`/backend/${tenant}/login`);
      }
    });
  }

  function parseAxiosUrl(config) {
    try {
      const raw = config?.url || '';
      const url = new URL(raw, location.origin);
      const p = url.pathname.split('/').filter(Boolean);
      const last = (p[2] || '').toLowerCase();
      return { p, last };
    } catch (_) {
      return { p: [], last: '' };
    }
  }

  function isAuthEndpointFromParts(p, last) {
    return (
      (p[0] === 'api' &&
        p[1] === 'backend' &&
        (AUTHLIKE_ROUTES.has(last) || (p[3] === 'auth' && p[4] === 'refresh'))) ||
      (p[0] === 'backend' && AUTHLIKE_ROUTES.has(last))
    );
  }

  // ------------------------------------------------------------
  // ✅ Single FAST request interceptor (no await)
  // ------------------------------------------------------------
  axios.interceptors.request.use(
    (config) => {
      const { p, last } = parseAxiosUrl(config);

      const isBackendApi = p[0] === 'api' && p[1] === 'backend';
      const isAuthEndpoint = isAuthEndpointFromParts(p, last);

      if (isBackendApi && !isAuthEndpoint) {
        const token = getAuthToken();

        if (!token) {
          triggerSessionExpired(window.langs('lang.label_2a98bdff'));

          // if caller already passed a signal, respect it
          if (!config.signal) {
            const controller = new AbortController();
            config.signal = controller.signal;
            controller.abort();
          }

          // Reject so axios stops immediately
          return Promise.reject(Object.assign(new Error('NO_AUTH_TOKEN'), { code: 'NO_AUTH_TOKEN' }));
        }

        config.headers = config.headers || {};
        config.headers.Authorization = `Bearer ${token}`;
      }

      return config;
    },
    (err) => Promise.reject(err),
  );

  // ------------------------------------------------------------
  // ✅ Response interceptor (Swal + redirect here)
  // ------------------------------------------------------------
  axios.interceptors.response.use(
    (res) => res,
    (error) => {
      const { response } = error || {};

      if (error?.code === 'ERR_CANCELED') return Promise.reject(error);

      if (response?.status === 401) {
        triggerSessionExpired(window.langs('lang.label_182e67f3'));
        return Promise.reject(error);
      }

      if (response?.status === 419) {
        if (!sessionRedirecting) {
          sessionRedirecting = true;
          resetClientState();
          const tenant = tenantFromPath();
          location.replace(`/backend/${tenant}/login`);
        }
        return Promise.reject(error);
      }

      if (response?.status === 403) {
        SoftSwal.fire({
          icon: 'error',
          title: window.langs('lang.error_title'),
          text: window.langs('lang.label_4ca27816'),
          confirmButtonText: window.langs('lang.yes'),
        });
        return Promise.reject(error);
      }

      return Promise.reject(error);
    },
  );
}

// ─── Toastr Global Options ──────────────────────────────────────────────────
const style = document.createElement('style');
style.textContent = `
  #toast-container { z-index: 999999; }
`;
toastr.options = {
  closeButton: true,
  newestOnTop: true,
  progressBar: true,
  preventDuplicates: true,
  positionClass: 'toast-top-right',
  timeOut: 3500,
  extendedTimeOut: 1500,
  showDuration: 200,
  hideDuration: 200,
  showMethod: 'fadeIn',
  hideMethod: 'fadeOut',
};
document.head.appendChild(style);

// ─── Tenant Notifications: Axios polling + toastr ──────────────────────────
// (function () {
//   const parts = pathParts();
//   if (parts[0] === 'api') return;
//   if (parts[0] !== 'backend') return;
//   // ✅ ADD: do not run notifications on admin base
//   if (parts[1] === 'admin') return;
//   if (!parts[1]) return;
//   if (isAnyLoginRoute()) return;
//   if (!getAuthToken()) return;

//   startNotifications();

//   function startNotifications() {
//     const TENANT = parts[1];
//     if (TENANT === 'admin') return;
//     const EVENT = `notify:update:${TENANT}`;

//     function emitUpdate(store, rawData = null) {
//       try {
//         window.dispatchEvent(
//           new CustomEvent(EVENT, {
//             detail: {
//               list: [...store.list],
//               ver: store.ver,
//               tenant: TENANT,
//               price_changed_products: rawData?.price_changed_products || [],
//             },
//           }),
//         );
//       } catch (_) { }
//     }

//     const base = `/api/backend/${TENANT}`;
//     const listURL = `${base}/notifications`;
//     const readURL = `${base}/notifications/read`;

//     const POLL_ACTIVE_MS = 10000;
//     const POLL_HIDDEN_MS = 30000;

//     const SEEN_KEY = `notif_seen_${TENANT}`;
//     const seen = new Set(JSON.parse(localStorage.getItem(SEEN_KEY) || '[]'));
//     window.addEventListener('storage', (e) => {
//       if (e.key !== SEEN_KEY) return;
//       try {
//         const arr = JSON.parse(e.newValue || '[]');
//         seen.clear?.();
//         arr.forEach((id) => seen.add(id));
//       } catch (_) { }
//     });

//     const store = { list: [], lastId: 0, ver: 0, pollHandle: null };

//     window.notify = window.notify || {};
//     window.notify.refresh = async function () {
//       return fetchNotifications();
//     };
//     window.notify.render = function (item) {
//       const title = item.title || window.langs('lang.notification');
//       const text = item.message || '';
//       const level = (item.type || 'info').toLowerCase();
//       if (item.read_at) return;

//       // mark as seen (your existing logic)
//       if (item.id && !seen.has(item.id)) {
//         seen.add(item.id);
//         localStorage.setItem(SEEN_KEY, JSON.stringify([...seen].slice(-2000)));
//       }

//       const link = getClickableLink(item);

//       // Clone options so we don't mutate global toastr.options
//       const opts = { ...toastr.options };

//       // Make it look/behave clickable only when link exists
//       if (link) {
//         // Ensure click doesn't instantly close before navigation (optional)
//         opts.timeOut = opts.timeOut ?? 8000;
//         opts.extendedTimeOut = opts.extendedTimeOut ?? 2000;

//         // This fires when the toast is clicked
//         opts.onclick = (e) => {
//           try {
//             // Optional: mark this notification read before navigating
//             if (item?.id) window.notify.markRead([item.id]);

//             openLink(link);
//           } catch (_) { }
//         };

//         // Add pointer cursor + underline on hover
//         opts.onShown = function () {
//           try {
//             const $t = this; // toastr sets "this" = toast element
//             $t.style.cursor = 'pointer';
//             $t.setAttribute('role', 'link');
//             $t.setAttribute('tabindex', '0');
//             $t.addEventListener('keydown', (ev) => {
//               if (ev.key === 'Enter' || ev.key === ' ') {
//                 ev.preventDefault();
//                 opts.onclick?.(ev);
//               }
//             });
//           } catch (_) { }
//         };
//       }

//       let toast;
//       switch (level) {
//         case 'success':
//           toast = toastr.success(text, title, opts);
//           break;
//         case 'warning':
//           toast = toastr.warning(text, title, opts);
//           break;
//         case 'error':
//         case 'danger':
//           toast = toastr.error(text, title, opts);
//           break;
//         default:
//           toast = toastr.info(text, title, opts);
//       }

//       // Extra safety: if toastr version ignores opts.onclick,
//       // attach click directly to the returned toast element.
//       if (link && toast && toast[0]) {
//         try {
//           toast[0].style.cursor = 'pointer';
//           toast[0].addEventListener('click', (e) => opts.onclick?.(e));
//         } catch (_) { }
//       }
//     };

//     window.notify.unreadCount = () => store.list.filter((x) => !x.read_at).length;
//     window.notify.unreadIds = () => store.list.filter((x) => !x.read_at && x.id).map((x) => x.id);

//     window.addEventListener('notify:panel:open', async () => {
//       try {
//         await fetchNotifications();
//         const ids = store.list.filter((x) => !x.read_at && x.id).map((x) => x.id);
//         if (ids.length) await window.notify.markRead(ids);
//       } catch (_) { }
//     });

//     function absorb(items, rawData = null) {
//       if (!Array.isArray(items) || !items.length) {
//         emitUpdate(store, rawData);
//         return;
//       }
//       const byId = new Map(store.list.map((x) => [x.id, x]));
//       for (const it of items) {
//         const prev = byId.get(it.id);
//         const isNew = !prev,
//           unread = !it.read_at;
//         if (isNew && unread && !seen.has(it.id)) {
//           try {
//             window.notify.render(it);
//           } catch (_) { }
//         }
//         byId.set(it.id, { ...(prev || {}), ...it });
//         if (it.id && it.id > store.lastId) store.lastId = it.id;
//       }
//       store.list = Array.from(byId.values())
//         .sort((a, b) => new Date(b.created_at) - new Date(a.created_at))
//         .slice(0, 100);
//       emitUpdate(store, rawData);
//     }

//     async function fetchNotifications() {
//       try {
//         const res = await window.axios.get(listURL);
//         const data = res.data || {};
//         store.ver = data.ver || 0;
//         absorb(data.data || [], data);
//       } catch (e) {
//         /* ignore */
//       }
//     }

//     window.notify.markRead = async function (ids = []) {
//       if (!ids.length) return;
//       try {
//         await window.axios.post(readURL, { ids });
//         const idSet = new Set(ids);
//         store.list = store.list.map((x) => (idSet.has(x.id) ? { ...x, read_at: new Date().toISOString() } : x));
//         localStorage.setItem(
//           SEEN_KEY,
//           JSON.stringify([...new Set([...JSON.parse(localStorage.getItem(SEEN_KEY) || '[]'), ...ids])].slice(-2000)),
//         );
//         emitUpdate(store);
//       } catch (_) { }
//     };

//     (async function boot() {
//       try {
//         await fetchNotifications();
//       } catch (_) { }
//       startPolling(document.hidden ? POLL_HIDDEN_MS : POLL_ACTIVE_MS);
//       document.addEventListener('visibilitychange', () => {
//         stopPolling();
//         startPolling(document.hidden ? POLL_HIDDEN_MS : POLL_ACTIVE_MS);
//       });
//       emitUpdate(store);
//     })();

//     function startPolling(ms) {
//       stopPolling();
//       store.pollHandle = setInterval(fetchNotifications, ms);
//     }
//     function stopPolling() {
//       if (store.pollHandle) {
//         clearInterval(store.pollHandle);
//         store.pollHandle = null;
//       }
//     }
//     function getClickableLink(item) {
//       const link = item?.meta?.link;
//       const type = (item?.meta?.type || '').toLowerCase();
//       if (type !== 'clickable') return null;
//       if (!link) return null;

//       // If you want to restrict to same-origin only, uncomment:
//       // try {
//       //   const u = new URL(link, window.location.origin);
//       //   if (u.origin !== window.location.origin) return null;
//       //   return u.href;
//       // } catch (_) { return null; }

//       // Allow absolute or relative
//       try {
//         return new URL(link, window.location.origin).href;
//       } catch (_) {
//         return null;
//       }
//     }

//     function openLink(link) {
//       try {
//         // Same tab (recommended for internal admin screens)
//         window.location.assign(link);

//         // Or new tab:
//         // window.open(link, '_blank', 'noopener,noreferrer');
//       } catch (_) { }
//     }
//   }
// })();

// ─── Public helpers ─────────────────────────────────────────────────────────
window.logout = function (redirect = true) {
  const tenant = tenantFromPath();
  deleteCookie(TOKEN_COOKIE); // scoped delete
  if (redirect) location.replace(`/backend/${tenant}/login`);
};

// ─── Optional Echo bootstrap (dynamic import) ───────────────────────────────
if (window.shouldEnableEcho) {
  import('../echo').then(() => console.log('Echo initialized')).catch((e) => console.warn('Echo failed to init:', e));
}

// ─── Currency Formatting ───────────────────────────────────────────────────
window.fmtCurrency = function (num, includeSymbol = false) {
  if (typeof num !== 'number' || Number.isNaN(num)) {
    if (typeof num === 'string' && !isNaN(parseFloat(num))) {
      num = parseFloat(num);
    } else {
      return '';
    }
  }
  const hasDecimals = !Number.isInteger(num);
  const options = {
    minimumFractionDigits: hasDecimals ? 2 : 0,
    maximumFractionDigits: 2,
  };
  if (includeSymbol) {
    options.style = 'currency';
    options.currency = 'JPY';
  }
  return new Intl.NumberFormat('ja-JP', options).format(num);
};
window.formatYen = (num) => window.fmtCurrency(num, true);
window.formatNumber = (num) => window.fmtCurrency(num, false);
