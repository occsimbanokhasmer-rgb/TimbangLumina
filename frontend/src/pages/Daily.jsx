import { useEffect, useState } from 'react';
import { api, qs, money, kg, todayStr } from '../api.js';
import PageHead from '../components/PageHead.jsx';

// Key feature: daily total per operator, from printed tickets only.
// Operators see only their own row; the supervisor sees everyone.
export default function Daily({ user }) {
  const [date, setDate] = useState(todayStr);
  const [rows, setRows] = useState([]);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const isSupervisor = user.role === 'supervisor';

  useEffect(() => {
    setLoading(true);
    api
      .get('tickets.php' + qs({ report: 'daily', date }))
      .then((r) => {
        setRows(r.data);
        setError('');
      })
      .catch((e) => setError(e.message))
      .finally(() => setLoading(false));
  }, [date]);

  const total = rows.reduce((s, r) => s + Number(r.daily_total), 0);

  return (
    <>
      <PageHead
        title="Daily totals"
        sub={`${isSupervisor ? 'Every operator’s' : 'Your'} printed tickets for one day. Voided tickets are not counted.`}
      >
        <label className="inline-field">
          Date
          <input type="date" value={date} onChange={(e) => setDate(e.target.value)} />
        </label>
      </PageHead>

      {error && (
        <div className="banner error" role="alert">
          {error}
        </div>
      )}

      <div className="panel table-wrap">
        <table>
          <thead>
            <tr>
              <th>Operator</th>
              <th className="num">Tickets</th>
              <th className="num">Net weight</th>
              <th className="num">Fees</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((r) => (
              <tr key={r.operator_id}>
                <td data-label="Operator" className="strong">{r.operator_name}</td>
                <td className="num" data-label="Tickets">{r.tickets}</td>
                <td className="num" data-label="Net weight">{kg(r.total_net_weight)}</td>
                <td className="num strong" data-label="Fees">{money(r.daily_total)}</td>
              </tr>
            ))}
            {rows.length === 0 && (
              <tr>
                <td className="empty" colSpan={4}>
                  {loading ? 'Loading…' : 'No printed tickets on this date. Pick another day, or print a ticket first.'}
                </td>
              </tr>
            )}
          </tbody>
          {!loading && rows.length > 0 && (
            <tfoot>
              <tr>
                <td colSpan={3}>Fees to match against cash</td>
                <td className="num">{money(total)}</td>
              </tr>
            </tfoot>
          )}
        </table>
      </div>
    </>
  );
}