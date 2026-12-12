/**
 * OkayNAuto: global script, loaded on every page by the layouts.
 * Page-specific scripts live in ./pages and are loaded per view with @vite.
 */
import * as bootstrap from 'bootstrap';
import 'bootstrap-icons/font/bootstrap-icons.css';
import '@fontsource-variable/inter';

import { initCharts } from './components/charts';
import { initConfirmDialog } from './components/confirm-dialog';
import { initHashTabs } from './components/hash-tabs';
import { initPasswordToggles } from './components/password-toggle';
import { initPrintOnLoad } from './components/print-on-load';
import { initReopenModal } from './components/reopen-modal';

window.bootstrap = bootstrap;

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));

  initConfirmDialog();
  initHashTabs();
  initPasswordToggles();
  initCharts();
  initReopenModal();
  initPrintOnLoad();
});
