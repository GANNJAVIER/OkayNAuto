/**
 * Product form: shows the selling price (cost + markup) and the profit per
 * unit as the cost or markup changes.
 * Mirrors App\Services\Inventory\ProductService::priceFor(): the server
 * works the price out again on save, so this is only a preview.
 */
import { formatPeso } from '../utils/format';

// Keep equal to ProductService::PRICE_ROUNDING.
const PRICE_ROUNDING = 5;

function initPricePreview(container) {
  const cost = container.querySelector('[data-price-cost]');
  const markup = container.querySelector('[data-price-markup]');
  const price = container.querySelector('[data-price-output]');
  const profit = container.querySelector('[data-profit-output]');

  const update = () => {
    const costValue = parseFloat(cost.value);
    const markupValue = parseInt(markup.value, 10);

    if (Number.isNaN(costValue) || Number.isNaN(markupValue)) {
      price.textContent = '—';
      profit.textContent = '—';
      return;
    }

    // Same steps as priceFor(): to centavos, then to the nearest ₱5 (halves go up).
    const exact = Math.round(costValue * (100 + markupValue)) / 100;
    const priceValue = Math.round(exact / PRICE_ROUNDING) * PRICE_ROUNDING;
    price.textContent = formatPeso(priceValue);
    profit.textContent = formatPeso(priceValue - costValue);
  };

  cost.addEventListener('input', update);
  markup.addEventListener('change', update);
}

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-price-form]').forEach(initPricePreview);
});
