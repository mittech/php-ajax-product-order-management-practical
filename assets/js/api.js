/**
 * Shared API client, formatting helpers, toast notifications, and confirmation modal.
 */

const API_BASE = 'api';

/**
 * Execute a JSON HTTP request via Fetch API with consistent error handling.
 *
 * @param {string} endpoint Relative path under /api (e.g. 'products/list.php')
 * @param {RequestInit & { json?: unknown }} options
 * @returns {Promise<{ success: boolean, message: string, data?: any }>}
 */
export async function apiRequest(endpoint, options = {}) {
    const { json, headers = {}, ...rest } = options;

    const fetchOptions = {
        ...rest,
        headers: {
            Accept: 'application/json',
            ...headers,
        },
    };

    if (json !== undefined) {
        fetchOptions.headers['Content-Type'] = 'application/json';
        fetchOptions.body = JSON.stringify(json);
    }

    let response;
    try {
        response = await fetch(`${API_BASE}/${endpoint}`, fetchOptions);
    } catch (networkError) {
        const error = new Error('Network error. Please check your connection and try again.');
        error.isNetworkError = true;
        error.cause = networkError;
        throw error;
    }

    let payload;
    try {
        payload = await response.json();
    } catch (parseError) {
        const error = new Error(`Server returned an invalid response (HTTP ${response.status}).`);
        error.status = response.status;
        error.cause = parseError;
        throw error;
    }

    if (!response.ok || !payload.success) {
        const error = new Error(payload.message || `Request failed with status ${response.status}.`);
        error.status = response.status;
        error.errors = payload.errors || {};
        throw error;
    }

    return payload;
}

/**
 * Format numeric amounts in INR (e.g. ₹100, ₹1,450, ₹99.50).
 *
 * @param {number|string} amount
 * @returns {string}
 */
export function formatCurrency(amount) {
    const numeric = Number(amount) || 0;
    const isWhole = Math.round(numeric * 100) % 100 === 0;

    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        minimumFractionDigits: isWhole ? 0 : 2,
        maximumFractionDigits: 2,
    }).format(numeric);
}

/**
 * Format MySQL timestamp string (YYYY-MM-DD HH:MM:SS) to readable local date & time.
 *
 * @param {string} timestamp
 * @returns {string}
 */
export function formatDateTime(timestamp) {
    if (!timestamp) {
        return '—';
    }

    const normalized = timestamp.replace(' ', 'T');
    const date = new Date(normalized);

    if (Number.isNaN(date.getTime())) {
        return timestamp;
    }

    return new Intl.DateTimeFormat('en-IN', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true,
    }).format(date);
}

/**
 * Safely escape HTML special characters for dynamic DOM rendering.
 *
 * @param {string} value
 * @returns {string}
 */
export function escapeHtml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/**
 * Display a dismissible toast notification.
 *
 * @param {string} message
 * @param {'success'|'error'|'info'} type
 */
export function showToast(message, type = 'info') {
    const container = document.getElementById('toast-container');
    if (!container) {
        return;
    }

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.setAttribute('role', 'status');

    const textSpan = document.createElement('span');
    textSpan.className = 'toast-message';
    textSpan.textContent = message;

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'toast-close';
    closeBtn.setAttribute('aria-label', 'Close notification');
    closeBtn.innerHTML = '&times;';

    const removeToast = () => {
        if (toast.parentNode) {
            toast.remove();
        }
    };

    closeBtn.addEventListener('click', removeToast);
    toast.append(textSpan, closeBtn);
    container.appendChild(toast);

    window.setTimeout(removeToast, 4000);
}

/**
 * Toggle loading state on a button to prevent double submissions.
 *
 * @param {HTMLButtonElement} button
 * @param {boolean} isLoading
 * @param {string} [loadingText]
 */
export function setButtonLoading(button, isLoading, loadingText = '') {
    if (!button) {
        return;
    }

    const labelEl = button.querySelector('.btn-label');

    if (isLoading) {
        if (labelEl && !button.dataset.originalLabel) {
            button.dataset.originalLabel = labelEl.textContent || '';
        }
        if (labelEl && loadingText) {
            labelEl.textContent = loadingText;
        }
        button.disabled = true;
        button.classList.add('is-loading');
    } else {
        if (labelEl && button.dataset.originalLabel !== undefined) {
            labelEl.textContent = button.dataset.originalLabel;
            delete button.dataset.originalLabel;
        }
        button.disabled = false;
        button.classList.remove('is-loading');
    }
}

/**
 * Show an accessible confirmation dialog modal and return a Promise<boolean>.
 *
 * @param {{ title: string, message: string, confirmLabel?: string }} options
 * @returns {Promise<boolean>}
 */
export function confirmAction({ title, message, confirmLabel = 'Delete' }) {
    const modal = document.getElementById('confirm-modal');
    const titleEl = document.getElementById('confirm-modal-title');
    const messageEl = document.getElementById('confirm-modal-message');
    const okBtn = document.getElementById('confirm-modal-ok');
    const cancelBtn = document.getElementById('confirm-modal-cancel');

    titleEl.textContent = title;
    messageEl.textContent = message;
    okBtn.textContent = confirmLabel;
    modal.classList.remove('hidden');
    okBtn.focus();

    return new Promise((resolve) => {
        const cleanup = (result) => {
            modal.classList.add('hidden');
            okBtn.removeEventListener('click', onConfirm);
            cancelBtn.removeEventListener('click', onCancel);
            modal.removeEventListener('click', onBackdropClick);
            document.removeEventListener('keydown', onKeyDown);
            resolve(result);
        };

        const onConfirm = () => cleanup(true);
        const onCancel = () => cleanup(false);
        const onBackdropClick = (event) => {
            if (event.target === modal) {
                cleanup(false);
            }
        };
        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                cleanup(false);
            }
        };

        okBtn.addEventListener('click', onConfirm);
        cancelBtn.addEventListener('click', onCancel);
        modal.addEventListener('click', onBackdropClick);
        document.addEventListener('keydown', onKeyDown);
    });
}
