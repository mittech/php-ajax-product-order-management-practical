/**
 * Order Builder, Drag-and-Drop Target, Live Summary, and Create/Update Order module.
 */

import {
    apiRequest,
    escapeHtml,
    formatCurrency,
    setButtonLoading,
    showToast,
} from './api.js';

const MAX_QTY = 100000;

const state = {
    mode: 'create', // 'create' | 'edit'
    editingOrderId: null,
    editingOrderNumber: null,
    items: [], // { key, productId, orderItemId, productName, unitPrice, quantity, isInvalidQty }
    isSubmitting: false,
};

let dragDepth = 0;
let productLookup = null;
let orderSavedCallback = null;
let editStateCallback = null;

/**
 * Return the currently edited order ID, or null if in new-order mode.
 *
 * @returns {number|null}
 */
export function getEditingOrderId() {
    return state.mode === 'edit' ? state.editingOrderId : null;
}

/**
 * Add a catalog product to the Order Builder, incrementing quantity if already present.
 *
 * @param {{ id: number, name: string, price: number }} product
 */
export function addProductToOrder(product) {
    if (!product || !product.id) {
        return;
    }

    hideBannerError();

    const existing = state.items.find((item) => item.productId === Number(product.id));
    if (existing) {
        if (existing.quantity >= MAX_QTY) {
            showToast(`Maximum quantity (${MAX_QTY}) reached for "${existing.productName}".`, 'error');
            return;
        }
        existing.quantity += 1;
        existing.isInvalidQty = false;
        renderOrderBuilder();
        showToast(`Increased "${existing.productName}" quantity to ${existing.quantity}.`, 'info');
        return;
    }

    state.items.push({
        key: `prod-${product.id}`,
        productId: Number(product.id),
        orderItemId: null,
        productName: String(product.name),
        unitPrice: Number(product.price),
        quantity: 1,
        isInvalidQty: false,
    });

    renderOrderBuilder();
}

/**
 * Load an existing order and its item snapshots into the Order Builder for editing.
 *
 * @param {object} order
 * @param {Array<object>} items
 */
