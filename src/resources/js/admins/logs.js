// Admin Logs page component (Alpine v3+)
// Requires axios to be globally available (window.axios)
import '../tenants/app'; // your global boot (Axios, Swal, Alpine plugins, etc.)
// Admin Logs page component (Alpine v3+)
// NO axios. Uses window.authFetch (fetch wrapper)

export default function AdminLogsPage(options = {}) {
  return {
    endpoints: {
      list: options.list || '/api/backend/admin/system/logs',
      read: options.read || ((file) => `/api/backend/admin/system/logs/${encodeURIComponent(file)}`),
      download: options.download || ((file) => `/api/backend/admin/system/logs/${encodeURIComponent(file)}/download`),
    },

    filesLoading: false,
    files: [],
    fileQuery: '',
    get filteredFiles() {
      const q = this.fileQuery.trim().toLowerCase();
      if (!q) return this.files;
      return this.files.filter((f) => (f.name || '').toLowerCase().includes(q));
    },

    current: null,
    loading: false,
    lines: [],
    total: 0,
    page: 1,
    pages: 1,
    perPage: 200,
    grep: '',
    tailing: false,
    _tailTimer: null,

    init(opts) {
      if (opts && typeof opts === 'object') this.endpoints = { ...this.endpoints, ...opts };
      this.refreshFiles();
    },

    _buildUrl(baseUrl, params = {}) {
      const u = new URL(baseUrl, window.location.origin);
      for (const [k, v] of Object.entries(params)) {
        if (v === undefined || v === null || v === '') continue;
        u.searchParams.set(k, String(v));
      }
      return u.pathname + u.search;
    },

    async _fetchJson(url, options = {}) {
      const res = await window.authFetch(url, {
        ...options,
        headers: { Accept: 'application/json', ...(options.headers || {}) },
      });

      if (!res.ok) {
        const text = await res.text().catch(() => '');
        const err = new Error(`HTTP ${res.status}`);
        err.status = res.status;
        err.body = text;
        throw err;
      }
      return res.json();
    },

    async refreshFiles() {
      this.filesLoading = true;
      try {
        const data = await this._fetchJson(this.endpoints.list);
        this.files = (data?.files || []).sort((a, b) => (b.mtime || 0) - (a.mtime || 0));
      } catch (e) {
        console.error('Failed to load files', e);
        this.files = [];
      } finally {
        this.filesLoading = false;
      }
    },

    openFile(file) {
      this.current = file;
      this.page = 1;
      this.pages = 1;
      this.grep = '';
      this.stopTail();
      this.tailing = false;
      this.reloadPage(1);
    },

    async reloadPage(p = 1) {
      if (!this.current) return;
      this.loading = true;
      this.page = p;

      try {
        const base = this.endpoints.read(this.current.name);
        const url = this._buildUrl(base, {
          page: this.page,
          per_page: this.perPage,
          grep: this.grep || '',
        });

        const data = await this._fetchJson(url);

        this.lines = data?.lines || [];
        this.total = data?.total ?? 0;
        this.page = data?.page ?? this.page;
        this.pages = data?.pages ?? 1;

        if (this.tailing) {
          this.$nextTick(() => {
            const v = this.$refs.viewer;
            if (v) v.scrollTop = v.scrollHeight;
          });
        }
      } catch (e) {
        console.error('Failed to load lines', e);
        this.lines = [];
        this.total = 0;
        this.page = 1;
        this.pages = 1;
      } finally {
        this.loading = false;
      }
    },

    go(p) {
      if (!this.current) return;
      const n = Math.max(1, Math.min(this.pages || 1, p));
      if (n !== this.page) this.reloadPage(n);
    },

    applyGrep() {
      this.stopTail();
      this.tailing = false;
      this.reloadPage(1);
    },

    toggleTail() {
      if (!this.current) return (this.tailing = false);
      this.tailing = !this.tailing;
      if (this.tailing) this.startTail();
      else this.stopTail();
    },

    startTail() {
      this.stopTail();
      this.reloadPage(this.pages || 1);
      this._tailTimer = setInterval(() => this.reloadPage(this.pages || 1), 3000);
    },

    stopTail() {
      if (this._tailTimer) {
        clearInterval(this._tailTimer);
        this._tailTimer = null;
      }
    },

    async download() {
      if (!this.current) return;

      const base = this.endpoints.download(this.current.name);
      const url = this._buildUrl(base, { grep: this.grep || '' });

      try {
        const res = await window.authFetch(url, { method: 'GET' });
        if (!res.ok) throw new Error(`Download failed: HTTP ${res.status}`);

        const blob = await res.blob();
        const cd = res.headers.get('content-disposition') || '';

        const fallback = this.grep
          ? this.current.name.replace(/(\.log(\.\d+)?(\.txt)?(\.gz)?)$/i, '') + '.filtered.log'
          : this.current.name;

        const filename = this._parseDownloadFilename(cd, fallback);

        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 2000);
      } catch (e) {
        console.error('Download failed', e);
      }
    },

    _parseDownloadFilename(cd, fallback) {
      try {
        const star = /filename\*\s*=\s*([^']*)'[^']*'([^;]+)/i.exec(cd);
        if (star?.[2]) return decodeURIComponent(star[2]);

        const plain = /filename\s*=\s*"([^"]+)"/i.exec(cd) || /filename\s*=\s*([^;]+)/i.exec(cd);
        if (plain?.[1]) return decodeURIComponent(plain[1].trim());
      } catch (_) {}
      return fallback || 'download.log';
    },

    rangeLabel() {
      if (!this.current || this.total === 0) return '0 件';
      const start = (this.page - 1) * this.perPage + 1;
      const end = Math.min(this.page * this.perPage, this.total);
      return `${start.toLocaleString()}–${end.toLocaleString()} / ${this.total.toLocaleString()} 行`;
    },

    get rendered() {
      if (!this.lines?.length) return '';
      const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
      const base = (this.page - 1) * this.perPage;
      return this.lines
        .map((ln, i) => {
          const no = (base + i + 1).toString().padStart(6, ' ');
          return `<span class="text-gray-500 select-none">${no}│</span> ${esc(ln)}`;
        })
        .join('\n');
    },
  };
}
window.AdminLogsPage = AdminLogsPage;
