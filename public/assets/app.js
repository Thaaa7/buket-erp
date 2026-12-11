document.addEventListener('DOMContentLoaded', () => {
  const menu = document.getElementById('mobile-menu');
  const sidebar = document.getElementById('sidebar');
  if (menu && sidebar) menu.addEventListener('click', () => sidebar.classList.toggle('open'));
  const notif = document.querySelector('.notif');
  if (notif) {
    document.addEventListener('click', event => { if (notif.open && !notif.contains(event.target)) notif.open = false; });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && notif.open) { notif.open = false; notif.querySelector('summary').focus(); } });
  }
  document.querySelectorAll('[data-dismiss-alert]').forEach(button => button.addEventListener('click', () => button.closest('.alert')?.remove()));
  document.querySelectorAll('[data-search-table]').forEach(input => {
    input.addEventListener('input', () => {
      const table = document.querySelector(input.dataset.searchTable);
      if (!table) return;
      const q = input.value.toLowerCase();
      table.querySelectorAll('tbody tr').forEach(row => row.style.display = row.innerText.toLowerCase().includes(q) ? '' : 'none');
    });
  });
  document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirm || 'Yakin ingin melanjutkan tindakan ini?')) event.preventDefault();
  }));

  const typeRadios = document.querySelectorAll('[name="order_type"]');
  const catalogBlock = document.querySelector('[data-order-block="catalog"]');
  const customBlock = document.querySelector('[data-order-block="custom"]');
  const paymentRadios = document.querySelectorAll('[name="payment_method"]');
  const paymentAmount = document.querySelector('[name="initial_payment"]');
  const catalogProduct = document.querySelector('#catalog-product');
  const catalogQuantity = document.querySelector('#catalog-quantity');

  function formatIDR(value) { return 'Rp ' + Math.round(Number(value) || 0).toLocaleString('id-ID'); }
  function setBlockEnabled(block, enabled) {
    if (!block) return;
    block.hidden = !enabled;
    block.querySelectorAll('input,select,textarea,button').forEach(el => {
      if (el.type === 'radio' || el.type === 'checkbox') el.disabled = !enabled;
      else if (!el.hasAttribute('data-always-enabled')) el.disabled = !enabled;
    });
  }
  function calculateCatalogTotal() {
    if (!catalogProduct) return;
    const option = catalogProduct.selectedOptions[0];
    const price = Number(option?.dataset.price || 0);
    const quantity = Math.max(1, Number(catalogQuantity?.value || 1));
    const priceEl = document.querySelector('[data-catalog-price]');
    const totalEl = document.querySelector('[data-catalog-total]');
    if (priceEl) priceEl.textContent = formatIDR(price);
    if (totalEl) totalEl.textContent = formatIDR(price * quantity);
    updatePaymentHint(price * quantity);
  }
  function calculateCustomTotal() {
    if (!customBlock) return;
    let total = 0;
    customBlock.querySelectorAll('[data-component-row]').forEach(row => {
      const select = row.querySelector('select[name*="material_id"]');
      const input = row.querySelector('input[name*="quantity"]');
      const price = Number(select?.selectedOptions[0]?.dataset.price || 0);
      total += price * Number(input?.value || 0);
      const target = row.querySelector('[data-line-total]');
      if (target) target.textContent = Math.round(price * Number(input?.value || 0)).toLocaleString('id-ID');
    });
    const feeSelect = customBlock.querySelector('[name="service_fee_id"]');
    total += Number(feeSelect?.selectedOptions[0]?.dataset.fee || 0);
    const output = customBlock.querySelector('[data-custom-total]');
    if (output) output.textContent = formatIDR(total);
    updatePaymentHint(total);
  }
  function updatePaymentHint(total) {
    if (!paymentAmount) return;
    const chosen = document.querySelector('[name="payment_method"]:checked')?.value || 'dp';
    paymentAmount.disabled = chosen === 'full';
    paymentAmount.required = chosen !== 'full';
    if (chosen === 'full') {
      paymentAmount.placeholder = 'Pembayaran penuh otomatis memakai total';
    } else {
      const isCustom = document.querySelector('[name="order_type"]:checked')?.value === 'custom';
      paymentAmount.placeholder = isCustom ? 'DP minimal 50%: ' + formatIDR(total / 2) : 'Masukkan nominal DP';
    }
  }
  function syncOrderType() {
    const type = document.querySelector('[name="order_type"]:checked')?.value || 'catalog';
    setBlockEnabled(catalogBlock, type === 'catalog');
    setBlockEnabled(customBlock, type === 'custom');
    calculateCatalogTotal();
    calculateCustomTotal();
  }
  typeRadios.forEach(input => input.addEventListener('change', syncOrderType));
  paymentRadios.forEach(input => input.addEventListener('change', () => { calculateCatalogTotal(); calculateCustomTotal(); }));
  catalogProduct?.addEventListener('change', calculateCatalogTotal);
  catalogQuantity?.addEventListener('input', calculateCatalogTotal);

  const compBody = document.querySelector('[data-component-body]');
  const compTemplate = document.getElementById('component-row-template');
  const addComponent = document.querySelector('[data-add-component]');
  function wireComponentRow(row) {
    row.querySelectorAll('select,input').forEach(el => {
      el.addEventListener('change', calculateCustomTotal);
      el.addEventListener('input', calculateCustomTotal);
    });
    row.querySelector('[data-remove-component]')?.addEventListener('click', () => { row.remove(); calculateCustomTotal(); });
  }
  document.querySelectorAll('[data-component-row]').forEach(wireComponentRow);
  if (addComponent && compBody && compTemplate) addComponent.addEventListener('click', () => {
    const index = Number(compBody.dataset.nextIndex || compBody.children.length);
    const holder = document.createElement('tbody');
    holder.innerHTML = compTemplate.innerHTML.replaceAll('__INDEX__', String(index)).trim();
    const row = holder.firstElementChild;
    compBody.appendChild(row);
    compBody.dataset.nextIndex = String(index + 1);
    wireComponentRow(row);
    calculateCustomTotal();
  });
  document.querySelectorAll('[data-add-recipe-row]').forEach(button => button.addEventListener('click', () => {
    const body = document.querySelector(button.dataset.addRecipeRow);
    const template = document.querySelector(button.dataset.template);
    if (!body || !template) return;
    const index = Number(body.dataset.nextIndex || body.children.length);
    const holder = document.createElement('tbody');
    holder.innerHTML = template.innerHTML.replaceAll('__INDEX__', String(index)).trim();
    body.appendChild(holder.firstElementChild);
    body.dataset.nextIndex = String(index + 1);
  }));
  syncOrderType();
});
