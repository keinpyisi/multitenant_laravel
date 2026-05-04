/* globals axios, Swal, Chart */
import '../tenants/app'; // your global boot (Axios, Swal, Alpine plugins, etc.)
// ----- Tabs -----
function tenantTabs() {
  return {
    tabs: [
      { key: 'details', label: '詳細', hash: '#details' },
      { key: 'usage', label: '使用状況', hash: '#usage' },
      { key: 'users', label: 'ユーザー設定', hash: '#users' },
      { key: 'auth', label: '認証情報', hash: '#auth' },
      { key: 'logs', label: 'ログ', hash: '#logs' },
      { key: 'files', label: 'ファイル', hash: '#files' },
    ],
    active: 0,
    init() {
      const idx = this.hashToIndex(location.hash);
      this.active = idx ?? 0;
      window.addEventListener('hashchange', () => {
        const i = this.hashToIndex(location.hash);
        if (i !== null) this.active = i;
      });
    },
    hashToIndex(h) {
      if (!h) return 0;
      const i = this.tabs.findIndex((t) => t.hash === h);
      return i >= 0 ? i : 0;
    },
    index(key) {
      return this.tabs.findIndex((t) => t.key === key);
    },
    go(i) {
      this.active = i;
      history.replaceState(null, '', this.tabs[i].hash);
      const panel = document.getElementById('panel-' + this.tabs[i].key);
      panel?.setAttribute('tabindex', '-1');
      panel?.focus({ preventScroll: true });
      if (this.tabs[i].key === 'logs') {
        panel?.__x?.$data?.logs?.refreshFiles?.(); // Alpine reference if available
      }
      if (this.tabs[i].key === 'files') {
        panel?.__x?.$data?.refreshFiles?.();
      }
    },
    focusPrev() {
      this.go((this.active - 1 + this.tabs.length) % this.tabs.length);
    },
    focusNext() {
      this.go((this.active + 1) % this.tabs.length);
    },
  };
}

function usageDonut(raw) {
  return {
    percent: null,
    chart: null,
    _onDarkMode: null,

    normalize(v) {
      if (v == null) return null;
      if (typeof v === 'number') return Math.max(0, Math.min(100, v));
      if (typeof v === 'string') {
        // handles "88.41%" or "88.41"
        const m = v.match(/([\d.]+)/);
        if (!m) return null;
        const num = parseFloat(m[1]);
        if (Number.isNaN(num)) return null;
        return Math.max(0, Math.min(100, num));
      }
      return null;
    },

    destroy() {
      if (this._onDarkMode) {
        document.removeEventListener('darkMode', this._onDarkMode);
        this._onDarkMode = null;
      }
      if (this.chart) {
        this.chart.destroy();
        this.chart = null;
      }
    },

    render() {
      this.percent = this.normalize(raw);
      const holder = this.$refs.holder;
      if (!holder) return;

      this.destroy();
      holder.innerHTML = '';

      const pct = Number(this.percent); // after normalize(...)
      if (pct == null) {
        const empty = document.createElement('div');
        empty.className = 'text-gray-400 text-sm flex items-center justify-center h-full';
        empty.textContent = 'グラフ表示エリア';
        holder.appendChild(empty);
        return;
      }

      const isDark = document.documentElement.classList.contains('dark');
      const usedColor = '#10B981'; // emerald-500
      const freeColor = '#E5E7EB'; // gray-200

      const usedPct = Number(pct); // capture in closure for tooltip

      const options = {
        theme: { mode: isDark ? 'dark' : 'light' },
        chart: {
          type: 'donut',
          height: 224,
          foreColor: isDark ? '#CBD5E1' : '#334155',
          toolbar: { show: false },
        },
        series: [Number(usedPct), Number(100 - usedPct)],
        labels: ['使用', '空き'],
        tooltip: {
          theme: isDark ? 'dark' : 'light',
          y: {
            formatter: function (_val, opts) {
              // If Apex doesn't give us series data, derive from our input.
              const idx = typeof opts?.seriesIndex === 'number' ? opts.seriesIndex : 0;
              const p = idx === 0 ? usedPct : 100 - usedPct;
              return `${p.toFixed(1)}%`;
            },
          },
        },
        colors: [usedColor, freeColor],
        dataLabels: {
          enabled: true,
          formatter: (_, opts) => {
            // const w = opts?.w;
            // console.log('tooltip dbg', {
            //   idx: opts?.seriesIndex,
            //   live: opts?.series,
            //   globals: w?.globals?.series,
            //   config: w?.config?.series,
            // });
            const idx = typeof opts?.seriesIndex === 'number' ? opts.seriesIndex : 0;
            const p = idx === 0 ? usedPct : 100 - usedPct;
            return `${p.toFixed(1)}%`;
          },
          style: { fontSize: '12px' },
        },
        plotOptions: {
          pie: { donut: { size: '60%' } },
        },
        legend: { position: 'bottom' },

        stroke: { width: 0 },
      };

      const instance = new window.ApexCharts(holder, options);
      // prevent Alpine from proxying the chart (circular structure)
      this.chart = window.Alpine?.raw ? Alpine.raw(instance) : instance;

      this.chart.render();

      this._onDarkMode = (e) => {
        const dark = e?.detail?.mode === 'on';
        this.chart?.updateOptions(
          {
            theme: { mode: dark ? 'dark' : 'light' },
            chart: { foreColor: dark ? '#CBD5E1' : '#334155' },
            tooltip: { theme: dark ? 'dark' : 'light' },
          },
          false,
          true,
        );
      };
      document.addEventListener('darkMode', this._onDarkMode);
    },

    update(newRaw) {
      raw = newRaw;
      this.render();
    },
  };
}

