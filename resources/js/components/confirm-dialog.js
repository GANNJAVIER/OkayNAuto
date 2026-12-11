/**
 * The one confirmation dialog (#ona-confirm, resources/views/partials/confirm-modal.blade.php).
 *
 *  - [data-confirm-action]  a button that posts the dialog's own form to that action, with
 *                           data-confirm-title/-message/-button/-variant/-method, an optional
 *                           reason (data-confirm-reason) and typed word (data-confirm-phrase)
 *  - [data-confirm]         on a form or a submit button: the form is sent only after the
 *                           dialog is confirmed (a button's settings win over its form's)
 *
 *  - askConfirm({ title, message, button, variant }) for page scripts: resolves true when
 *                           confirmed, false when the dialog is closed (e.g. "Clear the cart?")
 *
 * After a failed submit (a missing reason or wrong word) the dialog reopens for the same action.
 */
import { Modal } from 'bootstrap';

let ask = null;

export function askConfirm(options) {
  return new Promise((resolve) => (ask ? ask(options, resolve) : resolve(false)));
}

export function initConfirmDialog() {
  const modalEl = document.getElementById('ona-confirm');
  if (!modalEl) return;

  const modal = Modal.getOrCreateInstance(modalEl);
  const form = modalEl.querySelector('form');
  const field = (name) => modalEl.querySelector(`[data-confirm-field="${name}"]`);
  const button = field('button');
  const textarea = field('reason').querySelector('textarea');
  const phraseInput = field('phrase').querySelector('input');
  let phrase = '';
  let pending = null; // { form, submitter } in form mode, { resolve } for askConfirm()

  const updateButton = () => {
    button.disabled = phrase !== '' && phraseInput.value.trim() !== phrase;
  };

  const show = ({ title, message, buttonLabel, variant }) => {
    modalEl.querySelector('.modal-title').textContent = title || 'Are you sure?';
    field('message').textContent = message || '';
    field('icon').className = `ona-stat__icon flex-shrink-0 bg-${variant}-subtle text-${variant}`;
    button.textContent = buttonLabel || 'Confirm';
    button.className = `btn btn-${variant}`;
    updateButton();
    modal.show();
  };

  // Mode 1: the dialog's own form posts to the trigger's action.
  const openAction = (trigger, { keepValues = false } = {}) => {
    const data = trigger.dataset;
    pending = null;
    button.type = 'submit';

    form.action = data.confirmAction;
    field('action-input').value = data.confirmAction;
    field('method').value = data.confirmMethod || 'POST';

    field('reason').hidden = !('confirmReason' in data);
    textarea.required = !field('reason').hidden;

    phrase = data.confirmPhrase || '';
    field('phrase').hidden = phrase === '';
    field('phrase').querySelector('label').textContent = `Type ${phrase} to confirm`;
    phraseInput.placeholder = phrase;

    if (!keepValues) {
      textarea.value = '';
      phraseInput.value = '';
      modalEl.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    }

    show({ title: data.confirmTitle, message: data.confirmMessage, buttonLabel: data.confirmButton, variant: data.confirmVariant || 'danger' });
  };

  // Mode 2: confirm, then send the page's own form as it is.
  const openForm = (target, submitter) => {
    const setting = (name) => submitter?.dataset?.[name] ?? target.dataset[name];
    pending = { form: target, submitter };
    button.type = 'button';
    phrase = '';
    field('reason').hidden = true;
    field('phrase').hidden = true;
    textarea.required = false;

    show({
      title: setting('confirmTitle'),
      message: setting('confirm'),
      buttonLabel: setting('confirmButton') || submitter?.textContent.trim(),
      variant: setting('confirmVariant') || 'primary',
    });
  };

  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-confirm-action]');
    if (trigger) openAction(trigger);
  });

  document.addEventListener('submit', (event) => {
    const target = event.target;
    if (target === form || target.dataset.confirmed) return;
    const submitter = event.submitter;
    if (!('confirm' in (submitter?.dataset ?? {})) && !('confirm' in target.dataset)) return;

    event.preventDefault();
    openForm(target, submitter);
  });

  // Mode 3: a page script asks and waits for the answer.
  ask = (options, resolve) => {
    pending = { resolve };
    button.type = 'button';
    phrase = '';
    field('reason').hidden = true;
    field('phrase').hidden = true;
    textarea.required = false;
    show({ title: options.title, message: options.message, buttonLabel: options.button, variant: options.variant || 'primary' });
  };

  modalEl.addEventListener('hidden.bs.modal', () => {
    pending?.resolve?.(false); // closed without confirming
    pending = null;
  });

  button.addEventListener('click', () => {
    if (!pending) return; // mode 1: the button submits the dialog's form
    if (pending.resolve) {
      const { resolve } = pending;
      pending = null;
      modal.hide();
      resolve(true);
      return;
    }
    const { form: target, submitter } = pending;
    pending = null;
    target.dataset.confirmed = '1';
    modal.hide();
    target.requestSubmit(submitter && submitter.form === target ? submitter : undefined);
    delete target.dataset.confirmed; // if the browser's own checks stopped it, ask again next time
  });

  phraseInput.addEventListener('input', updateButton);

  // After a failed submit (e.g. missing reason), reopen for the same action.
  const previous = field('action-input').value;
  if (previous && modalEl.querySelector('.is-invalid')) {
    const trigger = [...document.querySelectorAll('[data-confirm-action]')].find((el) => el.dataset.confirmAction === previous);
    if (trigger) openAction(trigger, { keepValues: true });
  }
}
