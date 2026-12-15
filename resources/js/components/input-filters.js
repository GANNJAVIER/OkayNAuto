// Phone and TIN boxes take digits only (the server checks again).
// Phone: digits, with an optional leading +. TIN: digits, dashed as 000-000-000-000(00).
// Delegated on the document so rows added later (supplier agents) work too.

const formatTin = (value) => {
  const digits = value.replace(/\D/g, '').slice(0, 14);
  const groups = [digits.slice(0, 3), digits.slice(3, 6), digits.slice(6, 9), digits.slice(9)];
  return groups.filter((g) => g !== '').join('-');
};

const cleanPhone = (value) => {
  const plus = value.trimStart().startsWith('+') ? '+' : '';
  return plus + value.replace(/\D/g, '').slice(0, 13);
};

export function initInputFilters() {
  document.addEventListener('input', (event) => {
    const el = event.target;
    if (!(el instanceof HTMLInputElement)) return;
    const kind = el.dataset.input;
    if (kind !== 'phone' && kind !== 'tin') return;

    const next = kind === 'tin' ? formatTin(el.value) : cleanPhone(el.value);
    if (next !== el.value) {
      el.value = next;
      el.setSelectionRange(next.length, next.length);
    }
  });
}
