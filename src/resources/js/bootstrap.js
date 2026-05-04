// Conditionally load Echo only when enabled (prevents double init)
if (window.shouldEnableEcho) {
  // Dynamic import avoids bundling Echo when disabled, and prevents circular deps
  import('./echo').then(() => console.log('Echo initialized')).catch((e) => console.warn('Echo failed to init:', e));
}

// ─── Helper to read a cookie by name ────────────────────────────────────────
const getCookie = (name) => {
  const esc = (s) => s.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1');
  const m = document.cookie.match(new RegExp('(?:^|; )' + esc(name) + '=([^;]*)'));
  return m ? m[1] : null;
};

function createAuthFetch() {
  const cookieValue = getCookie('authToken-laravel-admin');
  if (!cookieValue) return window.fetch.bind(window);

  const bearer = decodeURIComponent(cookieValue);

  return async function authFetch(input, options = {}) {
    // ✅ accept string | Request | { url: string }
    const url = typeof input === 'string' ? input : (input?.url ?? input?.href ?? '');
    const realInput = typeof input === 'string' ? input : input instanceof Request ? input : url;

    const headers = new Headers(options.headers || {});
    if (url.startsWith('/api/')) {
      headers.set('Authorization', `Bearer ${bearer}`);
      headers.set('X-Requested-With', 'XMLHttpRequest');
      headers.set('Accept', headers.get('Accept') || 'application/json');
    }

    return fetch(realInput, {
      ...options,
      headers,
      credentials: 'same-origin',
    });
  };
}
window.authFetch = createAuthFetch();
