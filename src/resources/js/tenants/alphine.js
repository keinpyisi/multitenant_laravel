import Alpine from 'alpinejs';
import multiSelectDropdown from './components/dropdown.js';
import focus from '@alpinejs/focus';
import collapse from '@alpinejs/collapse';
import adminUsers from '../admins/users/index.js';
import AdminTenantsPage from '../admins/index.js';
import AdminTenantUsers from '../admins/show.js';
import AdmincreateTenantForm from '../admins/create';
import AdminMaintenance from '../admins/maitenance/index.js';
import AdminLogsPage from '../admins/logs.js';
import FileManagerPage from '../admins/file_manager.js';
import HealthGraphs from '../admins/health_graphs.js';
import chartComponent from './home/chart.js';
// ─── Global Assignments ─────────────────────────────────────────────────────
window.Alpine = Alpine;
// ─── Alpine.js Setup ────────────────────────────────────────────────────────
//Client Side Alphine

//Admin Side Alphine
Alpine.data('adminUsers', adminUsers);
Alpine.data('AdminTenantsPage', AdminTenantsPage);
Alpine.data('AdminTenantUsers', AdminTenantUsers);
Alpine.data('AdmincreateTenantForm', AdmincreateTenantForm);
Alpine.data('AdminMaintenance', AdminMaintenance);
Alpine.data('AdminLogsPage', AdminLogsPage);
Alpine.data('FileManagerPage', FileManagerPage);
Alpine.data('HealthGraphs', HealthGraphs);
//Settings
Alpine.data('chartComponent', chartComponent);
Alpine.data('multiSelectDropdown', multiSelectDropdown);
// ─── Alpine Store ───────────────────────────────────────────────────────────
// This store can be used to manage global state across your application.
// For example, you can use it to manage the sidebar state.
// You can access it in your components using `Alpine.store('app')`.
Alpine.store('global', {
  get_table(obj, path, fallback = '') {
    return (
      path.split('.').reduce((acc, key) => {
        if (acc && typeof acc === 'object') {
          return acc[key.replace(/\[(\d+)\]/, '$1')];
        }
        return undefined;
      }, obj) ?? fallback
    );
  },
});
Alpine.store('app', {
  sidebarExpanded: false,
});
Alpine.store('loading', {
  active: false,
  message: '',
  progress: 0,
  showProgress: false,
});
/** Used by order list page so download list modal and button share the same state (avoids scope issues). */
Alpine.store('downloadListOpen', false);
Alpine.plugin(focus);
document.addEventListener('alpine:init', () => {
  const orig = Alpine.evaluateLater;
  Alpine.evaluateLater = (el, expression) => {
    // Log everything to spot malformed expressions
    console.debug('[Alpine expr]', expression, el);

    let runner;
    try {
      runner = orig(el, expression);
    } catch (e) {
      console.error('[Alpine compile error]', expression, el, e);
      throw e;
    }

    return (scope, ...args) => {
      try {
        return runner(scope, ...args);
      } catch (e) {
        console.error('[Alpine runtime error]', expression, el, e);
        throw e;
      }
    };
  };
  Alpine.store('sidebar', {
    expanded: localStorage.getItem('sidebar-expanded') === 'true',
    toggle() {
      this.expanded = !this.expanded;
      localStorage.setItem('sidebar-expanded', this.expanded);
    },
  });
});
Alpine.plugin(collapse);
Alpine.start();
//console.log('Alpine', Alpine.version);
