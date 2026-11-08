import { useEffect, useState } from 'react';
import { api } from './api.js';

export default function Requests() {
  const [rows, setRows] = useState([]);
  const [name, setName] = useState('');
  const [purpose, setPurpose] = useState('');

  async function load() {
    setRows(await api.get('requests.php'));       // READ
  }

  useEffect(() => { load(); }, []);               // run once when page opens

  async function submit(e) {
    e.preventDefault();                           // stop the page reloading
    await api.post('requests.php', { name, purpose });   // ADD
    setName('');
    setPurpose('');
    load();                                       // refresh the list
  }

  return (
    <div>
      <form onSubmit={submit}>
        <input placeholder="Name" value={name}
               onChange={(e) => setName(e.target.value)} />
        <input placeholder="Purpose" value={purpose}
               onChange={(e) => setPurpose(e.target.value)} />
        <button type="submit">Add</button>
      </form>

      <ul>
        {rows.map((r) => (
          <li key={r.id}>{r.name}: {r.purpose}</li>
        ))}
      </ul>
    </div>
  );
}