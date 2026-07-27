import { DataService } from '../../assets/js/utils/data-service.js';
import { store } from '../../assets/js/store.js';

const dataService = new DataService();

// --- RENDER FUNCTION ---
export async function renderDashboard() {
    const container = document.getElementById('appContent');
    const user = store.getState().user;

    container.innerHTML = `
        <div style="margin-bottom:26px; background:var(--bg-card); padding:22px 26px; border-radius:12px; border:1px solid var(--border-color); box-shadow:var(--shadow-sm);">
            <h1 class="page-title">Welcome back${user?.name ? `, ${user.name}` : ''}!</h1>
            <p class="page-subtitle">Here's what's happening in your store today.</p>
        </div>

        <div class="grid-4" id="dashboardStats">
            <div class="stat-card">
                <div class="stat-icon" style="background:#EFF6FF;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#3B82F6" stroke-width="2"><path d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                </div>
                <span class="stat-label">Total Products</span>
                <span class="stat-value" id="statTotalProducts">—</span>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background:#F0FDF4;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#10B981" stroke-width="2"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/><path d="M9 14l2 2 4-4"/></svg>
                </div>
                <span class="stat-label">Pending Orders</span>
                <span class="stat-value" id="statPendingOrders">—</span>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background:#F5F3FF;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8B5CF6" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
                </div>
                <span class="stat-label">Active Users</span>
                <span class="stat-value" id="statActiveUsers">—</span>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background:#FFFBEB;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#F59E0B" stroke-width="2"><path d="M12 9v4"/><path d="M12 17h.01"/><circle cx="12" cy="12" r="10"/></svg>
                </div>
                <span class="stat-label">Low Stock Alerts</span>
                <span class="stat-value" style="color:#D97706;" id="statLowStock">—</span>
            </div>
        </div>

        <div class="card" id="lowStockCard">
            <div class="card-header">
                <span class="card-title">Low Stock Items</span>
                <span style="font-size:0.78rem; color:var(--text-muted); font-weight:500;">Requires attention</span>
            </div>
            <div id="lowStockList" style="color:var(--text-secondary); font-size:0.9rem;">Loading...</div>
        </div>
    `;

    await loadStats();
}

async function loadStats() {
    try {
        const [products, purchaseOrders, users] = await Promise.all([
            dataService.findAll('products'),
            dataService.findAll('purchase_orders'),
            dataService.findAll('users')
        ]);

        const totalProducts = products.length;
        const pendingOrders = purchaseOrders.filter(po => po.status === 'Draft' || po.status === 'Pending Approval').length;
        const activeUsers = users.filter(u => u.verified).length;

        const lowStockItems = products.filter(p => {
            const qty = typeof p.stock === 'object' ? Object.values(p.stock).reduce((a, b) => a + b, 0) : parseInt(p.stock || 0);
            const reorder = parseInt(p.reorderLevel || 10);
            return qty <= reorder;
        });

        document.getElementById('statTotalProducts').textContent = totalProducts;
        document.getElementById('statPendingOrders').textContent = pendingOrders;
        document.getElementById('statActiveUsers').textContent = activeUsers;
        document.getElementById('statLowStock').textContent = lowStockItems.length;

        const listEl = document.getElementById('lowStockList');

        if (lowStockItems.length === 0) {
            listEl.innerHTML = `
                <div style="display:flex; align-items:center; gap:10px; padding:20px 0; color:var(--text-secondary);">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#10B981" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
                    <span>All products are sufficiently stocked.</span>
                </div>`;
        } else {
            listEl.innerHTML = lowStockItems.map(p => {
                const qty = typeof p.stock === 'object'
                    ? Object.values(p.stock).reduce((a, b) => a + b, 0)
                    : parseInt(p.stock || 0);
                const isOut = qty === 0;
                const badgeStyle = isOut
                    ? 'background:var(--red-bg); color:var(--red-text);'
                    : 'background:var(--yellow-bg); color:var(--yellow-text);';
                return `
                <div style="display:flex; justify-content:space-between; align-items:center; padding:12px 0; border-bottom:1px solid var(--border-color);">
                    <div>
                        <span style="color:var(--text-primary); font-weight:500;">${p.name}</span>
                        <span style="color:var(--text-muted); font-size:0.8rem; margin-left:8px;">${p.sku || 'N/A'}</span>
                    </div>
                    <span style="padding:3px 10px; border-radius:999px; font-size:0.75rem; font-weight:600; ${badgeStyle}">
                        ${isOut ? 'Out of Stock' : qty + ' left'}
                    </span>
                </div>`;
            }).join('');
        }
    } catch (error) {
        console.error('Failed to load dashboard stats:', error);
        document.getElementById('lowStockList').innerHTML = `
            <p style="color:var(--red-text); padding:12px 0;">Failed to load dashboard data.</p>`;
    }
}
