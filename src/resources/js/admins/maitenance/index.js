// resources/js/admin/maintenance.js
import '../../tenants/app';

/* globals Swal, flatpickr */

export default function AdminMaintenance(opts = {}) {
  return {
    // ---- state ----
    langs: window.Lang || {},
    loading: false,

    // list state
    items: [],
    currentPage: 1,
    totalPages: 1,
    totalUsers: 0,

    // form state
    mode: opts.initialMode || 'off', // 'on' | 'scheduled' | 'off'

    // ------------------------------------------------------------
    // ✅ authFetch helpers (JSON + FormData)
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
      const isJson = ct.includes('application/json');
      const json = isJson ? await res.json().catch(() => ({})) : null;

      if (!res.ok) {
        const msg = json?.message || json?.error || `HTTP_${res.status}`;
        throw Object.assign(new Error(msg), { status: res.status, json });
      }
      return json ?? {};
    },

    async _fetchForm(url, formData, options = {}) {
      const res = await window.authFetch(url, {
        method: options.method || 'POST',
        // ❌ do NOT set Content-Type for FormData (browser sets boundary)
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

    // ------------------------------------------------------------
    // Datepicker helper (unchanged)
    // ------------------------------------------------------------
    initDatepicker(selectorOrWrap) {
      const root = document.querySelector(selectorOrWrap);
      if (!root) return;

      // When using wrap mode, we pass the wrapper; otherwise pass the input itself
      const isWrap = root.classList.contains('flatpickr');
      const input = isWrap ? root.querySelector('[data-input]') : root;

      if (!input) return;

      // Destroy previous instance if any
      if (input._flatpickr) input._flatpickr.destroy();

      const start = input.dataset.start || null;
      const end = input.dataset.end || null;

      flatpickr(isWrap ? root : input, {
        wrap: isWrap, // <- key for the icon buttons to work
        mode: 'range',
        enableTime: true,
        dateFormat: 'Y-m-d H:i:S',
        time_24hr: true,
        defaultDate: [start, end],
        theme: 'airbnb', // theme picked via CSS import
      });
    },

    // ------------------------------------------------------------
    // lifecycle
    // ------------------------------------------------------------
    init() {
      // page-level datepicker for the global form (if present)
      this.initDatepicker('#maintenance_term-datepicker');
      // initial fetch
      this.getData(1);
    },

    pages() {
      const pages = [];
      for (let i = 1; i <= this.totalPages; i++) pages.push(i);
      return pages;
    },

    // ------------------------------------------------------------
    // ✅ LIST fetch (authFetch)
    // ------------------------------------------------------------
    async getData(page = 1, extra = {}) {
      try {
        this.loading = true;

        if (window.Swal) {
          Swal.fire({
            title: this.langs?.loading || 'Loading…',
            showConfirmButton: false,
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading(),
          });
        }

        const qs = new URLSearchParams();
        if (page) qs.set('page', page);
        Object.entries(extra || {}).forEach(([k, v]) => {
          if (v !== undefined && v !== null && v !== '') qs.set(k, v);
        });

        const url = `/api/backend/admin/maitenance${qs.toString() ? `?${qs.toString()}` : ''}`;

        const json = await this._fetchJson(url);
        const payload = json?.data;

        const users = Array.isArray(payload?.data) ? payload.data : [];
        this.items = users.map((u) => {
          const ms = u?.maintenance_settings || {};

          const rawMode = (ms?.maintenance ?? ms?.maintenance_0 ?? '').toString().toLowerCase();
          const mode = rawMode ? rawMode.toUpperCase() : '-';

          const termObj = ms?.maintenance_term || {};
          const start = termObj?.maintanance_term_start ?? termObj?.maintenance_term_start ?? '';
          const end = termObj?.maintanance_term_end ?? termObj?.maintenance_term_end ?? '';

          return {
            id: u.account_name,
            account_name: u.account_name || '',
            status: mode || '-',
            term: start && end ? `${start} ~ ${end}` : '-',
          };
        });

        this.currentPage = Number(payload?.current_page ?? 1);
        this.totalPages = Number(payload?.last_page ?? 1);
        this.totalUsers = Number(payload?.total ?? this.items.length);
      } catch (e) {
        console.error(e);
        Swal?.fire('Error!', 'There was an issue with your request.', 'error');
      } finally {
        this.loading = false;
        Swal?.close();
      }
    },

    go(page) {
      const p = Math.min(Math.max(1, page), this.totalPages || 1);
      if (p !== this.currentPage) this.getData(p);
    },

    // ------------------------------------------------------------
    // ✅ DETAIL + UPDATE modal (authFetch)
    // ------------------------------------------------------------
    async openEdit(userId) {
      try {
        const json = await this._fetchJson(`/api/backend/admin/maitenances/${encodeURIComponent(userId)}`);
        const payload = json?.data || {};
        const jsonData = payload?.data || {};

        await Swal.fire({
          icon: 'question',
          title: (this.langs?.ask_create || ':data を作成').replace(':data', '各サイトのメンテナンス'),
          html: payload?.modal_html || '<div class="p-4 text-sm text-gray-600">No content</div>',
          focusConfirm: false,
          showCancelButton: true,
          confirmButtonText: this.langs?.yes || 'OK',
          cancelButtonText: this.langs?.no || 'キャンセル',
          allowOutsideClick: false,
          allowEscapeKey: false,
          preConfirm: () => false,

          didOpen: () => {
            const ACCESS = window.Laravel?.access || { FRONTEND: 'frontend', BACKEND: 'backend' };
            const $ = (sel) => document.querySelector(sel);

            // Prefill
            const frontSiteChecked = (jsonData?.front_site || '') === ACCESS.FRONTEND;
            const backSiteChecked = (jsonData?.back_site || '') === ACCESS.BACKEND;

            const frontCb = $('input[name="front_site_modal"]');
            const backCb = $('input[name="back_site_modal"]');
            if (frontCb) frontCb.checked = frontSiteChecked;
            if (backCb) backCb.checked = backSiteChecked;

            const maintenanceMode = (jsonData?.maintenance ?? jsonData?.maintenance_0 ?? 'off').toString();
            const radio = (name, value) => {
              const el = document.querySelector(`input[name="${name}"][value="${value}"]`);
              if (el) el.checked = true;
            };
            radio('maintenance_modal', maintenanceMode);

            const allowIp = Array.isArray(jsonData?.allow_ip) ? jsonData.allow_ip.join('\n') : jsonData?.allow_ip || '';
            const tAllow = $('textarea[name="allow_ip_modal"]');
            if (tAllow) tAllow.value = allowIp;

            const tFront = $('textarea[name="front_main_message_modal"]');
            if (tFront) tFront.value = jsonData?.front_main_message || '';

            const tBack = $('textarea[name="back_main_message_modal"]');
            if (tBack) tBack.value = jsonData?.back_main_message || '';

            const ipLabel = $('#currentIpAddress');
            if (ipLabel) ipLabel.textContent = jsonData?.ip || '';

            const termStart =
              jsonData?.maintenance_term?.maintanance_term_start ??
              jsonData?.maintenance_term?.maintenance_term_start ??
              '';
            const termEnd =
              jsonData?.maintenance_term?.maintanance_term_end ??
              jsonData?.maintenance_term?.maintenance_term_end ??
              '';

            const termInput = $('#maintenance_term_modal');
            if (termInput) {
              if (termInput._flatpickr) termInput._flatpickr.destroy();
              termInput.dataset.start = termStart;
              termInput.dataset.end = termEnd;

              flatpickr('#maintenance_term_modal', {
                mode: 'range',
                enableTime: true,
                dateFormat: 'Y-m-d H:i:S',
                time_24hr: true,
                defaultDate: [termStart || null, termEnd || null],
                theme: 'airbnb',
              });
            }

            // ✅ override confirm button to submit using authFetch
            const confirmBtn = Swal.getConfirmButton();
            if (confirmBtn) {
              confirmBtn.onclick = async () => {
                try {
                  const front = $('input[name="front_site_modal"]')?.checked
                    ? $('input[name="front_site_modal"]').value
                    : '';
                  const back = $('input[name="back_site_modal"]')?.checked
                    ? $('input[name="back_site_modal"]').value
                    : '';
                  const mode = document.querySelector('input[name="maintenance_modal"]:checked')?.value || 'off';
                  const term = $('input[name="maintenance_term_modal"]')?.value || '';
                  const iptxt = $('textarea[name="allow_ip_modal"]')?.value || '';
                  const fmsg = $('textarea[name="front_main_message_modal"]')?.value || '';
                  const bmsg = $('textarea[name="back_main_message_modal"]')?.value || '';

                  const fd = new FormData();
                  fd.append('front_site', front);
                  fd.append('back_site', back);
                  fd.append('maintenance', mode);
                  fd.append('maintenance_term', term);
                  fd.append('allow_ip', iptxt);
                  fd.append('front_main_message', fmsg);
                  fd.append('back_main_message', bmsg);
                  fd.append('tenant', userId);
                  fd.append('_method', 'PUT');

                  const json2 = await this._fetchForm(
                    `/api/backend/admin/maitenances/${encodeURIComponent(userId)}/update`,
                    fd,
                  );

                  if (json2?.type === 'error') {
                    const errs = (json2?.data || []).join('<br>');
                    Swal.showValidationMessage(errs || '更新に失敗しました');
                    return;
                  }

                  Swal.close();
                  await Swal.fire({
                    icon: 'success',
                    title: this.langs?.success_title || 'Success',
                    text: (this.langs?.success || ':attribute に成功').replace(
                      ':attribute',
                      this.langs?.account || 'アカウント',
                    ),
                    confirmButtonText: 'はい',
                  });

                  this.getData(this.currentPage);
                } catch (err) {
                  console.error(err);
                  Swal.fire('Error!', 'There was an issue with your request.', 'error');
                }
              };
            }
          },
        });
      } catch (e) {
        console.error('Request failed', e);
        Swal?.fire('Error!', 'There was an issue with your request.', 'error');
      }
    },
  };
}

// expose to window
window.AdminMaintenance = AdminMaintenance;
