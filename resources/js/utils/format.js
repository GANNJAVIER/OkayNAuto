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

/**
 * Escape text before putting it into HTML (text or attributes), e.g. Wiper Blade 22".
 * Prefer textContent; use this only when building markup from a template.
 */
export function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}
