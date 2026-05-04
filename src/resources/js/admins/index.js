// resources/js/tenants/index.js
import '../tenants/app'; // your global boot (Axios, Swal, Alpine plugins, etc.)

export default function AdminTenantsPage() {
  return {
    langs: window.Lang || {
      confirmed: '確認',
      delete_question: '削除してもよろしいですか？',
      yes: 'はい',
      no: 'いいえ',
    },

    _onClick: null,

    init() {
      // Single delegated listener for all row action buttons
      this._onClick = (e) => {
        const createBtn = e.target.closest('.create_btn');
        if (createBtn) {
          e.preventDefault();
          const form = createBtn.closest('form');
          if (form) form.submit();
          return;
        }
        // DELETE
        const delBtn = e.target.closest('.delete_btn');
        if (delBtn) {
          e.preventDefault();
          const form = delBtn.closest('form');
          const name = delBtn.dataset.name || '';
          if (!form) return;

          const msg = (this.langs.delete_question || '削除してもよろしいですか？').replace(':tenant', name);

          const fire = window.Swal?.fire
            ? window.Swal.fire({
                title: this.langs.confirmed || '確認',
                text: msg,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: this.langs.yes || 'はい',
                cancelButtonText: this.langs.no || 'いいえ',
              })
            : Promise.resolve({ isConfirmed: confirm(msg) });

          fire.then((res) => {
            if (res?.isConfirmed) form.submit();
          });
          return;
        }

        // DETAIL (navigate)
        const detailBtn = e.target.closest('.detail_btn');
        if (detailBtn) {
          // If it's an <a>, href works; if it's a <button> with data-url, use that.
          const url = detailBtn.getAttribute('href') || detailBtn.dataset.url || detailBtn.closest('a')?.href;
          if (url) {
            e.preventDefault();
            window.location.href = url;
          }
          return;
        }

        // LINK (open new tab if target=new)
        const linkBtn = e.target.closest('.link_btn');
        if (linkBtn) {
          const url = linkBtn.getAttribute('href') || linkBtn.dataset.url || linkBtn.closest('a')?.href;
          const target = linkBtn.getAttribute('target') || linkBtn.dataset.target;
          if (!url) return;
          e.preventDefault();
          if (target === 'new' || target === '_blank') window.open(url, '_blank');
          else window.location.href = url;
        }
      };

      document.addEventListener('click', this._onClick);
    },

    destroy() {
      if (this._onClick) document.removeEventListener('click', this._onClick);
    },
  };
}

window.AdminTenantsPage = AdminTenantsPage;
