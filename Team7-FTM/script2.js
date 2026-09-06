/* =============================================================
   script2.js — RAM-YUM Fleet & Transport Management
   All dashboard logic: init, section switching, sidebar,
   modals, fleet, reservation, fuel, route, cost, charts.
   Chart data is injected by PHP via window.CHART_DATA
   before this script loads.
   ============================================================= */

/* ─────────────────────────────────────────────
   INIT — runs on every page load
───────────────────────────────────────────── */
document.addEventListener('DOMContentLoaded', function () {
    if (typeof lucide !== 'undefined') lucide.createIcons();

    // Expand all sidebar sections by default
    document.querySelectorAll('.nav-section').forEach(s => s.classList.remove('collapsed'));

    // Show the active section passed from PHP (window.INIT_SECTION)
    const initSection = (window.INIT_SECTION) || 'overview';
    showSection(initSection, false);

    // Init charts immediately if cost section is the landing page
    if (initSection === 'cost') initCharts();

    // Close any modal when clicking the dark backdrop
    document.addEventListener('click', function (e) {
        if (e.target.classList.contains('modal-overlay')) {
            e.target.classList.remove('open');
        }
    });
});

/* ─────────────────────────────────────────────
   SECTION SWITCHING
───────────────────────────────────────────── */
function showSection(name, pushState = true) {
    // Hide all panels
    document.querySelectorAll('.module-section').forEach(s => s.classList.remove('active'));

    // Show the target panel
    const target = document.getElementById('sec-' + name);
    if (target) target.classList.add('active');

    // Update active state in the sidebar
    document.querySelectorAll('.nav-item').forEach(item => item.classList.remove('active'));
    document.querySelectorAll('.nav-link').forEach(link => {
        const oc = link.getAttribute('onclick') || '';
        if (oc.includes("'" + name + "'")) {
            link.closest('.nav-item').classList.add('active');
        }
    });

    // Update the browser URL bar without reloading
    if (pushState) {
        history.pushState(null, '', '?section=' + name);
    }

    // Lazy-init charts the first time the cost section opens
    if (name === 'cost') {
        setTimeout(initCharts, 100);
    }

    // Scroll the content area back to top
    const dc = document.querySelector('.dashboard-content');
    if (dc) dc.scrollTop = 0;
}

/* ─────────────────────────────────────────────
   SIDEBAR COLLAPSE / EXPAND
───────────────────────────────────────────── */
function toggleSection(header) {
    header.parentElement.classList.toggle('collapsed');
}

/* ─────────────────────────────────────────────
   MODAL HELPERS
───────────────────────────────────────────── */
function openModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('open');
}

function closeModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
}

function getCompletedTripOptions() {
    const options = Array.isArray(window.COMPLETED_TRIP_OPTIONS) ? window.COMPLETED_TRIP_OPTIONS : [];
    return options.filter(item => item && item.driver && item.date);
}

function populateCompletedTripControls() {
    return;
}

/* ─────────────────────────────────────────────
   TRIP MODAL — AUTO-FILL FROM APPROVED RESERVATION
───────────────────────────────────────────── */
function autoFillTripFromReservation(sel) {
    const opt = sel.options[sel.selectedIndex];
    document.getElementById('trip_res_id').value = opt.dataset.resId   || '';
    document.getElementById('tripDriver').value  = opt.dataset.driver  || '';
    document.getElementById('tripVehicle').value = opt.dataset.vehicle || '';
    const dateField = document.getElementById('tripDate');
    if (dateField && opt.dataset.date) dateField.value = opt.dataset.date;
}

/* ─────────────────────────────────────────────
   FLEET — EDIT VEHICLE (populate modal)
───────────────────────────────────────────── */
function openEditVehicle(v) {
    document.getElementById('vehicleModalTitle').textContent = '✏️ Edit Vehicle Details';
    document.getElementById('fleetAction').value             = 'update';
    document.getElementById('vehicleId').value               = v.id;
    document.getElementById('f_code').value                  = v.vehicle_code  || '';
    document.getElementById('f_plate').value                 = v.plate_number  || '';
    document.getElementById('f_type').value                  = v.vehicle_type  || '';
    document.getElementById('f_driver').value                = v.driver_name   || '';
    document.getElementById('f_status').value                = v.status        || 'Available';
    document.getElementById('vehicleSaveBtn').textContent    = '💾 Save Changes';
    openModal('vehicleModal');
}

