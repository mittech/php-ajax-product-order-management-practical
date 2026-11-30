<?php

declare(strict_types=1);
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product &amp; Order Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="app-shell">
        <header class="app-header">
            <div class="header-content">
                <div>
                    <p class="eyebrow">Single-Page AJAX Workspace</p>
                    <h1>Product &amp; Order Management</h1>
                </div>
                <div class="header-meta">
                    <span class="status-pill">
                        <span class="status-dot" aria-hidden="true"></span>
                        Live MySQL Sync
                    </span>
                </div>
            </div>
        </header>

        <main class="main-container">
            <!-- Section 1: Product Creation -->
            <section class="card product-form-card" aria-labelledby="create-product-heading">
                <div class="card-header">
                    <div>
                        <h2 id="create-product-heading">Create New Product</h2>
                        <p class="card-subtitle">Add products to the catalog. They appear immediately below without refreshing.</p>
                    </div>
                </div>

                <form id="product-create-form" class="product-form" novalidate>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="product-name">Product Name <span class="required-mark" aria-hidden="true">*</span></label>
                            <input
                                type="text"
                                id="product-name"
                                name="name"
                                placeholder="e.g. Wireless Mechanical Keyboard"
                                maxlength="150"
                                autocomplete="off"
                                required
                            >
                            <p class="field-error" id="error-product-name" role="alert" aria-live="polite"></p>
                        </div>

                        <div class="form-group">
                            <label for="product-price">Product Price (&#8377;) <span class="required-mark" aria-hidden="true">*</span></label>
                            <div class="input-with-prefix">
                                <span class="input-prefix" aria-hidden="true">&#8377;</span>
                                <input
                                    type="number"
                                    id="product-price"
                                    name="price"
                                    placeholder="0.00"
                                    step="0.01"
                                    min="0.01"
                                    max="99999999.99"
                                    required
                                >
                            </div>
                            <p class="field-error" id="error-product-price" role="alert" aria-live="polite"></p>
                        </div>

                        <div class="form-actions">
                            <button type="submit" id="create-product-btn" class="btn btn-primary">
                                <span class="btn-spinner" aria-hidden="true"></span>
                                <span class="btn-label">Add Product</span>
                            </button>
                        </div>
                    </div>
                </form>
            </section>

            <!-- Workspace: Product Listing + Order Builder -->
            <div class="workspace-grid">
                <!-- Section 2: Product Listing -->
                <section class="card catalog-card" aria-labelledby="product-list-heading">
                    <div class="card-header">
                        <div>
                            <h2 id="product-list-heading">Product Catalog</h2>
                            <p class="card-subtitle">Drag any product row into the Order Builder or click <strong>Add to Order</strong>.</p>
                        </div>
                        <span class="count-badge" id="products-count-badge">0 products</span>
                    </div>

                    <div id="products-loading" class="loading-state hidden" role="status" aria-live="polite">
                        <span class="spinner" aria-hidden="true"></span>
                        <span>Loading products...</span>
                    </div>

                    <div id="products-empty" class="empty-state hidden">
                        <div class="empty-icon" aria-hidden="true">&#128230;</div>
                        <h3>No products yet</h3>
                        <p>Create your first product using the form above to start building orders.</p>
                    </div>

                    <div class="table-wrapper" id="products-table-wrapper">
                        <table class="data-table products-table">
                            <thead>
                                <tr>
                                    <th scope="col">Product Name</th>
                                    <th scope="col" class="text-right">Price</th>
                                    <th scope="col" class="text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody id="products-tbody"></tbody>
                        </table>
                    </div>
                </section>

                <!-- Section 3, 4, 5 & 7: Order Builder & Order Summary -->
                <section class="card order-builder-card" aria-labelledby="order-builder-heading">
                    <div class="card-header">
                        <div>
                            <div class="builder-title-row">
                                <h2 id="order-builder-heading">Order Builder</h2>
                                <span id="editing-order-badge" class="edit-badge hidden"></span>
                            </div>
                            <p class="card-subtitle" id="order-builder-subtitle">
                                Drop products here or add from the catalog to build an order.
                            </p>
                        </div>
                        <button type="button" id="cancel-edit-btn" class="btn btn-secondary btn-sm hidden">
                            Cancel Editing
                        </button>
                    </div>

                    <div id="order-drop-zone" class="drop-zone" aria-label="Order items drop zone">
                        <div class="drop-overlay" aria-hidden="true">
                            <span>Drop product here to add to order</span>
                        </div>

                        <div id="order-builder-empty" class="empty-state drop-empty-state">
                            <div class="empty-icon" aria-hidden="true">&#128722;</div>
                            <h3>Your order is empty</h3>
                            <p>Drag products from the catalog and drop them here, or click <strong>Add to Order</strong>.</p>
                        </div>

                        <div class="table-wrapper hidden" id="order-items-table-wrapper">
                            <table class="data-table order-items-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Product Name</th>
                                        <th scope="col" class="text-right">Unit Price</th>
                                        <th scope="col" class="text-center">Qty</th>
                                        <th scope="col" class="text-right">Total</th>
                                        <th scope="col" class="text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody id="order-items-tbody"></tbody>
                            </table>
                        </div>
                    </div>

                    <p id="order-builder-error" class="form-banner-error hidden" role="alert" aria-live="polite"></p>

                    <!-- Section 4: Order Summary -->
                    <div class="order-summary" aria-label="Order summary">
                        <div class="summary-item">
                            <span class="summary-label">Total Products</span>
                            <strong class="summary-value tabular-nums" id="summary-total-products">0</strong>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Total Items</span>
                            <strong class="summary-value tabular-nums" id="summary-total-items">0</strong>
                        </div>
                        <div class="summary-item summary-total">
                            <span class="summary-label">Grand Total</span>
                            <strong class="summary-value tabular-nums" id="summary-grand-total">&#8377;0</strong>
                        </div>
                    </div>

                    <!-- Section 5 & 7: Complete / Update Order Actions -->
                    <div class="order-footer-actions">
                        <button type="button" id="clear-order-btn" class="btn btn-ghost" disabled>
                            Clear Order
                        </button>
                        <button type="button" id="submit-order-btn" class="btn btn-success" disabled>
                            <span class="btn-spinner" aria-hidden="true"></span>
                            <span class="btn-label">Complete Order</span>
                        </button>
                    </div>
                </section>
            </div>

            <!-- Section 6: Completed Orders Listing -->
            <section class="card orders-list-card" aria-labelledby="orders-list-heading">
                <div class="card-header">
                    <div>
                        <h2 id="orders-list-heading">Completed Orders</h2>
                        <p class="card-subtitle">View, edit, or delete saved orders in real time without page reloads.</p>
                    </div>
                    <span class="count-badge" id="orders-count-badge">0 orders</span>
                </div>

                <div id="orders-loading" class="loading-state hidden" role="status" aria-live="polite">
                    <span class="spinner" aria-hidden="true"></span>
                    <span>Loading orders...</span>
                </div>

                <div id="orders-empty" class="empty-state hidden">
                    <div class="empty-icon" aria-hidden="true">&#129534;</div>
                    <h3>No orders completed yet</h3>
                    <p>Add products to the Order Builder above and click <strong>Complete Order</strong> to save your first order.</p>
                </div>

                <div class="table-wrapper" id="orders-table-wrapper">
                    <table class="data-table orders-table">
                        <thead>
                            <tr>
                                <th scope="col">Order ID</th>
                                <th scope="col" class="text-right">Total Products</th>
                                <th scope="col" class="text-right">Total Quantity</th>
                                <th scope="col" class="text-right">Grand Total</th>
                                <th scope="col">Created At</th>
                                <th scope="col" class="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody id="orders-tbody"></tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>

    <!-- Toast Notification Container -->
    <div id="toast-container" class="toast-container" aria-live="polite" aria-atomic="true"></div>

    <!-- Confirmation Dialog Modal -->
    <div id="confirm-modal" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="confirm-modal-title" aria-describedby="confirm-modal-message">
        <div class="modal-card">
            <h3 id="confirm-modal-title">Confirm Action</h3>
            <p id="confirm-modal-message">Are you sure you want to proceed?</p>
            <div class="modal-actions">
                <button type="button" id="confirm-modal-cancel" class="btn btn-secondary">Cancel</button>
                <button type="button" id="confirm-modal-ok" class="btn btn-danger">Delete</button>
            </div>
        </div>
    </div>

    <script type="module" src="assets/js/orders.js"></script>
</body>
</html>
