import { useCallback, useEffect, useState } from 'react';
import { api, qs } from '../api.js';
import Pager from '../components/Pager.jsx';
import Modal from '../components/Modal.jsx';
import PageHead from '../components/PageHead.jsx';
import Icon from '../components/Icon.jsx';
import { useToast } from '../components/Toast.jsx';

// Supervisor only: add, edit and remove operator / supervisor accounts.
export default function Users({ user }) {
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
      const r = await api.get('users.php' + qs({ q, page, limit: 10 }));
      setRows(r.data);
      setMeta({ pages: r.pages, total: r.total });
      setError('');
    } catch (e) {
      setError(e.message);
    } finally {
      setLoading(false);
    }
  }, [q, page]);

  useEffect(() => {
    const t = setTimeout(load, 250);
    return () => clearTimeout(t);
  }, [load]);

  async function remove(row) {
    if (!window.confirm(`Delete the account of ${row.name}?`)) return;
    try {
      await api.del(`users.php?id=${row.id}`);
      toast('Account deleted');
      setError('');
      load();
    } catch (e) {
      setError(e.message); // 409 when the user has tickets, or it is you
    }
  }

  return (
    <>
      <PageHead title="Staff" sub={`${meta.total} ${meta.total === 1 ? 'account' : 'accounts'}. Only supervisors can manage them.`}>
        <button className="btn primary" onClick={() => setForm({})}>
          <Icon name="plus" size={16} /> Add staff
        </button>
      </PageHead>

      <div className="toolbar">
        <div className="search">
          <Icon name="search" size={16} />
          <input
            type="search"
            placeholder="Search by name or username"
            aria-label="Search staff"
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
              <th>Name</th>
              <th>Username</th>
              <th>Role</th>
              <th className="actions-col">Actions</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((r) => (
              <tr key={r.id}>
                <td data-label="Name" className="strong">
                  {r.name}
                  {r.id === user.id && <span className="muted"> (you)</span>}
                </td>
                <td data-label="Username"><code>{r.username}</code></td>
                <td data-label="Role"><span className={`role ${r.role}`}>{r.role}</span></td>
                <td className="actions" data-label="Actions">
                  <button className="btn quiet sm" onClick={() => setForm(r)}>Edit</button>
                  {r.id !== user.id && (
                    <button className="btn quiet sm danger" onClick={() => remove(r)}>Delete</button>
                  )}
                </td>
              </tr>
            ))}
            {rows.length === 0 && (
              <tr>
                <td className="empty" colSpan={4}>
                  {loading
                    ? 'Loading…'
                    : error
                      ? 'Staff could not be loaded. See the message above.'
                      : q
                        ? `No staff match “${q}”.`
                        : 'No staff yet. Add the first one with Add staff.'}
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
      <Pager page={page} pages={meta.pages} total={meta.total} noun="account" onPage={setPage} />

      {form && (
        <UserForm
          initial={form}
          isSelf={form.id === user.id}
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

function UserForm({ initial, isSelf, onClose, onSaved }) {
  const editing = Boolean(initial.id);
  const [v, setV] = useState({
    name: initial.name ?? '',
    username: initial.username ?? '',
    role: initial.role ?? 'operator',
    password: '',
  });
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const set = (k) => (e) => setV({ ...v, [k]: e.target.value });

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    try {
      if (editing) await api.put(`users.php?id=${initial.id}`, v);
      else await api.post('users.php', v);
      onSaved(editing ? 'Account updated' : 'Account created');
    } catch (e2) {
      setErr(e2.message); // e.g. 409 username taken, 422 short password
      setBusy(false);
    }
  }

  return (
    <Modal title={editing ? 'Edit staff account' : 'Add staff account'} onClose={onClose}>
      <form onSubmit={submit}>
        {err && (
          <div className="banner error" role="alert">
            {err}
          </div>
        )}
        <label className="field">
          Full name
          <input value={v.name} onChange={set('name')} autoFocus required />
        </label>
        <label className="field">
          Username
          <input value={v.username} onChange={set('username')} autoComplete="off" required />
        </label>
        <label className="field">
          Role
          <select value={v.role} onChange={set('role')} disabled={isSelf}>
            <option value="operator">Operator: weighs trucks and prints tickets</option>
            <option value="supervisor">Supervisor: also voids tickets and manages staff</option>
          </select>
        </label>
        <label className="field">
          {editing ? 'New password (leave empty to keep the current one)' : 'Password (at least 8 characters)'}
          <input type="password" value={v.password} onChange={set('password')} autoComplete="new-password" required={!editing} minLength={v.password ? 8 : undefined} />
        </label>
        <div className="modal-actions">
          <button type="button" className="btn" onClick={onClose}>Cancel</button>
          <button className="btn primary" disabled={busy}>{editing ? 'Save changes' : 'Create account'}</button>
        </div>
      </form>
    </Modal>
  );
}