/**
 * Product Creation & Product Catalog Listing module.
 */

import {
    apiRequest,
    confirmAction,
    escapeHtml,
    formatCurrency,
    setButtonLoading,
    showToast,
} from './api.js';

const NAME_MIN_LENGTH = 2;
const NAME_MAX_LENGTH = 150;
const PRICE_MAX = 99999999.99;

let productsCache = [];
let isSubmittingProduct = false;
let addProductHandler = null;

/**
 * Look up a product from the latest fetched catalog cache.
 *
 * @param {number} productId
 * @returns {object|null}
 */
export function getProductById(productId) {
    return productsCache.find((item) => item.id === Number(productId)) || null;
}

/**
 * Fetch all products from the backend API and render the catalog table.
 */
export async function loadProducts() {
    const loadingEl = document.getElementById('products-loading');
    const emptyEl = document.getElementById('products-empty');
    const tableWrapper = document.getElementById('products-table-wrapper');
    const tbody = document.getElementById('products-tbody');
    const countBadge = document.getElementById('products-count-badge');

    loadingEl.classList.remove('hidden');
    emptyEl.classList.add('hidden');
    tableWrapper.classList.add('hidden');

    try {
        const response = await apiRequest('products/list.php', { method: 'GET' });
        productsCache = Array.isArray(response.data?.products) ? response.data.products : [];

        countBadge.textContent = `${productsCache.length} ${productsCache.length === 1 ? 'product' : 'products'}`;

        if (productsCache.length === 0) {
            tbody.innerHTML = '';
            emptyEl.classList.remove('hidden');
            return;
        }

        tbody.innerHTML = productsCache
            .map(
                (product) => `
                <tr class="product-row" draggable="true" data-product-id="${product.id}">
                    <td>
                        <div class="product-name-cell">
                            <span class="drag-handle" title="Drag to Order Builder" aria-hidden="true">&#8942;&#8942;</span>
                            <span>${escapeHtml(product.name)}</span>
                        </div>
                    </td>
                    <td class="text-right tabular-nums">${escapeHtml(formatCurrency(product.price))}</td>
                    <td class="text-right">
                        <div class="action-group">
                            <button
                                type="button"
                                class="btn btn-outline-primary btn-sm add-to-order-btn"
                                data-product-id="${product.id}"
                            >
                                Add to Order
                            </button>
                            <button
                                type="button"
                                class="btn btn-outline-danger btn-sm delete-product-btn"
                                data-product-id="${product.id}"
                                aria-label="Delete ${escapeHtml(product.name)}"
                            >
                                Delete
                            </button>
                        </div>
                    </td>
                </tr>
            `
            )
            .join('');

        tableWrapper.classList.remove('hidden');
    } catch (error) {
        showToast(error.message || 'Failed to load products.', 'error');
        emptyEl.classList.remove('hidden');
    } finally {
        loadingEl.classList.add('hidden');
    }
}

/**
 * Initialize product creation form and catalog interactions.
 *
 * @param {{ onAddProductToOrder: (product: object) => void }} callbacks
 */