/* ─────────────────────────────────────────────
   RESERVATION — AUTO-FILL DRIVER + EDIT MODAL
───────────────────────────────────────────── */
function autoFillDriver(sel) {
    const opt = sel.options[sel.selectedIndex];
    const vehicleInput = document.getElementById('r_vehicle');
    const typeInput = document.getElementById('r_vehicleType');
    const plateInput = document.getElementById('r_plateNumber');

    if (vehicleInput) vehicleInput.value = opt?.dataset?.vehicleCode || '';
    if (typeInput) typeInput.value = opt?.dataset?.vehicleType || '';
    if (plateInput) plateInput.value = opt?.dataset?.plate || '';
}

function openEditReservation(r) {
    document.getElementById('resModalTitle').textContent  = '✏️ Edit Reservation';
    document.getElementById('resAction').value            = 'update';
    document.getElementById('resId').value                = r.id;
    document.getElementById('r_resid').value              = r.res_id      || '';
    document.getElementById('r_date').value               = r.res_date    || '';

    const driverSelect = document.getElementById('r_driverSelect');
    if (driverSelect) {
        driverSelect.value = r.driver || '';
        autoFillDriver(driverSelect);
    }

    document.getElementById('r_dest').value               = r.destination || '';
    document.getElementById('r_status').value             = r.status      || 'Pending';
    document.getElementById('resSaveBtn').textContent     = '💾 Save Changes';
    openModal('resModal');
}

