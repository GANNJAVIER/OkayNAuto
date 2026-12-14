/**
 * The loading screen (#ona-loader, resources/views/partials/page-loader.blade.php).
 *
 * The partial shows it until the page has loaded. Here it comes back when a link or
 * form opens another page of the site, and stays until that page arrives (pages that
 * read the large sales history can take a second or two). It waits a moment first,
 * so a fast page does not flash.
 *
 * Not shown for: new tabs, downloads and exports (the page never changes), links to
 * a spot on the same page, modifier-key clicks, forms or submits cancelled by a
 * script (e.g. the confirm dialog), and anything with data-no-loader.
 */
const DELAY = 150; // ms before showing
const SAFETY = 30000; // ms: never cover the page longer than this

const SKIP_PATH = /\/(export|download)(\/|$|\?)/;

export function initPageLoader() {
  const loader = document.getElementById('ona-loader');
  if (!loader) return;

  let timer = null;
  let safety = null;

  const hide = () => {
    clearTimeout(timer);
    clearTimeout(safety);
    loader.classList.add('is-hidden');
  };

  const show = () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
      loader.classList.remove('is-hidden');
      safety = setTimeout(hide, SAFETY);
    }, DELAY);
  };

  // Opens another page of this site in this tab?
  const leavesPage = (url, target) => {
    if (target && target !== '_self') return false;
    if (url.origin !== window.location.origin) return false;
    if (SKIP_PATH.test(url.pathname)) return false;
    const samePage = url.pathname === window.location.pathname && url.search === window.location.search;
    return !(samePage && url.hash); // a jump to #section on this page
  };

  document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0) return;
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    if (link.hasAttribute('download') || 'noLoader' in link.dataset || link.dataset.bsToggle) return;
    const href = link.getAttribute('href');
    if (href.startsWith('#') || href.startsWith('javascript:')) return;

    // Checked after the click: a page script may have cancelled it.
    setTimeout(() => {
      if (!event.defaultPrevented && leavesPage(new URL(link.href, window.location.href), link.target)) show();
    });
  });

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if ('noLoader' in form.dataset || 'noLoader' in (event.submitter?.dataset ?? {})) return;
    const action = event.submitter?.getAttribute('formaction') || form.action;
    const target = event.submitter?.getAttribute('formtarget') || form.target;

    setTimeout(() => {
      if (!event.defaultPrevented && leavesPage(new URL(action, window.location.href), target)) show();
    });
  });

  // Back/forward from the browser's cache: the old page comes back with the loader up.
  window.addEventListener('pageshow', hide);
}
