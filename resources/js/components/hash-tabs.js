/**
 * Tabs that remember the open tab in the URL (#invoices), so a reload or a
 * shared link opens the same tab.
 * Usage: <ul class="nav nav-tabs" data-hash-tabs> with buttons whose
 * data-bs-target is "#pane-<id>"; a link with data-show-tab="<id>" opens one.
 * A page with a failed form picks its own tab (server-side), so the URL is
 * not followed then.
 */
import { Tab } from 'bootstrap';

export function initHashTabs() {
  document.querySelectorAll('[data-hash-tabs]').forEach((nav) => {
    const show = (id) => {
      const button = nav.querySelector(`[data-bs-target="#pane-${id}"]`);
      if (button) Tab.getOrCreateInstance(button).show();
      return button;
    };

    if (window.location.hash && !document.querySelector('.is-invalid')) show(window.location.hash.slice(1));

    nav.addEventListener('shown.bs.tab', (event) => {
      const id = event.target.dataset.bsTarget.replace('#pane-', '');
      window.history.replaceState(null, '', `#${id}`);
    });

    document.addEventListener('click', (event) => {
      const link = event.target.closest('[data-show-tab]');
      if (!link || !show(link.dataset.showTab)) return;
      event.preventDefault();
      link.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  });
}
