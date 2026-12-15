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
import { initPageLoader } from './components/page-loader';
import { initPasswordToggles } from './components/password-toggle';
import { initReopenModal } from './components/reopen-modal';
import { initInputFilters } from './components/input-filters';
import { initCheckNumbers } from './components/check-number';

window.bootstrap = bootstrap;

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));

  initPageLoader();
  initConfirmDialog();
  initHashTabs();
  initPasswordToggles();
  initCharts();
  initReopenModal();
  initInputFilters();
  initCheckNumbers();
});
