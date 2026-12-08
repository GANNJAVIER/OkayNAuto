/**
 * Ask for confirmation before submitting sensitive forms.
 * Usage: <form data-confirm="Cancel this sale?">
 * or on one submit button: <button type="submit" data-confirm="Finish this count?">
 * (a button's message wins over its form's).
 */
export function initConfirmations() {
  document.addEventListener('submit', (event) => {
    const message = event.submitter?.dataset?.confirm ?? event.target.dataset?.confirm;
    if (message && !window.confirm(message)) {
      event.preventDefault();
    }
  });
}
