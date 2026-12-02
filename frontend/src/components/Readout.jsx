const fmt = (n) =>
  Number.isFinite(n)
    ? n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
    : '—';

// The scale display: gross and tare on one line, net underneath.
export default function Readout({ gross, tare, net, warn = false }) {
  return (
    <div className={warn ? 'readout warn' : 'readout'} role="group" aria-label="Scale readout">
      <div className="ro-pair">
        <div>
          <span className="ro-label">Gross</span>
          <span className="ro-digits">
            {fmt(gross)}
            <i>kg</i>
          </span>
        </div>
        <div>
          <span className="ro-label">Tare</span>
          <span className="ro-digits">
            {fmt(tare)}
            <i>kg</i>
          </span>
        </div>
      </div>
      <div className="ro-net">
        <span className="ro-label">Net</span>
        <span className="ro-digits big">
          {fmt(net)}
          <i>kg</i>
        </span>
      </div>
    </div>
  );
}