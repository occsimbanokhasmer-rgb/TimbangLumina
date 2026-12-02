import { useEffect, useState } from 'react';
import { api, qs, money, kg, todayStr } from '../api.js';
import PageHead from '../components/PageHead.jsx';
import Icon from '../components/Icon.jsx';

// Start-of-shift view: how many tickets are printed, the fees that must match
// the cash drawer, and the latest tickets.
export default function Today({ user, onNewTicket, onOpenTickets }) {
  const [report, setReport] = useState(null);
  const [recent, setRecent] = useState(null);
  const [error, setError] = useState('');
  const isSupervisor = user.role === 'supervisor';
  const today = todayStr();

  useEffect(() => {
    Promise.all([
      api.get('tickets.php' + qs({ report: 'daily', date: today })),
      api.get('tickets.php' + qs({ limit: 100 })),
    ])
      .then(([r, l]) => {
        setReport(r.data);
        setRecent(l.data);
      })
      .catch((e) => setError(e.message));
  }, [today]);

  const ready = report !== null && recent !== null;
  const printed = report ? report.reduce((s, r) => s + Number(r.tickets), 0) : 0;
  const fees = report ? report.reduce((s, r) => s + Number(r.daily_total), 0) : 0;
  const drafts = recent ? recent.filter((t) => t.status === 'draft').length : 0;
  const dateLabel = new Date().toLocaleDateString('en-PH', { weekday: 'long', day: 'numeric', month: 'long' });

  return (
    <>
      <PageHead title="Today" sub={dateLabel}>
        <button className="btn primary" onClick={onNewTicket}>
          <Icon name="plus" size={16} /> New weigh ticket
        </button>
      </PageHead>

      {error && (
        <div className="banner error" role="alert">
          {error}
        </div>
      )}

      <div className="strip">
        <div>
          <span className="strip-value">{ready ? printed : '–'}</span>
          <span className="strip-label">Tickets printed</span>
        </div>
        <div>
          <span className="strip-value">{ready ? money(fees) : '–'}</span>
          <span className="strip-label">Fees to match against cash</span>
        </div>
        <div>
          <span className="strip-value">{ready ? drafts : '–'}</span>
          <span className="strip-label">Drafts waiting to print</span>
        </div>
      </div>

      <div className="split">
        <section>
          <h2 className="section-title">{isSupervisor ? 'Fees by operator' : 'Your fees'}</h2>
          <div className="panel table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Operator</th>
                  <th className="num">Tickets</th>
                  <th className="num">Fees</th>
                </tr>
              </thead>
              <tbody>
                {(report || []).map((r) => (
                  <tr key={r.operator_id}>
                    <td data-label="Operator">{r.operator_name}</td>
                    <td className="num" data-label="Tickets">{r.tickets}</td>
                    <td className="num strong" data-label="Fees">{money(r.daily_total)}</td>
                  </tr>
                ))}
                {!ready && !error && (
                  <tr>
                    <td className="empty" colSpan={3}>Loading…</td>
                  </tr>
                )}
                {ready && report.length === 0 && (
                  <tr>
                    <td className="empty" colSpan={3}>
                      Nothing printed yet today. Print a ticket and its fee is counted here.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </section>

        <section>
          <div className="section-row">
            <h2 className="section-title">Latest tickets</h2>
            <button className="btn quiet sm" onClick={onOpenTickets}>
              See all tickets
            </button>
          </div>
          <div className="panel">
            <ul className="tape">
              {(recent || []).slice(0, 6).map((t) => (
                <li key={t.id}>
                  <div>
                    <strong>{t.plate_number}</strong>
                    <span className="muted"> {t.customer_name}</span>
                  </div>
                  <div className="tape-right">
                    <span className="num strong">{kg(t.net_weight)}</span>
                    <span className={`status ${t.status}`}>{t.status}</span>
                  </div>
                </li>
              ))}
              {!ready && !error && <li className="empty">Loading…</li>}
              {ready && recent.length === 0 && (
                <li className="empty">No tickets yet. Create the first one with New weigh ticket.</li>
              )}
            </ul>
          </div>
        </section>
      </div>
    </>
  );
}