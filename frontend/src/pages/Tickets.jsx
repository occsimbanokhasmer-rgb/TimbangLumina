import { useCallback, useEffect, useState } from 'react';
import { api, qs, money, kg } from '../api.js';
import Pager from '../components/Pager.jsx';
import Modal from '../components/Modal.jsx';
import PageHead from '../components/PageHead.jsx';
import Readout from '../components/Readout.jsx';
import Icon from '../components/Icon.jsx';
import { useToast } from '../components/Toast.jsx';

const FILTERS = [
  ['', 'All'],
  ['draft', 'Draft'],
  ['printed', 'Printed'],
  ['voided', 'Voided'],
];

export default function Tickets({ user, openNew, onOpenedNew }) {
  const toast = useToast();
  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState({ pages: 1, total: 0 });
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const [form, setForm] = useState(null); // null = closed, {} = new, ticket = edit
  const [voiding, setVoiding] = useState(null);
  const [slip, setSlip] = useState(null);
  const [trucks, setTrucks] = useState([]);
  const [customers, setCustomers] = useState([]);
  const isSupervisor = user.role === 'supervisor';

  const load = useCallback(async () => {
    try {
      const r = await api.get('tickets.php' + qs({ q, status, page, limit: 10 }));
      setRows(r.data);
      setMeta({ pages: r.pages, total: r.total });
      setError('');
    } catch (e) {
      setError(e.message);
    } finally {
      setLoading(false);
    }
  }, [q, status, page]);

  useEffect(() => {
    const t = setTimeout(load, 250);
    return () => clearTimeout(t);
  }, [load]);

  useEffect(() => {
    api.get('trucks.php?limit=100').then((r) => setTrucks(r.data)).catch(() => {});
    api.get('customers.php?limit=100').then((r) => setCustomers(r.data)).catch(() => {});
  }, []);

  useEffect(() => {
    if (openNew) {
      setForm({});
      onOpenedNew?.();
    }
  }, [openNew, onOpenedNew]);

  // Runs an API call and shows the server's message if a rule blocks it.
  async function run(fn, okMsg) {
    try {
      setError('');
      const result = await fn();
      toast(okMsg);
      await load();
      return result;
    } catch (e) {
      setError(e.message);
      return null;
    }
  }

  async function print(t) {
    const printed = await run(() => api.put(`tickets.php?id=${t.id}`, { action: 'print' }), `Ticket #${t.id} printed`);
    if (printed) setSlip(printed);
  }

  function remove(t) {
    if (!window.confirm(`Delete draft ticket #${t.id}?`)) return;
    run(() => api.del(`tickets.php?id=${t.id}`), `Draft #${t.id} deleted`);
  }

  return (
    <>
      <PageHead title="Weigh tickets" sub={`${meta.total} ${meta.total === 1 ? 'ticket' : 'tickets'}${status ? ` marked ${status}` : ''}`}>
        <button className="btn primary" onClick={() => setForm({})}>
          <Icon name="plus" size={16} /> New weigh ticket
        </button>
      </PageHead>

      <div className="toolbar">
        <div className="search">
          <Icon name="search" size={16} />
          <input
            type="search"
            placeholder="Search by plate or customer"
            aria-label="Search tickets"
            value={q}
            onChange={(e) => {
              setQ(e.target.value);
              setPage(1);
            }}
          />
        </div>
        <div className="seg" role="group" aria-label="Filter by status">
          {FILTERS.map(([value, label]) => (
            <button
              key={label}
              type="button"
              aria-pressed={status === value}
              onClick={() => {
                setStatus(value);
                setPage(1);
              }}
            >
              {label}
            </button>
          ))}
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
              <th>No.</th>
              <th>Truck</th>
              <th>Customer</th>
              {isSupervisor && <th>Operator</th>}
              <th className="num">Gross</th>
              <th className="num">Tare</th>
              <th className="num">Net</th>
              <th className="num">Fee</th>
              <th>Status</th>
              <th className="actions-col">Actions</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((t) => (
              <tr key={t.id}>
                <td data-label="No." className="muted">{t.id}</td>
                <td data-label="Truck" className="strong nowrap">{t.plate_number}</td>
                <td data-label="Customer">{t.customer_name}</td>
                {isSupervisor && <td data-label="Operator" className="nowrap">{t.operator_name}</td>}
                <td className="num" data-label="Gross">{kg(t.gross_weight)}</td>
                <td className="num" data-label="Tare">{kg(t.tare_weight)}</td>
                <td className="num strong" data-label="Net">{kg(t.net_weight)}</td>
                <td className="num" data-label="Fee">{money(t.fee)}</td>
                <td data-label="Status">
                  <span className={`status ${t.status}`}>{t.status}</span>
                  {t.status === 'voided' && t.void_reason && <div className="reason">“{t.void_reason}”</div>}
                </td>
                <td className="actions" data-label="Actions">
                  {t.status === 'draft' && (
                    <>
                      <button className="btn quiet sm" onClick={() => setForm(t)}>Edit</button>
                      <button className="btn quiet sm" onClick={() => print(t)}>Print</button>
                      <button className="btn quiet sm danger" onClick={() => remove(t)}>Delete</button>
                    </>
                  )}
                  {t.status === 'printed' && (
                    <button className="btn quiet sm" onClick={() => setSlip(t)}>View slip</button>
                  )}
                  {isSupervisor && t.status !== 'voided' && (
                    <button className="btn quiet sm danger" onClick={() => setVoiding(t)}>Void</button>
                  )}
                </td>
              </tr>
            ))}
            {rows.length === 0 && (
              <tr>
                <td className="empty" colSpan={isSupervisor ? 10 : 9}>
                  {loading ? 'Loading…' : q || status ? 'No tickets match these filters. Clear the search or pick All.' : 'No tickets yet. Create the first one with New weigh ticket.'}
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
      <Pager page={page} pages={meta.pages} total={meta.total} noun="ticket" onPage={setPage} />

      {form && (
        <TicketForm
          initial={form}
          trucks={trucks}
          customers={customers}
          onClose={() => setForm(null)}
          onSaved={(msg) => {
            setForm(null);
            toast(msg);
            setError('');
            load();
          }}
        />
      )}

      {voiding && (
        <VoidForm
          ticket={voiding}
          onClose={() => setVoiding(null)}
          onVoided={() => {
            setVoiding(null);
            toast(`Ticket #${voiding.id} voided`);
            setError('');
            load();
          }}
        />
      )}

      {slip && <Slip ticket={slip} onClose={() => setSlip(null)} />}
    </>
  );
}

function TicketForm({ initial, trucks, customers, onClose, onSaved }) {
  const [v, setV] = useState({
    truck_id: initial.truck_id ?? '',
    customer_id: initial.customer_id ?? '',
    gross_weight: initial.gross_weight ?? '',
    tare_weight: initial.tare_weight ?? '',
  });
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const set = (k) => (e) => setV({ ...v, [k]: e.target.value });

  const gross = v.gross_weight === '' ? NaN : Number(v.gross_weight);
  const tare = v.tare_weight === '' ? NaN : Number(v.tare_weight);
  const net = gross - tare;
  const bad = Number.isFinite(net) && net <= 0;

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    const body = {
      truck_id: Number(v.truck_id),
      customer_id: Number(v.customer_id),
      gross_weight: v.gross_weight,
      tare_weight: v.tare_weight,
    };
    try {
      if (initial.id) await api.put(`tickets.php?id=${initial.id}`, body);
      else await api.post('tickets.php', body);
      onSaved(initial.id ? `Ticket #${initial.id} updated` : 'Draft ticket saved');
    } catch (e2) {
      setErr(e2.message); // e.g. 422 gross must be greater than tare
      setBusy(false);
    }
  }

  return (
    <Modal title={initial.id ? `Edit ticket #${initial.id}` : 'New weigh ticket'} onClose={onClose} className="wide">
      <form onSubmit={submit}>
        <Readout gross={gross} tare={tare} net={net} warn={bad} />
        <p className={bad ? 'readout-note bad' : 'readout-note'}>
          {bad ? 'Gross must be heavier than tare. The server will reject this ticket.' : 'Net is gross minus tare. The server works out the final net and the fee when you save.'}
        </p>

        {err && (
          <div className="banner error" role="alert">
            {err}
          </div>
        )}

        <div className="row2">
          <label className="field">
            Gross weight (kg)
            <input type="number" inputMode="decimal" min="0" step="0.01" value={v.gross_weight} onChange={set('gross_weight')} autoFocus required />
          </label>
          <label className="field">
            Tare weight (kg)
            <input type="number" inputMode="decimal" min="0" step="0.01" value={v.tare_weight} onChange={set('tare_weight')} required />
          </label>
        </div>
        <label className="field">
          Truck
          <select value={v.truck_id} onChange={set('truck_id')} required>
            <option value="">Choose a truck</option>
            {trucks.map((t) => (
              <option key={t.id} value={t.id}>
                {t.plate_number} ({t.owner_name})
              </option>
            ))}
          </select>
        </label>
        <label className="field">
          Customer
          <select value={v.customer_id} onChange={set('customer_id')} required>
            <option value="">Choose a customer</option>
            {customers.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </label>

        <div className="modal-actions">
          <button type="button" className="btn" onClick={onClose}>Cancel</button>
          <button className="btn primary" disabled={busy}>{initial.id ? 'Save changes' : 'Save draft'}</button>
        </div>
      </form>
    </Modal>
  );
}

function VoidForm({ ticket, onClose, onVoided }) {
  const [reason, setReason] = useState('');
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    try {
      await api.put(`tickets.php?id=${ticket.id}`, { action: 'void', reason });
      onVoided();
    } catch (e2) {
      setErr(e2.message);
      setBusy(false);
    }
  }

  return (
    <Modal title={`Void ticket #${ticket.id}`} onClose={onClose}>
      <form onSubmit={submit}>
        {err && (
          <div className="banner error" role="alert">
            {err}
          </div>
        )}
        <p className="muted">
          {ticket.plate_number}, {kg(ticket.net_weight)}, {money(ticket.fee)}. The ticket stays on record with your reason. It is not deleted.
        </p>
        <label className="field">
          Reason for voiding
          <textarea rows="3" value={reason} onChange={(e) => setReason(e.target.value)} autoFocus />
        </label>
        <div className="modal-actions">
          <button type="button" className="btn" onClick={onClose}>Cancel</button>
          <button className="btn danger solid" disabled={busy}>Void ticket</button>
        </div>
      </form>
    </Modal>
  );
}

