export function detectAppBase() {
  if (typeof window === 'undefined') return '/';
  const path = window.location.pathname;
  if (path.startsWith('/mptc-project')) return '/mptc-project/';
  return '/';
}

export function detectRouterBasename() {
  if (typeof window === 'undefined') return '/';
  const path = window.location.pathname;
  if (path.startsWith('/mptc-project')) return '/mptc-project';
  return '/';
}

export function appUrl(relativePath = '') {
  if (!relativePath) return detectAppBase();
  if (/^(https?:|mailto:|tel:|#)/i.test(relativePath)) return relativePath;
  const clean = relativePath.replace(/^\/+/, '');
  return `${detectAppBase()}${clean}`;
}

export async function fetchApi(action, params = {}, options = {}) {
  const query = new URLSearchParams({ action, ...params }).toString();
  const url = `${detectAppBase()}api/public.php?${query}`;
  const res = await fetch(url, {
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      ...(options.headers || {}),
    },
    ...options,
  });
  const data = await res.json();
  if (!res.ok && !data) {
    throw new Error(`API error (${res.status})`);
  }
  return data;
}
