/**
 * Shared formatting helpers (mirror App\Support\Format on the server).
 */
const pesoFormatter = (digits) =>
  new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP',
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
  });

export function formatPeso(value, digits = 2) {
  return pesoFormatter(digits).format(Number(value) || 0);
}