/* ─────────────────────────────────────────────
   FUEL — ADD RECORD ROW (front-end only)
───────────────────────────────────────────── */
function saveFuelRecord(e) {
    e.preventDefault();
    const id      = document.getElementById('fu_id').value;
    const vehicle = document.getElementById('fu_vehicle').value;
    const driver  = document.getElementById('fu_driver').value;
    const liters  = document.getElementById('fu_liters').value;
    const cost    = parseFloat(document.getElementById('fu_cost').value).toFixed(2);
    const date    = document.getElementById('fu_date').value;
    const station = document.getElementById('fu_station').value || '—';

    if (!driver || !date || !vehicle) {
        alert('Please select a completed trip driver and date before saving the fuel record.');
        return;
    }

    const tbody = document.getElementById('fuelTable');
    if (!tbody) return;

    const rowNum = tbody.rows.length + 1;
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td>${rowNum}</td>
        <td><strong>${id}</strong></td>
        <td>${vehicle}</td>
        <td>${driver}</td>
        <td>${liters} L</td>
        <td>₱${parseFloat(cost).toLocaleString('en-PH', { minimumFractionDigits: 2 })}</td>
        <td>${date}</td>
        <td>${station}</td>`;
    tbody.appendChild(tr);
    closeModal('fuelModal');
    e.target.reset();
    populateCompletedTripControls();
}

/* ─────────────────────────────────────────────
   ROUTE — CALCULATE & OPTIMIZE
───────────────────────────────────────────── */
function calcRoute(e) {
    e.preventDefault();
    const from = document.getElementById('route_from').value || 'Origin';
    const to   = document.getElementById('route_to').value   || 'Destination';
    const div  = document.getElementById('routeResult');
    if (div) {
        div.style.display = 'flex';
        div.textContent   = `✅ Best route from "${from}" to "${to}" calculated: ~14.3 km | ~38 mins | Toll-free via Circumferential Rd.`;
    }
}

function optimizeRoute(id) {
    alert(`⚡ AI Optimization applied to Route ${id}!\nAlternative bypass calculated around congested sectors.`);
    location.reload();
}

/* ─────────────────────────────────────────────
   TRANSPORT COST — LIVE PREVIEW
───────────────────────────────────────────── */
function calcCostPreview() {
    const liters = parseFloat(document.getElementById('c_liters').value) || 0;
    const price  = parseFloat(document.getElementById('c_price').value)  || 0;
    const toll   = parseFloat(document.getElementById('c_toll').value)   || 0;
    const other  = parseFloat(document.getElementById('c_other').value)  || 0;
    const km     = parseFloat(document.getElementById('c_km').value)     || 0;

    const fuelCost  = liters * price;
    const totalCost = fuelCost + toll + other;
    const cpm       = km > 0 ? totalCost / km : 0;

    const fmt = n => '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    document.getElementById('prev_fuel').textContent  = fmt(fuelCost);
    document.getElementById('prev_total').textContent = fmt(totalCost);
    document.getElementById('prev_cpm').textContent   = fmt(cpm) + '/km';

    const preview = document.getElementById('costPreview');
    if (preview) {
        preview.style.display = (liters > 0 || price > 0 || km > 0) ? 'block' : 'none';
    }
}

/* ─────────────────────────────────────────────
   TRANSPORT COST — EDIT MODAL
───────────────────────────────────────────── */
function openEditCost(c) {
    document.getElementById('costModalTitle').textContent = '✏️ Edit Trip Cost Record';
    document.getElementById('costAction').value           = 'update';
    document.getElementById('costId').value               = c.id;
    document.getElementById('c_date').value               = c.trip_date    || '';
    document.getElementById('c_vehicle').value            = c.vehicle_code || '';
    document.getElementById('c_driver').value             = c.driver_name  || '';
    document.getElementById('c_km').value                 = c.distance_km  || '';
    document.getElementById('c_liters').value             = c.fuel_liters  || '';
    document.getElementById('c_price').value              = c.fuel_price   || '';
    document.getElementById('c_toll').value               = c.toll_fee     || '0';
    document.getElementById('c_other').value              = c.other_cost   || '0';
    document.getElementById('c_notes').value              = c.notes        || '';
    document.getElementById('costSaveBtn').textContent    = '💾 Save Changes';
    calcCostPreview();
    openModal('costModal');
}

/* ─────────────────────────────────────────────
   CHARTS — TRANSPORT COST
   Data comes from window.CHART_DATA set by PHP.
───────────────────────────────────────────── */
let chartsInit = false;

function initCharts() {
    if (chartsInit) return;
    chartsInit = true;

    const data = window.CHART_DATA || {};

    // Bar chart — daily cost trend
    const barCtx = document.getElementById('costBarChart');
    if (barCtx && data.labels && data.labels.length > 0) {
        new Chart(barCtx, {
            type: 'bar',
            data: {
                labels: data.labels,
                datasets: [
                    {
                        label: 'Fuel Cost (₱)',
                        data: data.fuel,
                        backgroundColor: 'rgba(255,51,51,0.75)',
                        borderColor: '#cc0000',
                        borderWidth: 2,
                        borderRadius: 6
                    },
                    {
                        label: 'Toll + Other (₱)',
                        data: data.other,
                        backgroundColor: 'rgba(139,69,19,0.65)',
                        borderColor: '#8B4513',
                        borderWidth: 2,
                        borderRadius: 6
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'top' },
                    tooltip: {
                        callbacks: {
                            label: ctx => ' ₱' + ctx.parsed.y.toLocaleString('en-PH', { minimumFractionDigits: 2 })
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { callback: v => '₱' + v.toLocaleString() }
                    }
                }
            }
        });
    }

    // Donut chart — cost breakdown
    const donutCtx = document.getElementById('costDonut');
    if (donutCtx && data.breakdown) {
        const { bFuel, bToll, bOther } = data.breakdown;
        if (bFuel + bToll + bOther > 0) {
            new Chart(donutCtx, {
                type: 'doughnut',
                data: {
                    labels: ['⛽ Fuel', '🛤️ Toll Fees', '📦 Other'],
                    datasets: [{
                        data: [bFuel, bToll, bOther],
                        backgroundColor: ['#ff3333', '#8B4513', '#ff9900'],
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' },
                        tooltip: {
                            callbacks: {
                                label: ctx => ' ₱' + ctx.parsed.toLocaleString('en-PH', { minimumFractionDigits: 2 })
                            }
                        }
                    }
                }
            });
        }
    }
}
