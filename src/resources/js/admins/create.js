// resources/js/tenants/index.js
import '../app'; // your global boot (Axios, Swal, Alpine plugins, etc.)

/* globals axios, Swal */

export default function AdmincreateTenantForm() {
  return {
    submitting: false,

    // for auto-slug behavior
    _autoFilledOnce: false,
    _lastAutoSlug: '',
    _userEditedAccount: false,

    init() {
      // Auto-slug: If user edits account_name manually, stop auto-fill.
      const form = this.$refs.form;
      const clientInput = form.querySelector('#client_name');
      const accountInput = form.querySelector('#account_name');

      if (clientInput && accountInput) {
        // detect manual edits
        accountInput.addEventListener('input', () => {
          const val = (accountInput.value || '').trim();
          // If user types something different from last autoslug, mark as manual
          if (val && val !== this._lastAutoSlug) {
            this._userEditedAccount = true;
          }
        });

        // live slug from client_name if account_name not manually edited
        clientInput.addEventListener('input', () => {
          if (this._userEditedAccount) return;
          const slug = this.slugify(clientInput.value || '');
          accountInput.value = slug;
          this._lastAutoSlug = slug;
          this._autoFilledOnce = true;
        });

        // also do a first-time fill if empty
        if (!accountInput.value) {
          const slug = this.slugify(clientInput.value || '');
          accountInput.value = slug;
          this._lastAutoSlug = slug;
          this._autoFilledOnce = true;
        }
      }
    },

    slugify(s) {
      // lower, ascii-ish, keep [a-z0-9_], max len to 32 (same as maxlength)
      let out = String(s || '')
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[\u0300-\u036f]/g, '') // strip diacritics
        .replace(/[^a-z0-9_]+/g, '_') // non-allowed → underscore
        .replace(/^_+|_+$/g, ''); // trim underscores
      if (!out) out = 'client';
      if (out.length > 32) out = out.slice(0, 32);
      return out;
    },

    // simple helpers
    _val(id) {
      const el = this.$refs.form.querySelector(id);
      return (el?.value ?? '').trim();
    },
    _file(id) {
      const el = this.$refs.form.querySelector(id);
      return el?.files?.[0] ?? null;
    },
    _setError(id, hasError) {
      // You can enhance: add 'aria-invalid' or error class toggling if desired.
      const el = this.$refs.form.querySelector(id);
      if (!el) return;
      el.setAttribute('aria-invalid', hasError ? 'true' : 'false');
    },

    validate() {
      const errors = [];

      // Requireds
      const clientName = this._val('#client_name');
      const kana = this._val('#kana');
      const account = this._val('#account_name');
      const logoFile = this._file('#logo'); // required by your Blade
      const loginId = this._val('#login_id');
      const userName = this._val('#user_name');
      const pwd = this._val('#password');
      const pwd2 = this._val('#password_confirmation');

      // Reset aria-invalid hints
      [
        '#client_name',
        '#kana',
        '#account_name',
        '#logo',
        '#login_id',
        '#user_name',
        '#password',
        '#password_confirmation',
      ].forEach((sel) => this._setError(sel, false));

      if (!clientName) {
        errors.push('クライアント名は必須です。');
        this._setError('#client_name', true);
      }
      if (!kana) {
        errors.push('フリガナは必須です。');
        this._setError('#kana', true);
      }
      if (!account) {
        errors.push('アカウント名は必須です。');
        this._setError('#account_name', true);
      }
      if (!logoFile) {
        errors.push('ロゴは必須です。');
        this._setError('#logo', true);
      }
      if (!loginId) {
        errors.push('ログインIDは必須です。');
        this._setError('#login_id', true);
      }
      if (!userName) {
        errors.push('ユーザー名は必須です。');
        this._setError('#user_name', true);
      }
      if (!pwd) {
        errors.push('パスワードは必須です。');
        this._setError('#password', true);
      }
      if (!pwd2) {
        errors.push('パスワード（確認）は必須です。');
        this._setError('#password_confirmation', true);
      }

      // Patterns (mirror your Blade patterns)
      if (account && !/^[a-z0-9_]+$/.test(account)) {
        errors.push('アカウント名は半角英小文字・数字・アンダースコアのみ利用できます。');
        this._setError('#account_name', true);
      }
      if (loginId && !/^[A-Za-z0-9]+$/.test(loginId)) {
        errors.push('ログインIDは半角英数字のみ利用できます。');
        this._setError('#login_id', true);
      }

      // Password checks
      if (pwd && pwd.length < 8) {
        errors.push('パスワードは8文字以上を推奨します。');
        this._setError('#password', true);
      }
      if (pwd && pwd2 && pwd !== pwd2) {
        errors.push('パスワードが一致しません。');
        this._setError('#password_confirmation', true);
      }

      // Optional: basic email/url formats (since your inputs already have type="email"/"url", browsers will also check)
      // const supportMail = this._val('#support_mail'); // allow empty

      return errors;
    },

    async onSubmit() {
      if (this.submitting) return;

      // Validate first
      const errs = this.validate();
      if (errs.length) {
        if (window.Swal) {
          await window.Swal.fire({ icon: 'error', title: '入力エラー', html: errs.join('<br>') });
        } else {
          alert('入力エラー:\n' + errs.join('\n'));
        }
        return;
      }

      // Confirm submit
      const proceed = await (async () => {
        if (window.Swal) {
          const res = await window.Swal.fire({
            title: '確認',
            text: 'この内容でクライアントを作成しますか？',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: '作成',
            cancelButtonText: 'キャンセル',
          });
          return !!res?.isConfirmed;
        }
        return confirm('この内容でクライアントを作成しますか？');
      })();
      if (!proceed) return;

      // Submit (normal HTML POST so server-side validation + redirects work as usual)
      this.submitting = true;

      // Option A: standard form submit (recommended with file upload)
      this.$refs.form.submit();

      // Option B (if you prefer ajax): comment Option A and uncomment below
      /*
      try {
        const formEl = this.$refs.form;
        const fd = new FormData(formEl);
        const { data } = await axios.post(formEl.action, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
        // If API returns success message, you can toast here, or redirect:
        window.location.href = "{{ route('admin.tenants.index') }}";
      } catch (e) {
        console.error(e);
        if (window.Swal) Swal.fire('Error', '作成に失敗しました。入力内容をご確認ください。', 'error');
        else alert('作成に失敗しました。入力内容をご確認ください。');
        this.submitting = false;
      }
      */
    },
  };
}

// expose to window so x-data can find it
window.AdmincreateTenantForm = AdmincreateTenantForm;
