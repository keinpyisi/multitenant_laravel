// resources/js/your-path/file_manager_page.js
import '../tenants/app'; // your global boot (Axios, Swal, Alpine plugins, etc.)

function ltrim(s, ch) {
  while (s.startsWith(ch)) s = s.slice(1);
  return s;
}
// --- authFetch helpers (replaces axios) ---
const toQuery = (params = {}) => {
  const usp = new URLSearchParams();
  Object.entries(params).forEach(([k, v]) => {
    if (v == null) return;
    if (Array.isArray(v)) v.forEach((x) => usp.append(k, x));
    else usp.set(k, String(v));
  });
  const s = usp.toString();
  return s ? `?${s}` : '';
};

const authJson = async (url, { method = 'GET', headers = {}, body } = {}) => {
  const res = await window.authFetch(url, {
    method,
    headers: { Accept: 'application/json', ...headers },
    body,
  });

  // axios throws on non-2xx; we mimic that
  if (!res.ok) {
    const text = await res.text().catch(() => '');
    throw new Error(`HTTP ${res.status} ${res.statusText} - ${text}`);
  }
  return res.json();
};

const authText = async (url, { method = 'GET', headers = {}, body } = {}) => {
  const res = await window.authFetch(url, {
    method,
    headers: { ...headers },
    body,
  });
  if (!res.ok) {
    const text = await res.text().catch(() => '');
    throw new Error(`HTTP ${res.status} ${res.statusText} - ${text}`);
  }
  return res.text();
};

const authBlob = async (url, { method = 'GET', headers = {}, body } = {}) => {
  const res = await window.authFetch(url, {
    method,
    headers,
    body,
  });
  if (!res.ok) {
    const text = await res.text().catch(() => '');
    throw new Error(`HTTP ${res.status} ${res.statusText} - ${text}`);
  }
  return res.blob();
};

