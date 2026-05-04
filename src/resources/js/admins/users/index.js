import '../../tenants/app';
// resources/js/users/index.js

export default function adminUsers() {
  return {
    // ======== STATE ========
    all: [],
    loading: true,
    query: '',
    selected: new Set(),
    page: 1,
    lastPage: 1,
    total: 0,
    perPage: 10,

    t: window.Lang || {},
    auth: window.auth || {},

    // ------------------------------------------------------------
    // ✅ authFetch wrappers (JSON / FormData)
    // ------------------------------------------------------------
    async _fetchJson(url, options = {}) {
      const res = await window.authFetch(url, {
        method: options.method || 'GET',
        headers: {
          Accept: 'application/json',
          ...(options.headers || {}),
        },
        body: options.body,
      });

      const ct = (res.headers.get('content-type') || '').toLowerCase();
      const json = ct.includes('application/json') ? await res.json().catch(() => ({})) : {};

      if (!res.ok) {
        const msg = json?.message || json?.error || `HTTP_${res.status}`;
        throw Object.assign(new Error(msg), { status: res.status, json });
      }
      return json;
    },

    async _fetchForm(url, formData, options = {}) {
      const res = await window.authFetch(url, {
        method: options.method || 'POST',
        headers: {
          Accept: 'application/json',
          ...(options.headers || {}),
        },
        body: formData,
      });

      const ct = (res.headers.get('content-type') || '').toLowerCase();
      const json = ct.includes('application/json') ? await res.json().catch(() => ({})) : {};

      if (!res.ok) {
        const msg = json?.message || json?.error || `HTTP_${res.status}`;
        throw Object.assign(new Error(msg), { status: res.status, json });
      }
      return json;
    },

    async _postJson(url, payload = {}) {
      return this._fetchJson(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
    },

    // ======== LIFECYCLE ========
    init() {
      this.fetch();
    },

    // ======== COMPUTED ========
    get pages() {
      return this.lastPage || 1;
    },
    get pageItems() {
      return this.all;
    },
    rangeLabel() {
      if (this.total === 0) return '0 件';
      const start = (this.page - 1) * this.perPage + 1;
      const end = Math.min(this.page * this.perPage, this.total);
      return `${start}–${end} / ${this.total} 件`;
    },

    // ======== FETCH ========
    async fetch(toPage = this.page) {
      this.loading = true;
      try {
        const params = new URLSearchParams();
        params.set('page', toPage);
        if (this.query?.trim()) params.set('data', this.query.trim());

        if (window.Swal?.fire) {
          window.Swal.fire({
            title: this.t.loading || 'Loading…',
            allowOutsideClick: false,
            showConfirmButton: false,
            didOpen: () => window.Swal.showLoading(),
          });
        }

        // ✅ axios -> _fetchJson
        // ✅ axios -> _fetchJson
        const json = await this._fetchJson(`/api/backend/admin/user?${params.toString()}`);

        // ---- normalize pagination payload (supports multiple shapes) ----
        // shape A: { status, data: { current_page, data: [...] } }
        // shape B: { data: { data: { current_page, data: [...] } } } (your old expectation)
        const p =
          json?.data?.current_page != null ? json.data : json?.data?.data?.current_page != null ? json.data.data : null;

        const rows = Array.isArray(p?.data) ? p.data : [];

        this.all = rows.map((u) => ({
          id: u.id,
          login_id: u.login_id,
          user_name: u.user_name,
          updated_at: u.updated_at,
          edited_by: u?.updated_by?.user_name ?? null,
        }));

        this.page = Number(p?.current_page ?? 1);
        this.lastPage = Number(p?.last_page ?? 1);
        this.total = Number(p?.total ?? this.all.length);
        this.perPage = Number(p?.per_page ?? this.perPage);

        this.refreshChecks();
      } catch (e) {
        console.error(e);
        try {
          window.Swal?.fire('Error!', 'There was an issue with your request.', 'error');
        } catch (_) {}
      } finally {
        this.loading = false;
        try {
          window.Swal?.close();
        } catch (_) {}
      }
    },

    // ======== SEARCH（DEBOUNCE） ========
    _timer: null,
    onSearch() {
      clearTimeout(this._timer);
      this._timer = setTimeout(() => {
        this.page = 1;
        this.fetch(1);
      }, 250);
    },

    // ======== PAGINATION ========
    go(n) {
      const target = Math.min(Math.max(1, n), this.pages);
      if (target !== this.page) this.fetch(target);
    },

    // ======== SELECTION ========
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
    refreshChecks() {
      this.updateSelectAll();
    },
    updateSelectAll() {
      const ids = this.pageItems.map((r) => r.id);
      const checkedCount = ids.filter((id) => this.selected.has(id)).length;
      const el = this.$refs.selectAll;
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

    // ======== CRUD ========
    async bulkDelete() {
      if (this.selected.size === 0) return;
      const ids = Array.from(this.selected);

      const res = await (window.Swal?.fire
        ? window.Swal.fire({
            icon: 'warning',
            title: this.t.delete_question2 || '削除しますか？',
            html: `選択された <b>${ids.length}</b> 件を削除します。元に戻せません。`,
            showCancelButton: true,
            confirmButtonText: this.t.yes_delete || '削除',
            cancelButtonText: this.t.no || 'キャンセル',
          })
        : Promise.resolve({ isConfirmed: confirm(`選択された ${ids.length} 件を削除します。よろしいですか？`) }));

      if (!res?.isConfirmed) return;

      try {
        // ✅ axios -> _postJson (JSON送信)
        const payload = { ids, _method: 'DELETE' };
        const json = await this._postJson('/api/backend/admin/users', payload);

        if (json?.type === 'error') {
          const list = (json?.data || []).join('<br>');
          window.Swal?.fire({ icon: 'error', html: list || '削除に失敗しました' });
          return;
        }

        this.selected.clear();
        const nextPage = Math.min(this.page, this.lastPage);
        await this.fetch(nextPage);

        try {
          window.toastr?.success(this.t.success2?.replace?.(':attribute', this.t.delete) || '削除しました');
        } catch (_) {}
      } catch (e) {
        console.error(e);
        window.Swal?.fire('Error!', 'There was an issue with your request.', 'error');
      }
    },

    // 追加ダイアログ
    async openCreateModal() {
      const langs = this.t;

      const { value: formValues } = await window.Swal.fire({
        icon: 'question',
        title: (langs.ask_create || ':data を作成').replace(':data', 'ユーザー'),
        html: `
          <div class="mb-3 text-left">
            <label class="block text-sm font-medium text-gray-700 mb-1">${langs.login_id || 'Login ID'}</label>
            <input id="swal-loginId" type="text" class="swal2-input w-64" />
          </div>
          <div class="mb-3 text-left">
            <label class="block text-sm font-medium text-gray-700 mb-1">${langs.password || 'Password'}</label>
            <input id="swal-password" type="password" class="swal2-input w-64" />
          </div>
          <div class="mb-3 text-left">
            <label class="block text-sm font-medium text-gray-700 mb-1">${langs.user_name || 'User Name'}</label>
            <input id="swal-userName" type="text" class="swal2-input w-64" />
          </div>
        `,
        focusConfirm: false,
        showCancelButton: true,
        confirmButtonText: langs.yes || 'OK',
        cancelButtonText: langs.no || 'キャンセル',
        preConfirm: () => {
          const loginId = document.getElementById('swal-loginId').value.trim();
          const password = document.getElementById('swal-password').value.trim();
          const userName = document.getElementById('swal-userName').value.trim();

          const err = [];
          if (!loginId) err.push((langs.no_input || ':data は必須です').replace(':data', langs.login_id || 'Login ID'));
          if (!password)
            err.push((langs.no_input || ':data は必須です').replace(':data', langs.password || 'Password'));
          if (!userName)
            err.push((langs.no_input || ':data は必須です').replace(':data', langs.user_name || 'User Name'));

          if (err.length) {
            window.Swal.showValidationMessage(err.join('<br>'));
            return false;
          }
          return { loginId, password, userName };
        },
      });

      if (!formValues) return;

      try {
        // ✅ axios -> _postJson
        const payload = {
          login_id: formValues.loginId,
          password: formValues.password,
          user_name: formValues.userName,
          created_user_id: this.auth?.id,
          updated_user_id: this.auth?.id,
        };

        const json = await this._postJson('/api/backend/admin/users', payload);

        if (json?.type === 'error') {
          const list = (json?.data || []).join('<br>');
          window.Swal?.fire({ icon: 'error', html: list || '作成に失敗しました' });
          return;
        }

        await window.Swal.fire({
          icon: 'success',
          title: langs.success_title || 'Success',
          text: (langs.success || ':attribute に成功').replace(':attribute', langs.account || 'アカウント'),
        });

        this.fetch(1);
      } catch (e) {
        console.error(e);
        window.Swal?.fire('Error!', 'There was an issue with your request.', 'error');
      }
    },

    // 編集ダイアログ
    async openEditModal(userId) {
      const langs = this.t;
      try {
        // ✅ axios.get -> _fetchJson
        const json = await this._fetchJson(`/api/backend/admin/users/${userId}`);
        const u = json?.data;

        const { value: formValues } = await window.Swal.fire({
          icon: 'question',
          title: (langs.ask_create || ':data を作成').replace(':data', 'ユーザー'),
          html: `
            <div class="mb-3 text-left">
              <label class="block text-sm font-medium text-gray-700 mb-1">${langs.login_id || 'Login ID'}</label>
              <input id="swal-loginId" type="text" class="swal2-input w-64" value="${u?.login_id ?? ''}" />
            </div>
            <div class="mb-3 text-left">
              <label class="block text-sm font-medium text-gray-700 mb-1">${langs.password || 'Password'}</label>
              <input id="swal-password" type="password" class="swal2-input w-64" placeholder="${langs.password || 'Password'}" />
            </div>
            <div class="mb-3 text-left">
              <label class="block text-sm font-medium text-gray-700 mb-1">${langs.user_name || 'User Name'}</label>
              <input id="swal-userName" type="text" class="swal2-input w-64" value="${u?.user_name ?? ''}" />
            </div>
          `,
          focusConfirm: false,
          showCancelButton: true,
          confirmButtonText: langs.yes || 'OK',
          cancelButtonText: langs.no || 'キャンセル',
          preConfirm: () => {
            const loginId = document.getElementById('swal-loginId').value.trim();
            const password = document.getElementById('swal-password').value.trim();
            const userName = document.getElementById('swal-userName').value.trim();

            const err = [];
            if (!loginId)
              err.push((langs.no_input || ':data は必須です').replace(':data', langs.login_id || 'Login ID'));
            if (!password)
              err.push((langs.no_input || ':data は必須です').replace(':data', langs.password || 'Password'));
            if (!userName)
              err.push((langs.no_input || ':data は必須です').replace(':data', langs.user_name || 'User Name'));

            if (err.length) {
              window.Swal.showValidationMessage(err.join('<br>'));
              return false;
            }
            return { loginId, password, userName };
          },
        });

        if (!formValues) return;

        // ✅ axios.post -> _postJson
        const payload = {
          login_id: formValues.loginId,
          password: formValues.password,
          user_name: formValues.userName,
          updated_user_id: this.auth?.id,
          _method: 'PUT',
        };

        const json2 = await this._postJson(`/api/backend/admin/users/${userId}/update`, payload);

        if (json2?.type === 'error') {
          const list = (json2?.data || []).join('<br>');
          window.Swal?.fire({ icon: 'error', html: list || '更新に失敗しました' });
          return;
        }

        await window.Swal.fire({
          icon: 'success',
          title: langs.success_title || 'Success',
          text: (langs.success || ':attribute に成功').replace(':attribute', langs.account || 'アカウント'),
        });

        this.fetch(this.page);
      } catch (e) {
        console.error(e);
        window.Swal?.fire('Error!', 'There was an issue with your request.', 'error');
      }
    },
  };
}

window.adminUsers = adminUsers;
