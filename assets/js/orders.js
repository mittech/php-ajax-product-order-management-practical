/**
 * Completed Orders Listing & Application Bootstrap module.
 */

import {
    apiRequest,
    confirmAction,
    escapeHtml,
    formatCurrency,
    formatDateTime,
    showToast,
} from './api.js';
import { getProductById, initProducts, loadProducts } from './products.js';
import {
    addProductToOrder,
    getEditingOrderId,
    initOrderBuilder,
    loadOrderForEditing,
    resetOrderBuilder,
} from './order-builder.js';

let ordersCache = [];

/**
 * Fetch completed orders from the backend API and render the orders table.
 */
export async function loadOrders() {
    const loadingEl = document.getElementById('orders-loading');
    const emptyEl = document.getElementById('orders-empty');
    const tableWrapper = document.getElementById('orders-table-wrapper');
    const tbody = document.getElementById('orders-tbody');
    const countBadge = document.getElementById('orders-count-badge');

    loadingEl.classList.remove('hidden');
    emptyEl.classList.add('hidden');
    tableWrapper.classList.add('hidden');

    try {
        const response = await apiRequest('orders/list.php', { method: 'GET' });
        ordersCache = Array.isArray(response.data?.orders) ? response.data.orders : [];

        countBadge.textContent = `${ordersCache.length} ${ordersCache.length === 1 ? 'order' : 'orders'}`;

        if (ordersCache.length === 0) {
            tbody.innerHTML = '';
            emptyEl.classList.remove('hidden');
            return;
        }

        renderOrdersRows();
        tableWrapper.classList.remove('hidden');
    } catch (error) {
        showToast(error.message || 'Failed to load orders.', 'error');
        emptyEl.classList.remove('hidden');
    } finally {
        loadingEl.classList.add('hidden');
    }
}

/**
 * Render rows inside the Completed Orders table and highlight any order currently being edited.
 */
function renderOrdersRows() {
    const tbody = document.getElementById('orders-tbody');
    const editingId = getEditingOrderId();

    tbody.innerHTML = ordersCache
        .map((order) => {
            const isEditingThis = editingId === order.id;
            return `
                <tr class="${isEditingThis ? 'order-row-editing' : ''}" data-order-id="${order.id}">
                    <td>
                        <span class="order-number-badge">${escapeHtml(order.order_number)}</span>
                    </td>
                    <td class="text-right tabular-nums">${order.total_products}</td>
                    <td class="text-right tabular-nums">${order.total_quantity}</td>
                    <td class="text-right tabular-nums"><strong>${escapeHtml(formatCurrency(order.grand_total))}</strong></td>
                    <td>${escapeHtml(formatDateTime(order.created_at))}</td>
                    <td class="text-right">
                        <div class="action-group">
                            <button
                                type="button"
                                class="btn btn-outline-primary btn-sm edit-order-btn"
                                data-order-id="${order.id}"
                                ${isEditingThis ? 'disabled' : ''}
                            >
                                ${isEditingThis ? 'Editing' : 'Edit'}
                            </button>
                            <button
                                type="button"
                                class="btn btn-outline-danger btn-sm delete-order-btn"
                                data-order-id="${order.id}"
                                data-order-number="${escapeHtml(order.order_number)}"
                            >
                                Delete
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        })
        .join('');
}

/**
 * Initialize order listing table actions and bootstrap all application modules.
 */
function initOrders() {
    const tbody = document.getElementById('orders-tbody');

    tbody.addEventListener('click', async (event) => {
        const editBtn = event.target.closest('.edit-order-btn');
        if (editBtn) {
            const orderId = Number(editBtn.dataset.orderId);
            if (!orderId) {
                return;
            }

            editBtn.disabled = true;
            try {
                const response = await apiRequest(`orders/details.php?id=${encodeURIComponent(orderId)}`, {
                    method: 'GET',
                });

                const { order, items } = response.data;
                loadOrderForEditing(order, items);
                showToast(`Loaded ${order.order_number} into Order Builder.`, 'info');
            } catch (error) {
                showToast(error.message || 'Failed to load order details.', 'error');
                editBtn.disabled = false;
            }
            return;
        }

        const deleteBtn = event.target.closest('.delete-order-btn');
        if (deleteBtn) {
            const orderId = Number(deleteBtn.dataset.orderId);
            const orderNumber = deleteBtn.dataset.orderNumber || `#${orderId}`;
            if (!orderId) {
                return;
            }

            const confirmed = await confirmAction({
                title: 'Delete Order',
                message: `Are you sure you want to permanently delete order ${orderNumber}? This action cannot be undone.`,
                confirmLabel: 'Delete Order',
            });

            if (!confirmed) {
                return;
            }

            deleteBtn.disabled = true;
            try {
                const response = await apiRequest('orders/delete.php', {
                    method: 'POST',
                    json: { id: orderId },
                });

                if (getEditingOrderId() === orderId) {
                    resetOrderBuilder();
                }

                showToast(response.message || `Order ${orderNumber} deleted.`, 'success');
                await loadOrders();
            } catch (error) {
                showToast(error.message || 'Failed to delete order.', 'error');
                deleteBtn.disabled = false;
            }
        }
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initProducts({
        onAddProductToOrder: addProductToOrder,
    });

    initOrderBuilder({
        getProductById,
        onOrderSaved: loadOrders,
        onEditStateChanged: () => {
            if (ordersCache.length > 0) {
                renderOrdersRows();
            }
        },
    });

    initOrders();

    // Load initial catalog and orders concurrently
    Promise.all([loadProducts(), loadOrders()]);
});