export default function FileManagerPage(options = {}) {
  // Keep helper INSIDE so it can read `options`
  const withRoot = (url) => {
    const r = options?.root;
    // append only when truthy & not "undefined"/"null"
    if (!r || r === 'undefined' || r === 'null') return url;
    return `${url}${url.includes('?') ? '&' : '?'}root=${encodeURIComponent(r)}`;
  };

  return {
    // ---- Config / endpoints ----
    endpoints: {
      // Browse / preview (builders return strings)
      list: (dir = '') => withRoot(`/api/backend/admin/filemanager?dir=${encodeURIComponent(dir)}`),
      raw: (path) => withRoot(`/api/backend/admin/filemanager/raw?path=${encodeURIComponent(path)}`),
      download: (path) => withRoot(`/api/backend/admin/filemanager/download?path=${encodeURIComponent(path)}`),
      readText: (path) => withRoot(`/api/backend/admin/filemanager/read?path=${encodeURIComponent(path)}`),
      excel: (path) => withRoot(`/api/backend/admin/filemanager/excel?path=${encodeURIComponent(path)}`),

      // Write actions (root goes in body/FormData)
      mkdir: '/api/backend/admin/filemanager/mkdir',
      upload: '/api/backend/admin/filemanager/upload',
      rename: '/api/backend/admin/filemanager/rename',
      move: '/api/backend/admin/filemanager/move',
      delete: '/api/backend/admin/filemanager/delete',
    },

    // ---- State: file list / filters / sort ----
    filesLoading: false,
    files: [],
    fileQuery: '',
    sort: { key: 'name', dir: 'asc' }, // key: name|size|mtime ; dir: asc|desc

    // ---- Navigation state ----
    currentDir: '', // relative dir ('' = root)
    get breadcrumbs() {
      const parts = this.currentDir ? this.currentDir.split('/') : [];
      const crumbs = [{ name: 'root', path: '' }];
      let acc = '';
      for (const p of parts) {
        acc = acc ? `${acc}/${p}` : p;
        crumbs.push({ name: p, path: acc });
      }
      return crumbs;
    },

    // ---- Derived list ----
    get sortedAndFiltered() {
      const q = this.fileQuery.trim().toLowerCase();
      let list = !q ? this.files : this.files.filter((f) => f.name.toLowerCase().includes(q));

      const k = this.sort.key;
      const d = this.sort.dir === 'asc' ? 1 : -1;
      list = [...list].sort((a, b) => {
        let va = a[k],
          vb = b[k];
        if (k === 'name') {
          va = (va || '').toString().toLowerCase();
          vb = (vb || '').toString().toLowerCase();
        } else if (k === 'mtime' || k === 'size') {
          va = Number(va || 0);
          vb = Number(vb || 0);
        }
        if (va < vb) return -1 * d;
        if (va > vb) return 1 * d;
        return 0;
      });
      return list;
    },

    // ---- Current & preview ----
    current: null,
    preview: {
      loading: false,
      kind: 'none', // 'none' | 'image' | 'pdf' | 'text' | 'excel'
      url: '',
      text: '',
      blobUrl: '',
      sheets: [],
      activeSheet: 0,
    },
    revokeBlobUrl() {
      if (this.preview.blobUrl) {
        URL.revokeObjectURL(this.preview.blobUrl);
        this.preview.blobUrl = '';
      }
    },

    // ---- Lifecycle ----
    init() {
      this.refreshFiles();
    },

    // ---- Actions ----
    async refreshFiles() {
      this.filesLoading = true;
      try {
        const url = this.endpoints.list(this.currentDir); // <-- MUST CALL BUILDER
        const data = await authJson(url);
        const rows = Array.isArray(data?.data) ? data.data : Array.isArray(data) ? data : [];

        this.files = rows.map((r) => ({
          ...r,
          size_human: this.humanSize(r.size),
          mtime_human: this.humanTime(r.mtime),
        }));

        // Reset preview to full shape to avoid Alpine undefined reads
        this.current = null;
        this.preview = {
          loading: false,
          kind: 'none',
          url: '',
          text: '',
          blobUrl: '',
          sheets: [],
          activeSheet: 0,
        };
      } finally {
        this.filesLoading = false;
      }
    },

    // List UI helpers
    onFileSearch() {
      /* no-op */
    },
    applySort() {
      /* recomputed via getter */
    },
    toggleSortDir() {
      this.sort.dir = this.sort.dir === 'asc' ? 'desc' : 'asc';
    },

    fileIcon(f) {
      const mime = (f?.mime || '').toLowerCase();
      const name = f?.name || '';
      const ext = name.includes('.') ? name.split('.').pop().toLowerCase() : '';

      // --- Folders ---
      if (f?.is_dir) return 'fa-folder text-amber-400';

      // --- Media ---
      if (mime.startsWith('image/')) return 'fa-file-image text-blue-400';
      if (mime.startsWith('video/')) return 'fa-file-video text-purple-500';
      if (mime.startsWith('audio/')) return 'fa-file-audio text-indigo-500';

      // --- PDF ---
      if (mime === 'application/pdf' || ext === 'pdf') return 'fa-file-pdf text-red-500';

      // --- Office (Word / Excel / PowerPoint / ODF) ---
      if (
        mime === 'application/msword' ||
        mime === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' ||
        mime === 'application/vnd.oasis.opendocument.text' ||
        ['doc', 'docx', 'odt'].includes(ext)
      )
        return 'fa-file-word text-blue-600';

      if (
        mime === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' ||
        mime === 'application/vnd.ms-excel' ||
        mime === 'application/vnd.oasis.opendocument.spreadsheet' ||
        mime.includes('spreadsheet') ||
        mime === 'text/csv' ||
        ['xls', 'xlsx', 'ods', 'csv'].includes(ext)
      )
        return 'fa-file-excel text-emerald-600';

      if (
        mime === 'application/vnd.ms-powerpoint' ||
        mime === 'application/vnd.openxmlformats-officedocument.presentationml.presentation' ||
        mime === 'application/vnd.oasis.opendocument.presentation' ||
        ['ppt', 'pptx', 'odp'].includes(ext)
      )
        return 'fa-file-powerpoint text-orange-600';

      // --- Archives ---
      if (
        [
          'application/zip',
          'application/x-zip-compressed',
          'application/x-tar',
          'application/gzip',
          'application/x-7z-compressed',
          'application/x-rar-compressed',
        ].includes(mime) ||
        ['zip', 'tar', 'gz', 'tgz', 'rar', '7z'].includes(ext)
      )
        return 'fa-file-archive text-yellow-600';

      // --- Design / Creative ---
      if (mime === 'image/vnd.adobe.photoshop' || ['psd'].includes(ext)) return 'fa-file-image text-pink-500';
      if (mime === 'application/postscript' || ['ai', 'eps'].includes(ext)) return 'fa-pen-nib text-orange-500';
      if (mime === 'application/x-indesign' || ['indd'].includes(ext)) return 'fa-book-open text-purple-600';

      // --- Fonts ---
      if (
        ['font/ttf', 'font/otf', 'font/woff', 'font/woff2', 'application/vnd.ms-fontobject'].includes(mime) ||
        ['ttf', 'otf', 'woff', 'woff2', 'eot'].includes(ext)
      )
        return 'fa-font text-gray-600';

      // --- Dev files (color-coded) ---
      // JSON (use reliable icon; some sets lack fa-brackets-curly)
      if (mime === 'application/json' || mime.endsWith('+json') || ext === 'json') return 'fa-file-code text-green-600';

      // JS / TS
      if (ext === 'js' || mime === 'application/javascript' || mime === 'text/javascript')
        return 'fa-file-code text-yellow-500';
      if (ext === 'ts' || mime === 'application/typescript') return 'fa-file-code text-blue-600';

      // PHP
      if (ext === 'php' || mime === 'text/x-php') return 'fa-file-code text-indigo-600';

      // HTML / CSS
      if (ext === 'html' || ext === 'htm' || mime.includes('html')) return 'fa-file-code text-orange-600';
      if (ext === 'css' || mime === 'text/css') return 'fa-file-code text-sky-600';

      // YAML / TOML / INI
      if (ext === 'yml' || ext === 'yaml' || mime.includes('yaml')) return 'fa-file-code text-cyan-600';
      if (ext === 'toml') return 'fa-file-code text-cyan-700';
      if (ext === 'ini' || ext === 'conf') return 'fa-file-code text-cyan-500';

      // Markdown / Logs
      if (ext === 'md' || mime === 'text/markdown') return 'fa-file-lines text-slate-500';
      if (ext === 'log') return 'fa-file-lines text-slate-600';

      // SQL / Shell / XML
      if (ext === 'sql') return 'fa-file-code text-teal-600';
      if (ext === 'sh' || ext === 'bash' || ext === 'zsh') return 'fa-file-code text-gray-700';
      if (ext === 'xml' || mime.includes('xml')) return 'fa-file-code text-fuchsia-600';

      // --- Generic Text ---
      if (mime.startsWith('text/')) return 'fa-file-lines text-gray-400';

      // --- Default fallback ---
      return 'fa-file text-gray-400';
    },

    // Navigation
    goTo(dir) {
      this.currentDir = dir || '';
      this.refreshFiles();
    },
    upOne() {
      if (!this.currentDir) return;
      const parts = this.currentDir.split('/');
      parts.pop();
      this.goTo(parts.join('/'));
    },
    openItem(f) {
      f.is_dir ? this.goTo(ltrim(`${this.currentDir}/${f.name}`, '/')) : this.openFile(f);
    },

    // Write actions
    async actionMkdir() {
      const name = prompt('フォルダ名:');
      if (!name) return;

      const payload = { dir: this.currentDir, name };
      if (options?.root && options.root !== 'undefined' && options.root !== 'null') {
        payload.root = options.root;
      }

      await authJson(this.endpoints.mkdir, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });

      await this.refreshFiles();
    },

    async actionUpload(ev) {
      const file = ev.target.files?.[0];
      if (!file) return;

      const fd = new FormData();
      fd.append('dir', this.currentDir);
      fd.append('file', file);
      if (options?.root && options.root !== 'undefined' && options.root !== 'null') {
        fd.append('root', options.root);
      }

      await authJson(this.endpoints.upload, {
        method: 'POST',
        body: fd, // browser sets multipart boundary automatically
      });

      ev.target.value = '';
      await this.refreshFiles();
    },

    async actionRename(item) {
      const name = prompt('新しい名前:', item.name);
      if (!name || name === item.name) return;

      const rel = ltrim(`${this.currentDir}/${item.name}`, '/');
      const payload = { path: rel, name };
      if (options?.root && options.root !== 'undefined' && options.root !== 'null') {
        payload.root = options.root;
      }

      await authJson(this.endpoints.rename, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });

      await this.refreshFiles();
    },

    async actionMove(item) {
      const dest = prompt('移動先ディレクトリ (相対):', this.currentDir);
      if (dest == null) return;

      const payload = {
        from: ltrim(`${this.currentDir}/${item.name}`, '/'),
        to: ltrim(`${dest}/${item.name}`, '/'),
      };
      if (options?.root && options.root !== 'undefined' && options.root !== 'null') {
        payload.root = options.root;
      }

      await authJson(this.endpoints.move, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });

      await this.refreshFiles();
    },

    async actionDelete(item) {
      if (!confirm(`削除しますか？ ${item.name}`)) return;

      const rel = ltrim(`${this.currentDir}/${item.name}`, '/');
      const payload = { path: rel };
      if (options?.root && options.root !== 'undefined' && options.root !== 'null') {
        payload.root = options.root;
      }

      await authJson(this.endpoints.delete, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });

      await this.refreshFiles();
    },

    // Preview
    async openFile(f) {
      this.revokeBlobUrl(); // revoke previous blob URL before switching
      this.current = f;
      await this.loadPreview();
    },

    async loadPreview() {
      this.preview.loading = true;
      this.preview.kind = 'none';
      this.revokeBlobUrl();
      this.preview.url = '';
      this.preview.text = '';
      this.preview.sheets = [];
      this.preview.activeSheet = 0;

      if (!this.current) {
        this.preview.loading = false;
        return;
      }

      const mime = (this.current.mime || '').toLowerCase();

      try {
        const isExcelMime = [
          'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
          'application/vnd.ms-excel',
          'application/vnd.oasis.opendocument.spreadsheet',
        ].includes(mime);

        if (isExcelMime) {
          this.preview.kind = 'excel';
          const data = await authJson(this.endpoints.excel(this.current.path));
          this.preview.sheets = Array.isArray(data?.sheets) ? data.sheets : [];

          this.preview.activeSheet = 0;

          if (!this.preview.sheets.length) {
            this.preview.kind = 'none';
          }
          return;
        }

        if (mime.startsWith('image/') || mime === 'application/pdf') {
          const blob = await authBlob(this.endpoints.raw(this.current.path), {
            headers: { Accept: mime },
          });
          const blobUrl = URL.createObjectURL(blob);

          this.preview.kind = mime.startsWith('image/') ? 'image' : 'pdf';
          this.preview.url = blobUrl;
          this.preview.blobUrl = blobUrl;
          return;
        }

        if (mime.startsWith('text/') || mime === 'application/json' || mime.endsWith('+json')) {
          this.preview.kind = 'text';
          const data = await authJson(this.endpoints.readText(this.current.path));
          this.preview.text = data?.text ?? '';

          return;
        }

        this.preview.kind = 'none';
      } catch (e) {
        console.error(e);
        this.preview.kind = 'none';
        this.preview.sheets = [];
        this.preview.activeSheet = 0;
      } finally {
        this.preview.loading = false;
      }
    },

    download() {
      if (!this.current) return;
      const url = this.endpoints.download(this.current.path);
      window.open(url, '_self');
    },

    openRaw() {
      if (!this.current) return;
      const url = this.preview.blobUrl || this.endpoints.raw(this.current.path);
      window.open(url, '_blank');
    },

    // ---- Utils ----
    humanSize(bytes) {
      const n = Number(bytes || 0);
      if (n < 1024) return `${n} B`;
      const units = ['KB', 'MB', 'GB', 'TB'];
      let i = -1,
        v = n;
      do {
        v /= 1024;
        i++;
      } while (v >= 1024 && i < units.length - 1);
      return `${v.toFixed(v >= 100 ? 0 : v >= 10 ? 1 : 2)} ${units[i]}`;
    },

    humanTime(ts) {
      const ms = ts > 1e12 ? ts : ts * 1000; // supports seconds or ms
      const d = new Date(ms);
      if (isNaN(d.getTime())) return '-';
      const y = d.getFullYear();
      const m = `${d.getMonth() + 1}`.padStart(2, '0');
      const day = `${d.getDate()}`.padStart(2, '0');
      const hh = `${d.getHours()}`.padStart(2, '0');
      const mm = `${d.getMinutes()}`.padStart(2, '0');
      return `${y}-${m}-${day} ${hh}:${mm}`;
    },

    // ---- Excel helpers ----
    getActiveSheet() {
      const s = this.preview.sheets;
      if (!Array.isArray(s)) return null;
      const sheet = s[this.preview.activeSheet];
      return sheet && Array.isArray(sheet.rows) ? sheet : null;
    },
    getHeaderRow() {
      const sh = this.getActiveSheet();
      return sh ? sh.rows[0] || [] : [];
    },
    getRows() {
      const sh = this.getActiveSheet();
      return sh ? sh.rows : [];
    },
    colName(colIdx) {
      // Convert 0-based index -> Excel column name (A, B, ..., Z, AA, AB, ...)
      let n = colIdx + 1,
        s = '';
      while (n > 0) {
        const m = (n - 1) % 26;
        s = String.fromCharCode(65 + m) + s;
        n = Math.floor((n - 1) / 26);
      }
      return s;
    },
  };
}

window.FileManagerPage = FileManagerPage;
