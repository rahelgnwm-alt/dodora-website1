/**
 * Shared HTTP client for the DODORA PHP/MySQL backend.
 * Uses `credentials: 'include'` so HttpOnly session & cart cookies are sent automatically
 * without storing any sensitive or persistent data in localStorage/IndexedDB.
 */

export interface ApiResult<T> {
  ok: boolean;
  status: number;
  data: T | null;
  message?: string;
}

let useLaragonFallback = false;

function resolveApiUrl(path: string, laragonDirect = false): string {
  const clean = path.replace(/^\/+/, '');
  if (laragonDirect && typeof location !== 'undefined' && location.hostname === 'localhost') {
    return `http://localhost/Dodora/api/${clean}`;
  }
  const base = typeof document !== 'undefined' && document.baseURI ? document.baseURI : '/';
  return new URL(`api/${clean}`, base).toString();
}

export async function apiRequest<T extends { ok?: boolean; message?: string }>(
  path: string,
  options: { method?: string; body?: unknown } = {},
): Promise<ApiResult<T>> {
  try {
    const init: RequestInit = {
      method: options.method ?? 'GET',
      credentials: 'include',
      headers: {
        Accept: 'application/json',
      },
    };
    if (options.body !== undefined) {
      init.headers = {
        ...init.headers,
        'Content-Type': 'application/json',
      };
      init.body = JSON.stringify(options.body);
    }

    let res = await fetch(resolveApiUrl(path, useLaragonFallback), init);
    if (
      res.status === 404 &&
      !useLaragonFallback &&
      typeof location !== 'undefined' &&
      location.hostname === 'localhost'
    ) {
      const fallbackRes = await fetch(resolveApiUrl(path, true), init);
      if (fallbackRes.status !== 404) {
        useLaragonFallback = true;
        res = fallbackRes;
      }
    }

    const json = (await res.json().catch(() => null)) as T | null;
    const ok = res.ok && (json?.ok !== false);
    return {
      ok,
      status: res.status,
      data: json,
      message: json?.message,
    };
  } catch (err) {
    return {
      ok: false,
      status: 0,
      data: null,
      message: err instanceof Error ? err.message : 'Tidak dapat terhubung ke server database.',
    };
  }
}
