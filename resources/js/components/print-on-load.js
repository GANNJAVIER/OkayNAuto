/**
 * A paged list's Print button opens the same list with every row and
 * ?print=1 (App\Support\Pages::printUrl()). Open the print dialog once the
 * page has loaded, then drop ?print=1 from the address so a reload or a
 * bookmark does not print again.
 */
export function initPrintOnLoad() {
  const url = new URL(window.location.href);
  if (url.searchParams.get('print') !== '1') return;

  window.addEventListener('load', () => {
    window.print();
  }, { once: true });
  url.searchParams.delete('print');
  window.history.replaceState(null, '', url);
}