export function initProducts({ onAddProductToOrder }) {
    addProductHandler = onAddProductToOrder;

    const form = document.getElementById('product-create-form');
    const nameInput = document.getElementById('product-name');
    const priceInput = document.getElementById('product-price');
    const submitBtn = document.getElementById('create-product-btn');
    const tbody = document.getElementById('products-tbody');

    const clearFieldError = (field) => {
        if (field === 'name') {
            nameInput.classList.remove('input-invalid');
            nameInput.removeAttribute('aria-invalid');
            document.getElementById('error-product-name').textContent = '';
        } else if (field === 'price') {
            priceInput.classList.remove('input-invalid');
            priceInput.removeAttribute('aria-invalid');
            document.getElementById('error-product-price').textContent = '';
        }
    };

    const showFieldErrors = (errors) => {
        if (errors.name) {
            nameInput.classList.add('input-invalid');
            nameInput.setAttribute('aria-invalid', 'true');
            document.getElementById('error-product-name').textContent = errors.name;
        }
        if (errors.price) {
            priceInput.classList.add('input-invalid');
            priceInput.setAttribute('aria-invalid', 'true');
            document.getElementById('error-product-price').textContent = errors.price;
        }
    };

    const validateForm = () => {
        const errors = {};
        const name = nameInput.value.replace(/\s+/g, ' ').trim();
        const rawPrice = priceInput.value.trim();

        if (!name) {
            errors.name = 'Product name is required.';
        } else if (name.length < NAME_MIN_LENGTH) {
            errors.name = `Product name must be at least ${NAME_MIN_LENGTH} characters.`;
        } else if (name.length > NAME_MAX_LENGTH) {
            errors.name = `Product name cannot exceed ${NAME_MAX_LENGTH} characters.`;
        }

        if (!rawPrice) {
            errors.price = 'Product price is required.';
        } else {
            const numericPrice = Number(rawPrice);
            if (!Number.isFinite(numericPrice)) {
                errors.price = 'Product price must be a valid number.';
            } else if (numericPrice <= 0) {
                errors.price = 'Product price must be greater than 0.';
            } else if (numericPrice > PRICE_MAX) {
                errors.price = 'Product price exceeds the maximum allowed amount.';
            }
        }

        return {
            valid: Object.keys(errors).length === 0,
            errors,
            payload: {
                name,
                price: Number(Number(rawPrice).toFixed(2)),
            },
        };
    };

    nameInput.addEventListener('input', () => clearFieldError('name'));
    priceInput.addEventListener('input', () => clearFieldError('price'));

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (isSubmittingProduct) {
            return;
        }

        clearFieldError('name');
        clearFieldError('price');

        const validation = validateForm();
        if (!validation.valid) {
            showFieldErrors(validation.errors);
            return;
        }

        isSubmittingProduct = true;
        setButtonLoading(submitBtn, true, 'Adding...');

        try {
            const response = await apiRequest('products/create.php', {
                method: 'POST',
                json: validation.payload,
            });

            form.reset();
            nameInput.focus();
            showToast(response.message || 'Product created successfully.', 'success');
            await loadProducts();
        } catch (error) {
            if (error.errors && Object.keys(error.errors).length > 0) {
                showFieldErrors(error.errors);
            } else {
                showToast(error.message || 'Failed to create product.', 'error');
            }
        } finally {
            isSubmittingProduct = false;
            setButtonLoading(submitBtn, false);
        }
    });

    // Event delegation for Add to Order and Delete Product buttons
    tbody.addEventListener('click', async (event) => {
        const addBtn = event.target.closest('.add-to-order-btn');
        if (addBtn) {
            const productId = Number(addBtn.dataset.productId);
            const product = getProductById(productId);
            if (product && typeof addProductHandler === 'function') {
                addProductHandler(product);
            }
            return;
        }

        const deleteBtn = event.target.closest('.delete-product-btn');
        if (deleteBtn) {
            const productId = Number(deleteBtn.dataset.productId);
            const product = getProductById(productId);
            if (!product) {
                return;
            }

            const confirmed = await confirmAction({
                title: 'Delete Product',
                message: `Delete "${product.name}" from the catalog? Existing completed orders will keep their saved snapshots.`,
                confirmLabel: 'Delete Product',
            });

            if (!confirmed) {
                return;
            }

            deleteBtn.disabled = true;
            try {
                const response = await apiRequest('products/delete.php', {
                    method: 'POST',
                    json: { id: productId },
                });
                showToast(response.message || 'Product deleted.', 'success');
                await loadProducts();
            } catch (error) {
                showToast(error.message || 'Failed to delete product.', 'error');
                deleteBtn.disabled = false;
            }
        }
    });

    // Native HTML5 Drag-and-Drop source events
    tbody.addEventListener('dragstart', (event) => {
        const row = event.target.closest('.product-row');
        if (!row || !event.dataTransfer) {
            return;
        }

        const productId = row.dataset.productId;
        event.dataTransfer.setData('text/plain', String(productId));
        event.dataTransfer.effectAllowed = 'copy';
        row.classList.add('is-dragging');
    });

    tbody.addEventListener('dragend', (event) => {
        const row = event.target.closest('.product-row');
        if (row) {
            row.classList.remove('is-dragging');
        }
    });
}
