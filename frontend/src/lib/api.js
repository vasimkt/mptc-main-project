const SPA_ROUTE_PATTERN =
  /\/(?:index\.html|departments-info|department\/[^/]+|question-banks|resources|administration-info(?:\/[^/]+)?|about-us|contact-us|portals)\/?$/i;

export function detectAppBase() {
  if (typeof window === 'undefined') return '/';

  try {
    const assetUrl = new URL(import.meta.url);
    const spaIdx = assetUrl.pathname.indexOf('/assets/spa/');
    if (spaIdx !== -1) {
      return assetUrl.pathname.slice(0, spaIdx + 1) || '/';
    }
  } catch {
    // Ignore URL parsing fallback in non-browser/SSR environments
  }

  let path = (window.location.pathname || '/').replace(/\/{2,}/g, '/');
  path = path.replace(SPA_ROUTE_PATTERN, '/');
  if (!path.endsWith('/')) {
    path = path.slice(0, path.lastIndexOf('/') + 1) || '/';
  }
  return path;
}

export function detectRouterBasename() {
  const base = detectAppBase();
  return base === '/' ? '/' : base.replace(/\/+$/, '');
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
