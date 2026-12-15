// The check number follows the payment method chosen in the same form:
// Check → the number is required; Cash → the box is cleared and locked
// (a locked box is not sent, and the server refuses a number for cash too).
// Usage: <input name="reference_no" data-check-number> in a form with <select name="method">.

export function initCheckNumbers() {
  document.querySelectorAll('[data-check-number]').forEach((input) => {
    const method = input.form?.querySelector('select[name="method"]');
    if (!method) return;

    const label = input.form.querySelector(`label[for="${input.id}"]`);
    const star = Object.assign(document.createElement('span'), { className: 'text-danger', textContent: '*' });
    let typed = input.value; // brought back if Check is chosen again

    const apply = () => {
      const isCheck = method.value === 'check';
      if (!isCheck && input.value !== '') typed = input.value;
      input.disabled = !isCheck;
      input.required = isCheck;
      input.value = isCheck ? input.value || typed : '';
      input.placeholder = isCheck ? 'e.g. 0001234' : 'Not used for cash';
      if (label) {
        if (isCheck && !star.isConnected) label.append(star);
        if (!isCheck) star.remove();
      }
    };

    method.addEventListener('change', apply);
    apply();
  });
}