function buildUrl(path, params = {}) {
  const u = new URL(path, window.location.origin);
  Object.entries(params || {}).forEach(([k, v]) => {
    if (v === undefined || v === null || v === '') return;
    u.searchParams.set(k, String(v));
  });
  return u.pathname + u.search;
}

async function fetchJson(url, options = {}) {
  const res = await window.authFetch(url, {
    ...options,
    headers: {
      Accept: 'application/json',
      ...(options.headers || {}),
    },
  });

  if (!res.ok) {
    const text = await res.text().catch(() => '');
    const err = new Error(`HTTP ${res.status}`);
    err.status = res.status;
    err.body = text;
    throw err;
  }

  return res.json();
}

// ----- Users page Alpine store (axios + Swal) -----
export default function AdminTenantUsers(tenantDomain) {
  return {
    tenant: tenantDomain || null,
    users: [],
    loading: false,

    currentPage: 1,
    lastPage: 1,
    total: 0,

    query: '',
    selected: new Set(),
    resettingAcl: false,

    init() {
      this.fetch(1);
    },

    get pageItems() {
      return this.users;
    },

    rangeLabel() {
      if (!this.total) return '0 items';
      const perPage = this.users.length || 10;
      const start = (this.currentPage - 1) * perPage + 1;
      const end = Math.min(this.currentPage * perPage, this.total);
      return `${start}–${end} / ${this.total} items`;
    },

    async fetch(page = 1) {
      if (!this.tenant) return;
      this.loading = true;

      try {
        const url = buildUrl('/api/backend/admin/tenent_user', {
          page,
          tenant: this.tenant,
          data: this.query?.trim() ? this.query.trim() : '',
        });

        const data = await fetchJson(url);
        const p = data?.data;

        this.users = Array.isArray(p?.data)
          ? p.data.map((u) => ({
              id: u.id,
              login_id: u.login_id,
              user_name: u.user_name,
              updated_at: u.updated_at,
              edited_by: u?.updated_by?.user_name ?? '',
            }))
          : [];

        this.currentPage = Number(p?.current_page ?? 1);
        this.lastPage = Number(p?.last_page ?? 1);
        this.total = Number(p?.total ?? this.users.length);

        this.$nextTick?.(() => this.updateSelectAll());
      } catch (e) {
        console.error(e);
        window.Swal.fire('Error', 'There was an issue with your request.', 'error');
      } finally {
        this.loading = false;
      }
    },

    _timer: null,
    onSearch() {
      clearTimeout(this._timer);
      this._timer = setTimeout(() => this.fetch(1), 300);
    },

    go(n) {
      const target = Math.min(Math.max(1, n), this.lastPage || 1);
      if (target !== this.currentPage) this.fetch(target);
    },

    toggle(id, ev) {
      ev?.target?.checked ? this.selected.add(id) : this.selected.delete(id);
      this.updateSelectAll();
    },

    toggleAll(ev) {
      const checked = !!ev.target.checked;
      this.pageItems.forEach((r) => {
        if (checked) this.selected.add(r.id);
        else this.selected.delete(r.id);
      });
      this.updateSelectAll();
    },

    updateSelectAll() {
      const ids = this.pageItems.map((r) => r.id);
      const checkedCount = ids.filter((id) => this.selected.has(id)).length;
      const el = this.$refs?.selectAll;
      if (!el) return;

      if (checkedCount === 0) {
        el.indeterminate = false;
        el.checked = false;
      } else if (checkedCount === ids.length && ids.length > 0) {
        el.indeterminate = false;
        el.checked = true;
      } else {
        el.indeterminate = true;
        el.checked = false;
      }
    },

    async openEdit(userId) {
      try {
        const detailUrl = buildUrl(`/api/backend/admin/tenent_users/${userId}`, {
          tenant: this.tenant,
        });
        const data = await fetchJson(detailUrl);
        const u = data?.data || {};

        const { value: form } = await window.Swal.fire({
          icon: 'question',
          title: 'Edit user',
          html: `
            <div class="mb-4 text-left">
              <label class="block text-sm font-medium text-gray-700 mb-1">Login ID</label>
              <input id="swal-loginId" class="swal2-input w-64" value="${u?.login_id ?? ''}">
            </div>
            <div class="mb-4 text-left">
              <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
              <input id="swal-password" type="password" class="swal2-input w-64" placeholder="Only if changing">
              <p class="mt-1 text-xs text-gray-500">Recommended: 12+ characters.</p>
            </div>
            <div class="mb-4 text-left">
              <label class="block text-sm font-medium text-gray-700 mb-1">User Name</label>
              <input id="swal-userName" class="swal2-input w-64" value="${u?.user_name ?? ''}">
            </div>
          `,
          showCancelButton: true,
          confirmButtonText: 'はい',
          cancelButtonText: 'キャンセル',
          focusConfirm: false,
          preConfirm: () => {
            const loginId = document.getElementById('swal-loginId').value.trim();
            const password = document.getElementById('swal-password').value;
            const userName = document.getElementById('swal-userName').value.trim();

            const errs = [];
            if (!loginId) errs.push('Login ID is required.');
            if (!userName) errs.push('User name is required.');
            if (loginId && !/^[A-Za-z0-9._@-]+$/.test(loginId))
              errs.push('Login ID may only include A-Z a-z 0-9 . _ - @');
            if (password && password.length < 12) errs.push('Password should be at least 12 characters.');

            if (errs.length) {
              window.Swal.showValidationMessage(errs.join('<br>'));
              return false;
            }
            return { loginId, password, userName };
          },
        });

        if (!form) return;

        const payload = {
          login_id: form.loginId,
          user_name: form.userName,
          tenant: this.tenant,
          _method: 'PUT',
        };
        if (form.password) payload.password = form.password;

        const resp = await fetchJson(`/api/backend/admin/tenent_users/${userId}/update`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });

        if (resp?.type === 'error') {
          const list = (resp?.data || []).join('<br>');
          await window.Swal.fire({ icon: 'error', html: list || 'Update failed.' });
          return;
        }

        await window.Swal.fire({ icon: 'success', title: 'Success', text: 'Updated.' });
        this.fetch(this.currentPage);
      } catch (e) {
        console.error(e);
        window.Swal.fire('Error', 'There was an issue with your request.', 'error');
      }
    },

    async addUser() {
      const { value: form } = await window.Swal.fire({
        icon: 'question',
        title: 'Create user',
        html: `
          <div class="mb-3 text-left">
            <label class="block text-sm font-medium text-gray-700 mb-1">Login ID</label>
            <input id="swal-loginId" class="swal2-input w-64" />
          </div>
          <div class="mb-3 text-left">
            <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
            <input id="swal-password" type="password" class="swal2-input w-64" />
          </div>
          <div class="mb-3 text-left">
            <label class="block text-sm font-medium text-gray-700 mb-1">User Name</label>
            <input id="swal-userName" class="swal2-input w-64" />
          </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'はい',
        cancelButtonText: 'キャンセル',
        focusConfirm: false,
        preConfirm: () => {
          const login_id = document.getElementById('swal-loginId').value.trim();
          const password = document.getElementById('swal-password').value.trim();
          const user_name = document.getElementById('swal-userName').value.trim();

          const errs = [];
          if (!login_id) errs.push('Login ID is required.');
          if (!password) errs.push('Password is required.');
          if (!user_name) errs.push('User name is required.');
          if (login_id && !/^[A-Za-z0-9._@-]+$/.test(login_id))
            errs.push('Login ID may only include A-Z a-z 0-9 . _ - @');
          if (password && password.length < 12) errs.push('Password should be at least 12 characters.');

          if (errs.length) {
            window.Swal.showValidationMessage(errs.join('<br>'));
            return false;
          }
          return { login_id, password, user_name };
        },
      });

      if (!form) return;

      try {
        const resp = await fetchJson('/api/backend/admin/tenent_users', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ ...form, tenant: this.tenant }),
        });

        if (resp?.type === 'error') {
          const list = (resp?.data || []).join('<br>');
          await window.Swal.fire({ icon: 'error', html: list || 'Create failed.' });
          return;
        }

        await window.Swal.fire({ icon: 'success', title: 'Success', text: 'Created.' });
        this.fetch(1);
      } catch (e) {
        console.error(e);
        window.Swal.fire('Error', 'There was an issue with your request.', 'error');
      }
    },

    async bulkDelete() {
      if (this.selected.size === 0) {
        window.Swal.fire({ icon: 'warning', title: 'Please select items' });
        return;
      }

      const res = await window.Swal.fire({
        icon: 'warning',
        title: 'Delete selected users?',
        showCancelButton: true,
        confirmButtonText: 'Delete',
        cancelButtonText: 'キャンセル',
      });
      if (!res?.isConfirmed) return;

      try {
        const ids = Array.from(this.selected);
        const resp = await fetchJson('/api/backend/admin/tenent_users', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ ids, _method: 'DELETE', tenant: this.tenant }),
        });

        if (resp?.type === 'error') {
          const list = (resp?.data || []).join('<br>');
          await window.Swal.fire({ icon: 'error', html: list || 'Delete failed.' });
          return;
        }

        await window.Swal.fire({ icon: 'success', title: 'Success', text: 'Deleted.' });
        this.selected.clear();
        this.fetch(this.currentPage);
      } catch (e) {
        console.error(e);
        window.Swal.fire('Error', 'There was an issue with your request.', 'error');
      }
    },

    confirmBasicReset() {
      window.Swal.fire({
        title: 'Confirm',
        text: 'Reset Basic Auth?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes',
        cancelButtonText: 'No',
      }).then((res) => {
        if (res?.isConfirmed) this.$refs?.resetForm?.submit();
      });
    },

    async resetAcl() {
      if (!this.tenant) {
        window.Swal.fire({ icon: 'error', title: 'Tenant is not specified' });
        return;
      }

      const res = await window.Swal.fire({
        icon: 'warning',
        title: 'Reset roles/permissions?',
        html: 'This will reset roles and permissions for this tenant.<br><b>This cannot be undone.</b>',
        showCancelButton: true,
        confirmButtonText: 'Run',
        cancelButtonText: 'キャンセル',
      });
      if (!res?.isConfirmed) return;

      this.resettingAcl = true;

      try {
        window.Swal.fire({
          title: 'Resetting permissions…',
          html: '<div class="swal-key-spin" aria-label="processing"><i class="fa fa-key"></i></div>',
          allowOutsideClick: false,
          showConfirmButton: false,
        });

        const url = '/api/backend/admin/roles-permissions/reset';
        const payload = { tenant: this.tenant };

        const resp = await fetchJson(url, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });

        const ok = resp?.type !== 'error';
        if (!ok) {
          const msg = resp?.message || 'Reset failed.';
          await window.Swal.fire({ icon: 'error', title: 'Error', html: msg });
          return;
        }

        await window.Swal.fire({
          icon: 'success',
          title: 'Done',
          text: resp?.message || 'Roles/permissions were reset.',
        });

        this.selected.clear?.();
        await this.fetch(this.currentPage);
      } catch (e) {
        console.error(e);
        await window.Swal.fire('Error', 'There was an issue with your request.', 'error');
      } finally {
        this.resettingAcl = false;
        try {
          window.Swal.close();
        } catch {}
      }
    },
  };
}

// 2) ログビューワ Alpine ストア
function logsViewer(tenantDomain) {
  return {
    tenant: tenantDomain || null,

    files: [],
    filteredFiles: [],
    filesLoading: false,
    fileQuery: '',

    current: null,
    lines: [],
    rendered: '',
    loading: false,
    grep: '',
    page: 1,
    perPage: 300,
    total: 0,
    pages: 1,

    tailing: false,
    _tailTimer: null,
    _tailMs: 2500,

    init() {
      this.refreshFiles();
    },

    _nextTick(cb) {
      if (window.Alpine && typeof Alpine.nextTick === 'function') Alpine.nextTick(cb);
      else if (typeof queueMicrotask === 'function') queueMicrotask(cb);
      else setTimeout(cb, 0);
    },

    async refreshFiles() {
      if (!this.tenant) return;
      this.filesLoading = true;
      try {
        const url = buildUrl('/api/backend/admin/logs', { tenant: this.tenant });
        const data = await fetchJson(url);
        this.files = Array.isArray(data?.data) ? data.data : [];
        this.applyFileFilter();
        if (!this.current && this.files.length) this.openFile(this.files[0]);
      } catch (e) {
        console.error(e);
        window.Swal.fire('Error', 'Failed to load log files.', 'error');
      } finally {
        this.filesLoading = false;
      }
    },

    applyFileFilter() {
      const q = (this.fileQuery || '').toLowerCase().trim();
      this.filteredFiles = !q ? this.files : this.files.filter((f) => (f.name || '').toLowerCase().includes(q));
    },

    _fileSearchTimer: null,
    onFileSearch() {
      clearTimeout(this._fileSearchTimer);
      this._fileSearchTimer = setTimeout(() => this.applyFileFilter(), 250);
    },

    async openFile(file) {
      this.current = typeof file === 'string' ? { name: file } : file;
      this.page = 1;
      await this.fetchContent();
      this._nextTick(() => {
        const v = this.$refs?.viewer;
        if (v) v.scrollTop = v.scrollHeight;
      });
    },

    async reloadPage(p = 1) {
      this.page = Math.max(1, Number(p || 1));
      await this.fetchContent();
    },

    rangeLabel() {
      if (!this.total) return '0 lines';
      const start = (this.page - 1) * this.perPage + 1;
      const end = Math.min(this.page * this.perPage, this.total);
      return `${start}–${end} / ${this.total} lines`;
    },

    async go(n) {
      const target = Math.min(Math.max(1, n), this.pages || 1);
      if (target !== this.page) await this.reloadPage(target);
    },

    async fetchContent() {
      if (!this.current?.name) return;
      this.loading = true;

      try {
        const base = `/api/backend/admin/logs/${encodeURIComponent(this.current.name)}`;
        const url = buildUrl(base, {
          tenant: this.tenant,
          page: this.page,
          per_page: this.perPage,
          grep: this.grep || '',
        });

        const data = await fetchJson(url);
        const p = data?.data || {};

        this.lines = Array.isArray(p.lines) ? p.lines : [];
        this.total = Number(p.total ?? this.lines.length);
        this.pages = Math.max(1, Math.ceil(this.total / this.perPage));

        const rx = this._buildRegex(this.grep);
        const startIndex = (this.page - 1) * this.perPage + 1;

        this.rendered = this.lines
          .map((line, i) => {
            const ln = (startIndex + i).toString().padStart(6, ' ');
            const safe = this._escape(line);
            const body = rx ? safe.replace(rx, '<mark class="bg-yellow-600/40">$&</mark>') : safe;
            return `<span class="text-slate-500">${ln}</span>  ${body}`;
          })
          .join('\n');
      } catch (e) {
        console.error(e);
        window.Swal.fire('Error', 'Failed to load log content.', 'error');
      } finally {
        this.loading = false;
      }
    },

    applyGrep() {
      this.reloadPage(1);
    },

    toggleTail() {
      if (this._tailTimer) {
        clearInterval(this._tailTimer);
        this._tailTimer = null;
      }
      if (this.tailing) {
        this._tailTimer = setInterval(async () => {
          if (this.page !== this.pages) this.page = this.pages;
          await this.fetchContent();
          this._nextTick(() => {
            const v = this.$refs?.viewer;
            if (v) v.scrollTop = v.scrollHeight;
          });
        }, this._tailMs);
      }
    },

    async download() {
      if (!this.current?.name) return;

      try {
        const base = `/api/backend/admin/logs/${encodeURIComponent(this.current.name)}/download`;
        const url = buildUrl(base, { tenant: this.tenant });

        const res = await window.authFetch(url, { method: 'GET' });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);

        const blob = await res.blob();

        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = this.current.name;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
      } catch (e) {
        console.error(e);
        window.Swal.fire('Error', 'Download failed.', 'error');
      }
    },

    _escape(s) {
      return String(s).replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
    },

    _buildRegex(pattern) {
      const q = (pattern || '').trim();
      if (!q) return null;
      try {
        if (q.startsWith('/') && q.lastIndexOf('/') > 0) {
          const last = q.lastIndexOf('/');
          return new RegExp(q.slice(1, last), q.slice(last + 1));
        }
        return new RegExp(q, 'i');
      } catch {
        return null;
      }
    },
  };
}

// expose to window for Alpine
window.tenantTabs = tenantTabs;
window.usageDonut = usageDonut;
window.AdminTenantUsers = AdminTenantUsers;
window.logsViewer = logsViewer;
