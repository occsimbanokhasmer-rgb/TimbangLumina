import { useCallback, useEffect, useState } from 'react';
import { api } from './api.js';
import Icon from './components/Icon.jsx';
import { ToastProvider } from './components/Toast.jsx';
import Login, { Mark } from './pages/Login.jsx';
import Today from './pages/Today.jsx';
import Tickets from './pages/Tickets.jsx';
import Resource from './pages/Resource.jsx';
import Daily from './pages/Daily.jsx';
import Users from './pages/Users.jsx';

const NAV = [
  ['today', 'Today', 'today'],
  ['tickets', 'Tickets', 'ticket'],
  ['trucks', 'Trucks', 'truck'],
  ['customers', 'Customers', 'people'],
  ['daily', 'Daily totals', 'chart'],
];

// Only supervisors see this tab (the PHP API checks the role too).
const STAFF_TAB = ['staff', 'Staff', 'staff'];

const TRUCK_FIELDS = [
  { key: 'plate_number', label: 'Plate number', required: true },
  { key: 'owner_name', label: 'Owner', required: true },
];

const CUSTOMER_FIELDS = [
  { key: 'name', label: 'Name', required: true },
  { key: 'contact_number', label: 'Contact number' },
  { key: 'address', label: 'Address' },
];

export default function App() {
  const [user, setUser] = useState(undefined); // undefined = checking, false = signed out
  const [tab, setTab] = useState('today');
  const [openNew, setOpenNew] = useState(false);

  useEffect(() => {
    api
      .get('auth.php')
      .then(setUser)
      .catch(() => setUser(false));
  }, []);

  const clearOpenNew = useCallback(() => setOpenNew(false), []);

  async function logout() {
    try {
      await api.post('auth.php?action=logout');
    } catch {
      /* the session may already be gone; sign out on screen anyway */
    } finally {
      setUser(false);
      setTab('today');
    }
  }

  function newTicket() {
    setTab('tickets');
    setOpenNew(true);
  }

  if (user === undefined) return <p className="boot">Loading…</p>;
  if (!user) {
    return (
      <ToastProvider>
        <Login onLogin={setUser} />
      </ToastProvider>
    );
  }

  return (
    <ToastProvider>
      <div className="shell">
        <aside className="side">
          <div className="brand-row">
            <Mark />
            <span className="brand-name">TimbangLumina</span>
          </div>

          <nav className="side-nav" aria-label="Main">
            {(user.role === 'supervisor' ? [...NAV, STAFF_TAB] : NAV).map(([id, label, icon]) => (
              <button
                key={id}
                className={tab === id ? 'navlink active' : 'navlink'}
                aria-current={tab === id ? 'page' : undefined}
                onClick={() => setTab(id)}
              >
                <Icon name={icon} />
                <span>{label}</span>
              </button>
            ))}
          </nav>

          <div className="side-user">
            <div className="who">
              <span className="who-name">{user.name}</span>
              <span className="who-role">{user.role}</span>
            </div>
            <button className="btn ghost" onClick={logout} aria-label="Sign out">
              <Icon name="logout" />
              <span className="logout-text">Sign out</span>
            </button>
          </div>
        </aside>

        <main className="main">
          {tab === 'today' && <Today user={user} onNewTicket={newTicket} onOpenTickets={() => setTab('tickets')} />}
          {tab === 'tickets' && <Tickets user={user} openNew={openNew} onOpenedNew={clearOpenNew} />}
          {tab === 'trucks' && <Resource title="Trucks" noun="truck" endpoint="trucks.php" fields={TRUCK_FIELDS} />}
          {tab === 'customers' && <Resource title="Customers" noun="customer" endpoint="customers.php" fields={CUSTOMER_FIELDS} />}
          {tab === 'daily' && <Daily user={user} />}
          {tab === 'staff' && user.role === 'supervisor' && <Users user={user} />}
        </main>
      </div>
    </ToastProvider>
  );
}