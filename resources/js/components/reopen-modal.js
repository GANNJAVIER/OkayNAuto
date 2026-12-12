/**
 * Reopen the modal whose form failed validation, so its errors are visible.
 * Usage: put <input type="hidden" name="_modal" value="my-modal"> in the modal's
 * form, and <div hidden data-reopen-modal="{{ old('_modal') }}"></div> on the page.
 * Confirm dialogs (ids ending in "-confirm") are left to their page scripts,
 * which reopen them for the right action.
 */
import { Modal } from 'bootstrap';

export function initReopenModal() {
  const id = document.querySelector('[data-reopen-modal]')?.dataset.reopenModal;
  if (!id || id.endsWith('-confirm')) return;

  const modalEl = document.getElementById(id);
  if (modalEl && modalEl.querySelector('.is-invalid')) {
    Modal.getOrCreateInstance(modalEl).show();
  }
}
