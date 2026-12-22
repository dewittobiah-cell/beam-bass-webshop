<?php
// ============================================================================
// Admin-dashboard JS (showSection + pakket-builder), verplaatst uit het inline
// <script>-blok van admin/dashboard.php zodat CSP script-src zonder
// 'unsafe-inline' kan. De PHP-data komt uit $_SESSION['bb_admin_config']
// (gezet in admin/dashboard.php), als window.BB_ADMIN.
// ============================================================================
require_once __DIR__ . '/../config.php';
header('Content-Type: application/javascript; charset=UTF-8');
header('Cache-Control: no-store');

// Vanaf een andere website ingeladen? Dan geen sessiedata (lege configuratie).
if (bb_is_cross_site_verzoek()) {
    $cfg = [];
} else {
    bb_session_start();
    $cfg = $_SESSION['bb_admin_config'] ?? [];
}
echo 'window.BB_ADMIN = ' . json_encode([
    'isVolledigeAdmin' => (bool)($cfg['isVolledigeAdmin'] ?? false),
    'pakketProducten' => $cfg['pakketProducten'] ?? [],
    'editPakketRegels' => $cfg['editPakketRegels'] ?? [],
], JSON_UNESCAPED_UNICODE) . ';' . "\n";
?>
function showSection(id) {
    document.querySelectorAll('section').forEach(s => s.classList.remove('active'));
    const doelsectie = document.getElementById(id);
    if (doelsectie) doelsectie.classList.add('active');
}

// Blijf op hetzelfde tabblad na filteren/pagineren/vinkjes (in plaats van terug te vallen op Producten)
// Enkel als die sectie voor deze rol toegelaten (dus gerenderd) is
const activeSection = new URLSearchParams(window.location.search).get('section');
if (activeSection && document.getElementById(activeSection)) {
    showSection(activeSection);
}

// ============================================================
// PAKKETTEN: dynamische productregels + live dagprijs (enkel admin)
// ============================================================
const PAKKET_PRODUCTEN = (window.BB_ADMIN && BB_ADMIN.pakketProducten) || [];
const PAKKET_INITIELE_REGELS = (window.BB_ADMIN && BB_ADMIN.editPakketRegels) || [];

function pakketRecalcPrijs() {
    let som = 0;
    document.querySelectorAll('#pakketItemRows .pakket-item-row').forEach(row => {
        const select = row.querySelector('select');
        const aantalInput = row.querySelector('input[type="number"]');
        const prod = PAKKET_PRODUCTEN.find(p => p.id === (parseInt(select.value) || 0));
        const aantal = parseInt(aantalInput.value) || 0;
        if (prod && aantal > 0) {
            som += prod.prijs * aantal;
        }
    });
    const somEl = document.getElementById('pakketPrijsSom');
    if (somEl) {
        somEl.innerText = som.toLocaleString('nl-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
}

function pakketAddRow(productId, aantal) {
    const container = document.getElementById('pakketItemRows');
    if (!container) return;

    const row = document.createElement('div');
    row.className = 'pakket-item-row';
    row.style.cssText = 'display:flex; gap:8px; flex-wrap:wrap; align-items:center; background:rgba(15,23,42,0.6); border:1px solid #334155; border-radius:5px; padding:8px;';

    const select = document.createElement('select');
    select.name = 'item_product_id[]';
    select.style.cssText = 'flex:1; min-width:280px; background:#0f172a; color:#fff; border:1px solid #475569; border-radius:4px; padding:6px;';
    const legeOptie = document.createElement('option');
    legeOptie.value = '';
    legeOptie.textContent = '-- Kies een product --';
    select.appendChild(legeOptie);
    PAKKET_PRODUCTEN.forEach(prod => {
        const optie = document.createElement('option');
        optie.value = prod.id;
        optie.textContent = prod.naam + ' — €' + prod.prijs.toLocaleString('nl-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' /dag (voorraad: ' + prod.voorraad + ')';
        optie.selected = parseInt(productId) === prod.id;
        select.appendChild(optie);
    });

    const aantalInput = document.createElement('input');
    aantalInput.type = 'number';
    aantalInput.name = 'item_aantal[]';
    aantalInput.min = '1';
    aantalInput.placeholder = 'Aantal';
    aantalInput.value = Math.max(1, parseInt(aantal) || 1);
    aantalInput.style.cssText = 'width:80px; background:#0f172a; color:#fff; border:1px solid #475569; border-radius:4px; padding:6px;';

    const verwijderBtn = document.createElement('button');
    verwijderBtn.type = 'button';
    verwijderBtn.textContent = '✕ Regel';
    verwijderBtn.title = 'Regel verwijderen';
    verwijderBtn.style.cssText = 'background:#dc3545; color:#fff; border:none; border-radius:4px; padding:7px 10px; cursor:pointer;';
    verwijderBtn.onclick = function () {
        row.remove();
        pakketRecalcPrijs();
    };

    select.addEventListener('change', pakketRecalcPrijs);
    aantalInput.addEventListener('input', pakketRecalcPrijs);

    row.appendChild(select);
    row.appendChild(aantalInput);
    row.appendChild(verwijderBtn);
    container.appendChild(row);
    pakketRecalcPrijs();
}

if (window.BB_ADMIN && BB_ADMIN.isVolledigeAdmin && document.getElementById('pakketItemRows')) {
    PAKKET_INITIELE_REGELS.forEach(regel => pakketAddRow(regel.product_id, regel.aantal));
    if (!document.querySelector('#pakketItemRows .pakket-item-row')) {
        pakketAddRow();
    }
}
