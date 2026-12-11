/**
 * OkayNAuto: global script, loaded on every page by the layouts.
 * Page-specific scripts live in ./pages and are loaded per view with @vite.
 */
import * as bootstrap from 'bootstrap';
import 'bootstrap-icons/font/bootstrap-icons.css';

import { initCharts } from './components/charts';
import { initConfirmations } from './components/confirm';
import { initPasswordToggles } from './components/password-toggle';
import { initReopenModal } from './components/reopen-modal';

window.bootstrap = bootstrap;

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));

  initConfirmations();
  initPasswordToggles();
  initCharts();
  initReopenModal();
});