function Slip({ ticket, onClose }) {
  const printedAt = ticket.printed_at ? new Date(ticket.printed_at.replace(' ', 'T')).toLocaleString('en-PH') : '';
  return (
    <Modal title={`Weigh slip #${ticket.id}`} onClose={onClose} className="slip-modal">
      <div className="slip">
        <div className="slip-head">
          <strong>TimbangLumina</strong>
          <span>Weighbridge ticket no. {ticket.id}</span>
        </div>
        <dl>
          <dt>Truck</dt><dd>{ticket.plate_number}</dd>
          <dt>Customer</dt><dd>{ticket.customer_name}</dd>
          <dt>Operator</dt><dd>{ticket.operator_name}</dd>
        </dl>
        <dl>
          <dt>Gross</dt><dd>{kg(ticket.gross_weight)}</dd>
          <dt>Tare</dt><dd>{kg(ticket.tare_weight)}</dd>
          <dt className="big">Net</dt><dd className="big">{kg(ticket.net_weight)}</dd>
        </dl>
        <dl>
          <dt className="big">Fee</dt><dd className="big">{money(ticket.fee)}</dd>
        </dl>
        {printedAt && <p className="slip-foot">Printed {printedAt}</p>}
      </div>
      <div className="modal-actions">
        <button type="button" className="btn" onClick={onClose}>Close</button>
        <button className="btn primary" onClick={() => window.print()}>
          <Icon name="print" size={16} /> Print slip
        </button>
      </div>
    </Modal>
  );
}