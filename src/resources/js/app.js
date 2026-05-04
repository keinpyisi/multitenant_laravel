// 1) Bootstrap first (axios, Echo gating, globals)
import './bootstrap';

// 2) Vendor globals
import jQuery from 'jquery';
window.jQuery = window.$ = jQuery;

import Swal from './utils/sweetalert2';
import flatpickr from 'flatpickr';
import { Japanese } from 'flatpickr/dist/l10n/ja.js';

// 3) SweetAlert2 defaults (Note: window.Swal is further specialized in bootstrap.js)
const SoftSwal = Swal.mixin({
  showClass: { popup: 'swal-soft-in', backdrop: 'swal-backdrop-in', icon: 'swal-icon-in' },
  hideClass: { popup: 'swal-soft-out', backdrop: 'swal-backdrop-out', icon: 'swal-icon-out' },
  customClass: { container: 'z-[100000]', popup: 'z-[100001]', backdrop: 'z-[100000]' },
  allowEscapeKey: false,
  allowOutsideClick: false,
  returnFocus: false,
});
// window.Swal = SoftSwal; // Removed: bootstrap.js handles the specialized global override

// 5) ApexCharts & TaxCalculator (globally available)
import ApexCharts from 'apexcharts';

window.ApexCharts = ApexCharts;

// 7) DOM ready behaviors
document.addEventListener('DOMContentLoaded', () => {
  // Light switcher
  const lightSwitches = document.querySelectorAll('.light-switch');
  if (lightSwitches.length > 0) {
    lightSwitches.forEach((lightSwitch, i) => {
      if (localStorage.getItem('dark-mode') === 'true') lightSwitch.checked = true;
      lightSwitch.addEventListener('change', () => {
        const { checked } = lightSwitch;
        lightSwitches.forEach((el, n) => {
          if (n !== i) el.checked = checked;
        });
        document.documentElement.classList.add('[&_*]:!transition-none');
        if (checked) {
          document.documentElement.classList.add('dark');
          document.querySelector('html').style.colorScheme = 'dark';
          localStorage.setItem('dark-mode', true);
          document.dispatchEvent(new CustomEvent('darkMode', { detail: { mode: 'on' } }));
        } else {
          document.documentElement.classList.remove('dark');
          document.querySelector('html').style.colorScheme = 'light';
          localStorage.setItem('dark-mode', false);
          document.dispatchEvent(new CustomEvent('darkMode', { detail: { mode: 'off' } }));
        }
        setTimeout(() => document.documentElement.classList.remove('[&_*]:!transition-none'), 1);
      });
    });
  }

  // Flatpickr locale follows header language (Laravel.lang when set, e.g. tenant Back)
  const fpLocale = window.Laravel?.lang === 'ja' ? Japanese : undefined;
  const fpDateFormat = window.Laravel?.lang === 'ja' ? 'Y年n月j日' : 'M j, Y';
  flatpickr('.datepicker', {
    mode: 'range',
    static: true,
    monthSelectorType: 'static',
    locale: fpLocale,
    dateFormat: fpDateFormat,
    defaultDate: [new Date().setDate(new Date().getDate() - 6), new Date()],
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

  // Flash messages
  if (window?.Laravel?.success) {
    window.Swal.fire({ icon: 'success', title: window.Laravel.success.title, text: window.Laravel.success.text });
    console.log(window.Laravel.success);
  }
  if (window?.Laravel?.error) {
    window.Swal.fire({ icon: 'error', title: window.Laravel.error.title, text: window.Laravel.error.text });
    console.log(window.Laravel.error);
  }
});

/**
 * Shared theme options (light/dark aware)
 */
function apexTheme(isDark) {
  return {
    theme: { mode: isDark ? 'dark' : 'light' },
    chart: {
      foreColor: isDark ? '#CBD5E1' : '#334155',
      toolbar: { show: false },
      animations: { enabled: true },
    },
    grid: { strokeDashArray: 4 },
    dataLabels: { enabled: false },
    stroke: { width: 3, curve: 'smooth' },
    tooltip: { theme: isDark ? 'dark' : 'light' },
    legend: { show: true },
  };
}

/**
 * Make/Update a Line chart
 * @param {HTMLElement|string} el - element or selector
 * @param {Array} series - [{ name: 'Orders', data: [..] }, ...]
 * @param {Array} categories - x-axis categories
 * @param {Object} extra - extra Apex options
 * @returns {ApexCharts}
 */
function renderLineChart(el, series, categories = [], extra = {}) {
  const isDark = document.documentElement.classList.contains('dark');
  const base = apexTheme(isDark);
  const options = {
    ...base,
    chart: { ...base.chart, type: 'line', height: 320 },
    series,
    xaxis: { categories },
    ...extra,
  };
  const node = typeof el === 'string' ? document.querySelector(el) : el;
  const chart = new ApexCharts(node, options);
  chart.render();
  return chart;
}

/**
 * Make/Update a Donut chart
 */
function renderDonutChart(el, labels = [], series = [], extra = {}) {
  const isDark = document.documentElement.classList.contains('dark');
  const base = apexTheme(isDark);
  const options = {
    ...base,
    chart: { ...base.chart, type: 'donut', height: 300 },
    labels,
    series,
    plotOptions: {
      pie: { donut: { size: '60%' } },
    },
    ...extra,
  };
  const node = typeof el === 'string' ? document.querySelector(el) : el;
  const chart = new ApexCharts(node, options);
  chart.render();
  return chart;
}

// Optional: expose helpers if you want to call from other modules
window.renderLineChart = renderLineChart;
window.renderDonutChart = renderDonutChart;
// IMPORTANT: Do NOT import './echo' here directly.
// Echo is conditionally loaded inside bootstrap.js based on a flag.
