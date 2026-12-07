/**
 * Ask for confirmation before submitting sensitive forms.
 * Usage: <form data-confirm="Cancel this sale?">
 */
export function initConfirmations() {
  document.addEventListener('submit', (event) => {
    const message = event.target.dataset?.confirm;
    if (message && !window.confirm(message)) {
      event.preventDefault();
    }
  });
}
