import { useCallback, useEffect, useState } from 'react';
import { api, qs } from '../api.js';
import Pager from '../components/Pager.jsx';
import Modal from '../components/Modal.jsx';
import PageHead from '../components/PageHead.jsx';
import Icon from '../components/Icon.jsx';
import { useToast } from '../components/Toast.jsx';

// List + search + pagination + add / edit / delete. Used for Trucks and Customers.
export default function Resource({ title, noun, endpoint, fields }) {
  const toast = useToast();
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState({ pages: 1, total: 0 });
  const [q, setQ] = useState('');
  const [page, setPage] = useState(1);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const [form, setForm] = useState(null); // null = closed, {} = new, row = edit

  const load = useCallback(async () => {
    try {
      const r = await api.get(`${endpoint}${qs({ q, page, limit: 10 })}`);
      setRows(r.data);
      setMeta({ pages: r.pages, total: r.total });
      setError('');
    } catch (e) {
      setError(e.message);
    } finally {
      setLoading(false);
    }
  }, [endpoint, q, page]);

  useEffect(() => {
    const t = setTimeout(load, 250);
    return () => clearTimeout(t);
  }, [load]);

  async function remove(row) {
    if (!window.confirm(`Delete this ${noun}?`)) return;
    try {
      await api.del(`${endpoint}?id=${row.id}`);
      toast(`${cap(noun)} deleted`);
      setError('');
      load();
    } catch (e) {
      setError(e.message); // 409 when tickets still use it
    }
  }

  return (
    <>
      <PageHead title={title} sub={`${meta.total} on record`}>
        <button className="btn primary" onClick={() => setForm({})}>
          <Icon name="plus" size={16} /> Add {noun}
        </button>
      </PageHead>

      <div className="toolbar">
        <div className="search">
          <Icon name="search" size={16} />
          <input
            type="search"
            placeholder={`Search ${title.toLowerCase()}`}
            aria-label={`Search ${title.toLowerCase()}`}
            value={q}
            onChange={(e) => {
              setQ(e.target.value);
              setPage(1);
            }}
          />
        </div>
      </div>

      {error && (
        <div className="banner error" role="alert">
          {error}
        </div>
      )}

      <div className="panel table-wrap">
        <table>
          <thead>
            <tr>
              {fields.map((f) => (
                <th key={f.key}>{f.label}</th>
              ))}
              <th className="actions-col">Actions</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((r) => (
              <tr key={r.id}>
                {fields.map((f, i) => (
                  <td key={f.key} data-label={f.label} className={i === 0 ? 'strong' : undefined}>
                    {r[f.key] || '–'}
                  </td>
                ))}
                <td className="actions" data-label="Actions">
                  <button className="btn quiet sm" onClick={() => setForm(r)}>Edit</button>
                  <button className="btn quiet sm danger" onClick={() => remove(r)}>Delete</button>
                </td>
              </tr>
            ))}
            {rows.length === 0 && (
              <tr>
                <td className="empty" colSpan={fields.length + 1}>
                  {loading ? 'Loading…' : q ? `No ${title.toLowerCase()} match “${q}”.` : `No ${title.toLowerCase()} yet. Add the first one with Add ${noun}.`}
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
      <Pager page={page} pages={meta.pages} total={meta.total} noun={noun} onPage={setPage} />

      {form && (
        <ResourceForm
          noun={noun}
          endpoint={endpoint}
          fields={fields}
          initial={form}
          onClose={() => setForm(null)}
          onSaved={(msg) => {
            setForm(null);
            toast(msg);
            setError('');
            load();
          }}
        />
      )}
    </>
  );
}

const cap = (s) => s[0].toUpperCase() + s.slice(1);

function ResourceForm({ noun, endpoint, fields, initial, onClose, onSaved }) {
  const [v, setV] = useState(() => Object.fromEntries(fields.map((f) => [f.key, initial[f.key] ?? ''])));
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    try {
      if (initial.id) await api.put(`${endpoint}?id=${initial.id}`, v);
      else await api.post(endpoint, v);
      onSaved(initial.id ? `${cap(noun)} updated` : `${cap(noun)} added`);
    } catch (e2) {
      setErr(e2.message); // e.g. 409 duplicate plate
      setBusy(false);
    }
  }

  return (
    <Modal title={`${initial.id ? 'Edit' : 'Add'} ${noun}`} onClose={onClose}>
      <form onSubmit={submit}>
        {err && (
          <div className="banner error" role="alert">
            {err}
          </div>
        )}
        {fields.map((f, i) => (
          <label key={f.key} className="field">
            {f.label}
            <input value={v[f.key]} required={f.required} autoFocus={i === 0} onChange={(e) => setV({ ...v, [f.key]: e.target.value })} />
          </label>
        ))}
        <div className="modal-actions">
          <button type="button" className="btn" onClick={onClose}>Cancel</button>
          <button className="btn primary" disabled={busy}>Save {noun}</button>
        </div>
      </form>
    </Modal>
  );
}