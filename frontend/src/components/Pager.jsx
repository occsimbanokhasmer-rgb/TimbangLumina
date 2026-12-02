export default function Pager({ page, pages, total, noun = 'record', onPage }) {
  const last = Math.max(pages, 1);
  return (
    <div className="pager">
      <span>
        {total} {noun}
        {total === 1 ? '' : 's'}
      </span>
      <div className="pager-nav">
        <button type="button" className="btn sm" disabled={page <= 1} onClick={() => onPage(page - 1)}>
          Previous
        </button>
        <span className="pageno">
          Page {page} of {last}
        </span>
        <button type="button" className="btn sm" disabled={page >= last} onClick={() => onPage(page + 1)}>
          Next
        </button>
      </div>
    </div>
  );
}