export function loadOrderForEditing(order, items) {
    hideBannerError();

    state.mode = 'edit';
    state.editingOrderId = Number(order.id);
    state.editingOrderNumber = String(order.order_number);
    state.items = items.map((item) => ({
        key: item.product_id ? `prod-${item.product_id}` : `item-${item.id}`,
        productId: item.product_id !== null ? Number(item.product_id) : null,
        orderItemId: Number(item.id),
        productName: String(item.product_name),
        unitPrice: Number(item.unit_price),
        quantity: Number(item.quantity),
        isInvalidQty: false,
    }));

    renderOrderBuilder();
    notifyEditStateChanged();

    const card = document.querySelector('.order-builder-card');
    if (card) {
        card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

/**
 * Reset the Order Builder back to clean "New Order" mode.
 */
export function resetOrderBuilder() {
    hideBannerError();
    state.mode = 'create';
    state.editingOrderId = null;
    state.editingOrderNumber = null;
    state.items = [];
    renderOrderBuilder();
    notifyEditStateChanged();
}

/**
 * Initialize Order Builder DOM listeners and drag-and-drop handlers.
 */
export function initOrderBuilder({ getProductById, onOrderSaved, onEditStateChanged }) {
    productLookup = getProductById;
    orderSavedCallback = onOrderSaved;
    editStateCallback = onEditStateChanged;

    const dropZone = document.getElementById('order-drop-zone');
    const tbody = document.getElementById('order-items-tbody');
    const submitBtn = document.getElementById('submit-order-btn');
    const clearBtn = document.getElementById('clear-order-btn');
    const cancelEditBtn = document.getElementById('cancel-edit-btn');

    // Drag-and-drop target events
    dropZone.addEventListener('dragenter', (event) => {
        event.preventDefault();
        dragDepth += 1;
        dropZone.classList.add('drag-over');
    });

    dropZone.addEventListener('dragover', (event) => {
        event.preventDefault();
        if (event.dataTransfer) {
            event.dataTransfer.dropEffect = 'copy';
        }
        dropZone.classList.add('drag-over');
    });

    dropZone.addEventListener('dragleave', () => {
        dragDepth = Math.max(0, dragDepth - 1);
        if (dragDepth === 0) {
            dropZone.classList.remove('drag-over');
        }
    });

    dropZone.addEventListener('drop', (event) => {
        event.preventDefault();
        dragDepth = 0;
        dropZone.classList.remove('drag-over');

        const rawId = event.dataTransfer ? event.dataTransfer.getData('text/plain') : '';
        const productId = Number(rawId);
        if (!productId || typeof productLookup !== 'function') {
            return;
        }

        const product = productLookup(productId);
        if (product) {
            addProductToOrder(product);
        }
    });

    // Prevent decimal/sign/scientific notation keys inside quantity inputs
    tbody.addEventListener('keydown', (event) => {
        if (!event.target.classList.contains('qty-input')) {
            return;
        }
        if (['.', '-', '+', 'e', 'E'].includes(event.key)) {
            event.preventDefault();
        }
    });

    // Live quantity typing without losing focus
    tbody.addEventListener('input', (event) => {
        if (!event.target.classList.contains('qty-input')) {
            return;
        }

        const input = event.target;
        const row = input.closest('tr');
        if (!row) {
            return;
        }

        const itemKey = row.dataset.itemKey;
        const item = state.items.find((entry) => entry.key === itemKey);
        if (!item) {
            return;
        }

        const rawValue = input.value.trim();
        const isWholePositive = /^[1-9]\d*$/.test(rawValue);
        const parsedQty = isWholePositive ? Number(rawValue) : NaN;
        const stepper = row.querySelector('.qty-stepper');
        const errorText = row.querySelector('.qty-error-text');
        const rowTotalEl = row.querySelector('.row-total-cell');

        if (!isWholePositive || parsedQty < 1 || parsedQty > MAX_QTY) {
            item.isInvalidQty = true;
            stepper.classList.add('is-invalid');
            input.setAttribute('aria-invalid', 'true');
            errorText.textContent = `Enter 1–${MAX_QTY}`;
            errorText.classList.remove('hidden');
            updateSummaryAndControls();
            return;
        }

        item.quantity = parsedQty;
        item.isInvalidQty = false;
        stepper.classList.remove('is-invalid');
        input.removeAttribute('aria-invalid');
        errorText.textContent = '';
        errorText.classList.add('hidden');

        rowTotalEl.textContent = formatCurrency(item.unitPrice * item.quantity);
        hideBannerError();
        updateSummaryAndControls();
    });

    // Quantity stepper (+/-) and Remove button delegation
    tbody.addEventListener('click', (event) => {
        const row = event.target.closest('tr');
        if (!row) {
            return;
        }

        const itemKey = row.dataset.itemKey;
        const itemIndex = state.items.findIndex((entry) => entry.key === itemKey);
        if (itemIndex === -1) {
            return;
        }

        const item = state.items[itemIndex];

        if (event.target.closest('.qty-decrease-btn')) {
            if (item.isInvalidQty) {
                item.quantity = 1;
                item.isInvalidQty = false;
            } else if (item.quantity > 1) {
                item.quantity -= 1;
            }
            renderOrderBuilder();
            return;
        }

        if (event.target.closest('.qty-increase-btn')) {
            if (item.isInvalidQty) {
                item.quantity = 1;
                item.isInvalidQty = false;
            } else if (item.quantity < MAX_QTY) {
                item.quantity += 1;
            }
            renderOrderBuilder();
            return;
        }

        if (event.target.closest('.remove-order-item-btn')) {
            state.items.splice(itemIndex, 1);
            hideBannerError();
            renderOrderBuilder();
        }
    });

    clearBtn.addEventListener('click', () => {
        if (state.items.length === 0) {
            return;
        }
        state.items = [];
        hideBannerError();
        renderOrderBuilder();
    });

    cancelEditBtn.addEventListener('click', () => {
        resetOrderBuilder();
        showToast('Editing cancelled. Switched back to New Order mode.', 'info');
    });

    submitBtn.addEventListener('click', handleSubmitOrder);

    renderOrderBuilder();
}

/**
 * Submit either a new order or an updated existing order via Fetch API.
 */
async function handleSubmitOrder() {
    if (state.isSubmitting) {
        return;
    }

    hideBannerError();

    if (state.items.length === 0) {
        showBannerError('Please add at least one product before submitting the order.');
        return;
    }

    if (state.items.some((item) => item.isInvalidQty || !Number.isInteger(item.quantity) || item.quantity < 1)) {
        showBannerError('Please fix invalid item quantities before submitting.');
        return;
    }

    const submitBtn = document.getElementById('submit-order-btn');
    const isEditMode = state.mode === 'edit';
    const endpoint = isEditMode ? 'orders/update.php' : 'orders/create.php';

    const payload = isEditMode
        ? {
              order_id: state.editingOrderId,
              items: state.items.map((item) => ({
                  product_id: item.productId,
                  order_item_id: item.orderItemId,
                  quantity: item.quantity,
              })),
          }
        : {
              items: state.items.map((item) => ({
                  product_id: item.productId,
                  quantity: item.quantity,
              })),
          };

    state.isSubmitting = true;
    setButtonLoading(submitBtn, true, isEditMode ? 'Updating...' : 'Saving...');

    try {
        const response = await apiRequest(endpoint, {
            method: 'POST',
            json: payload,
        });

        const orderNum = response.data?.order_number || '';
        const grandTotal = response.data?.grand_total;
        const detailText =
            orderNum && grandTotal !== undefined
                ? ` (${orderNum} — ${formatCurrency(grandTotal)})`
                : '';

        showToast(`${response.message}${detailText}`, 'success');
        resetOrderBuilder();

        if (typeof orderSavedCallback === 'function') {
            await orderSavedCallback();
        }
    } catch (error) {
        const message = extractErrorMessage(error);
        showBannerError(message);
        showToast(message, 'error');
    } finally {
        state.isSubmitting = false;
        setButtonLoading(submitBtn, false);
        updateModeUI();
        updateSummaryAndControls();
    }
}

/**
 * Render the Order Builder table, mode indicators, and summary totals.
 */
function renderOrderBuilder() {
    const emptyEl = document.getElementById('order-builder-empty');
    const tableWrapper = document.getElementById('order-items-table-wrapper');
    const tbody = document.getElementById('order-items-tbody');

    updateModeUI();

    if (state.items.length === 0) {
        tbody.innerHTML = '';
        emptyEl.classList.remove('hidden');
        tableWrapper.classList.add('hidden');
        updateSummaryAndControls();
        return;
    }

    emptyEl.classList.add('hidden');
    tableWrapper.classList.remove('hidden');

    tbody.innerHTML = state.items
        .map((item) => {
            const rowTotal = item.unitPrice * item.quantity;
            const snapshotTag =
                state.mode === 'edit' && item.orderItemId !== null
                    ? '<span class="snapshot-tag" title="Saved unit price snapshot">Snapshot</span>'
                    : '';

            return `
                <tr data-item-key="${escapeHtml(item.key)}">
                    <td>
                        <strong>${escapeHtml(item.productName)}</strong>
                        ${snapshotTag}
                    </td>
                    <td class="text-right tabular-nums">${escapeHtml(formatCurrency(item.unitPrice))}</td>
                    <td class="text-center">
                        <div class="qty-control">
                            <div class="qty-stepper ${item.isInvalidQty ? 'is-invalid' : ''}">
                                <button type="button" class="qty-step-btn qty-decrease-btn" aria-label="Decrease quantity for ${escapeHtml(item.productName)}">&minus;</button>
                                <input
                                    type="number"
                                    class="qty-input"
                                    min="1"
                                    max="${MAX_QTY}"
                                    step="1"
                                    value="${item.quantity}"
                                    aria-label="Quantity for ${escapeHtml(item.productName)}"
                                >
                                <button type="button" class="qty-step-btn qty-increase-btn" aria-label="Increase quantity for ${escapeHtml(item.productName)}">&plus;</button>
                            </div>
                            <span class="qty-error-text ${item.isInvalidQty ? '' : 'hidden'}"></span>
                        </div>
                    </td>
                    <td class="text-right tabular-nums row-total-cell">${escapeHtml(formatCurrency(rowTotal))}</td>
                    <td class="text-right">
                        <button
                            type="button"
                            class="btn btn-outline-danger btn-sm remove-order-item-btn"
                            aria-label="Remove ${escapeHtml(item.productName)} from order"
                        >
                            Remove
                        </button>
                    </td>
                </tr>
            `;
        })
        .join('');

    updateSummaryAndControls();
}

/**
 * Update header badge, subtitle, and action buttons for Create vs Edit mode.
 */
function updateModeUI() {
    const badge = document.getElementById('editing-order-badge');
    const subtitle = document.getElementById('order-builder-subtitle');
    const cancelBtn = document.getElementById('cancel-edit-btn');
    const submitBtn = document.getElementById('submit-order-btn');
    const submitLabel = submitBtn.querySelector('.btn-label');

    if (state.mode === 'edit') {
        badge.textContent = `Editing ${state.editingOrderNumber} (ID #${state.editingOrderId})`;
        badge.classList.remove('hidden');
        subtitle.textContent = 'Modify quantities, add new products, or remove items, then click Update Order.';
        cancelBtn.classList.remove('hidden');
        if (!state.isSubmitting && submitLabel) {
            submitLabel.textContent = 'Update Order';
        }
    } else {
        badge.textContent = '';
        badge.classList.add('hidden');
        subtitle.textContent = 'Drop products here or add from the catalog to build an order.';
        cancelBtn.classList.add('hidden');
        if (!state.isSubmitting && submitLabel) {
            submitLabel.textContent = 'Complete Order';
        }
    }
}

/**
 * Recompute summary values and enable/disable order action buttons.
 */
function updateSummaryAndControls() {
    const totalProductsEl = document.getElementById('summary-total-products');
    const totalItemsEl = document.getElementById('summary-total-items');
    const grandTotalEl = document.getElementById('summary-grand-total');
    const submitBtn = document.getElementById('submit-order-btn');
    const clearBtn = document.getElementById('clear-order-btn');

    const totalProducts = state.items.length;
    let totalItems = 0;
    let grandTotal = 0;
    let hasInvalidItem = false;

    for (const item of state.items) {
        if (item.isInvalidQty) {
            hasInvalidItem = true;
        } else {
            totalItems += item.quantity;
            grandTotal += item.unitPrice * item.quantity;
        }
    }

    totalProductsEl.textContent = String(totalProducts);
    totalItemsEl.textContent = String(totalItems);
    grandTotalEl.textContent = formatCurrency(grandTotal);

    clearBtn.disabled = state.items.length === 0 || state.isSubmitting;
    submitBtn.disabled = state.items.length === 0 || hasInvalidItem || state.isSubmitting;
}

function showBannerError(message) {
    const errorEl = document.getElementById('order-builder-error');
    errorEl.textContent = message;
    errorEl.classList.remove('hidden');
}

function hideBannerError() {
    const errorEl = document.getElementById('order-builder-error');
    errorEl.textContent = '';
    errorEl.classList.add('hidden');
}

function extractErrorMessage(error) {
    if (error.errors && typeof error.errors === 'object') {
        const firstError = Object.values(error.errors)[0];
        if (typeof firstError === 'string' && firstError.length > 0) {
            return firstError;
        }
    }
    return error.message || 'Unable to process order.';
}

function notifyEditStateChanged() {
    if (typeof editStateCallback === 'function') {
        editStateCallback(getEditingOrderId());
    }
}
