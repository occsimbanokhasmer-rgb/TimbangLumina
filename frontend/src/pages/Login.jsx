import { useEffect, useState } from 'react';
import { api } from '../api.js';
import Readout from '../components/Readout.jsx';

// One test account per role. These users are created in database.sql.
const DEMO_ACCOUNTS = [
  { role: 'Operator', username: 'operator1', password: 'password' },
  { role: 'Supervisor', username: 'supervisor1', password: 'password' },
];

// The one moment of motion in the app: the readout settles on a sample weighing.
function useWeighing() {
  const [t, setT] = useState(0);
  useEffect(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      setT(1);
      return undefined;
    }
    let raf;
    let start;
    const step = (now) => {
      start ??= now;
      const p = Math.min((now - start) / 1700, 1);
      setT(1 - Math.pow(1 - p, 3));
      if (p < 1) raf = requestAnimationFrame(step);
    };
    raf = requestAnimationFrame(step);
    return () => cancelAnimationFrame(raf);
  }, []);
  return t;
}

export default function Login({ onLogin }) {
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const t = useWeighing();
  const gross = 18500 * t;
  const tare = 7200 * t;

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError('');
    try {
      onLogin(await api.post('auth.php', { username, password }));
    } catch (err) {
      setError(err.message);
      setBusy(false);
    }
  }

  return (
    <div className="auth">
      <section className="auth-panel">
        <div className="brand-row">
          <Mark />
          <span className="brand-name">TimbangLumina</span>
        </div>
        <div className="auth-demo">
          <h1>Every truck weighed, every fee accounted for.</h1>
          <p>Net weight and fees are worked out on the server, so the ticket and the cash always agree.</p>
          <Readout gross={gross} tare={tare} net={gross - tare} />
        </div>
      </section>

      <main className="auth-form-wrap">
        <form className="auth-form" onSubmit={submit}>
          <h2>Sign in</h2>
          <p className="muted">Use the account the supervisor gave you.</p>

          {error && (
            <div className="banner error" role="alert">
              {error}
            </div>
          )}

          <label className="field">
            Username
            <input value={username} onChange={(e) => setUsername(e.target.value)} autoComplete="username" autoFocus required />
          </label>
          <label className="field">
            Password
            <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required />
          </label>
          <button className="btn primary block" disabled={busy}>
            {busy ? 'Signing in…' : 'Sign in'}
          </button>

          <section className="demo" aria-label="Demo accounts">
            <h3>Demo accounts</h3>
            <ul>
              {DEMO_ACCOUNTS.map((a) => (
                <li key={a.username}>
                  <span className="demo-role">{a.role}</span>
                  <span className="demo-cred">
                    <code>{a.username}</code> / <code>{a.password}</code>
                  </span>
                  <button
                    type="button"
                    className="btn quiet sm"
                    onClick={() => {
                      setUsername(a.username);
                      setPassword(a.password);
                    }}
                  >
                    Fill in
                  </button>
                </li>
              ))}
            </ul>
            <p className="muted">Sample data only.</p>
          </section>
        </form>
      </main>
    </div>
  );
}

export function Mark() {
  return (
    <svg className="mark" width="30" height="30" viewBox="0 0 30 30" aria-hidden="true">
      <rect width="30" height="30" rx="7" fill="#1d5c8a" />
      <path d="M7 11h16M15 8v14M10.5 22h9" stroke="#fff" strokeWidth="2" strokeLinecap="round" fill="none" />
      <path d="M7 11l-2.4 5.2h4.8zM23 11l-2.4 5.2h4.8z" fill="#ffb42e" />
    </svg>
  );
}