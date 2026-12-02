// All calls go to the PHP API. The session cookie is sent with every request.
// Always a relative /api path, like the template: Vite forwards it to XAMPP locally,
// and staging/production serve the site and /api on the same domain.
const BASE = '/api';

async function call(path, { method = 'GET', body } = {}) {
  const res = await fetch(`${BASE}/${path}`, {
    method,
    credentials: 'same-origin',
    headers: body ? { 'Content-Type': 'application/json' } : undefined,
    body: body ? JSON.stringify(body) : undefined,
  });
  let data = null;
  try {
    data = await res.json();
  } catch {
    /* empty or non-JSON body */
  }
  if (!res.ok) {
    const err = new Error(data?.error || `Request failed (${res.status})`);
    err.status = res.status;
    throw err;
  }
  return data;
}

export const api = {
  get: (p) => call(p),
  post: (p, body) => call(p, { method: 'POST', body }),
  put: (p, body) => call(p, { method: 'PUT', body }),
  del: (p) => call(p, { method: 'DELETE' }),
};

// { q: 'abc', page: 2, status: '' } -> "?q=abc&page=2"
export function qs(obj) {
  const p = new URLSearchParams();
  Object.entries(obj).forEach(([k, v]) => {
    if (v !== '' && v != null) p.set(k, v);
  });
  const s = p.toString();
  return s ? `?${s}` : '';
}

export const money = (n) =>
  `₱${Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export const kg = (n) =>
  `${Number(n).toLocaleString('en-PH', { maximumFractionDigits: 2 })} kg`;

// Local date as YYYY-MM-DD
export const todayStr = () => new Date().toLocaleDateString('en-CA');