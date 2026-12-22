// ============================================================================
// Beam & Bass — centrale event-delegatie (vervangt inline onclick/onchange/
// onsubmit, zodat CSP script-src zonder 'unsafe-inline' kan).
// Elementen gebruiken: data-bb-action="<actie>" + data-* attributen als args.
// De aangeroepen functies (showSection, openProductModal, ...) komen uit
// js/visualizer.js (index) of js/admin-dashboard.php (admin).
// ============================================================================
(function () {
    'use strict';

    function attr(el, name) {
        return el.getAttribute('data-' + name) || '';
    }

    function intAttr(el, name) {
        var n = parseInt(attr(el, name), 10);
        return isNaN(n) ? 0 : n;
    }

    document.addEventListener('click', function (e) {
        if (!e.target || !e.target.closest) return;
        var el = e.target.closest('[data-bb-action]');
        if (!el) return;

        // Ctrl/Cmd/Shift-klik of middelklik op een echte link (bv. de menulinks
        // naar index.php?pagina=...) gewoon aan de browser laten: nieuw tabblad
        if (el.tagName === 'A' && (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0)) {
            var href = el.getAttribute('href') || '';
            if (href !== '' && href.charAt(0) !== '#') return;
        }

        // Bij <a data-bb-action> de navigatie (href="#") onderdrukken
        if (el.tagName === 'A') e.preventDefault();

        switch (attr(el, 'bb-action')) {
            // --- navigatie / secties ---
            case 'showSection':
                showSection(attr(el, 'section'));
                // Footerlinks: na het wisselen naar een blok (data-target) of naar boven scrollen
                if (attr(el, 'target')) {
                    var blok = document.getElementById(attr(el, 'target'));
                    if (blok) blok.scrollIntoView({ block: 'start' });
                } else if (el.hasAttribute('data-top')) {
                    window.scrollTo(0, 0);
                }
                break;
            case 'scrollTop':
                window.scrollTo({ top: 0, behavior: 'smooth' });
                break;
            case 'scrollToId':
                // binnen een sectie naar een blok scrollen zonder de #-hash te wijzigen
                var doel = document.getElementById(attr(el, 'target'));
                if (doel) doel.scrollIntoView({ behavior: 'smooth', block: 'start' });
                break;
            // --- gebruikersmenu & overlays (index) ---
            case 'toggleUserMenu': toggleUserMenu(e); break;
            case 'menuOpenCart': menuOpenCart(e); break;
            case 'menuOpenProfile': menuOpenProfile(e); break;
            case 'toggleAuthOverlay': toggleAuthOverlay(); break;
            case 'closeResetOverlay':
                var reset = document.getElementById('resetPasswordOverlay');
                if (reset) reset.style.display = 'none';
                toggleAuthOverlay();
                break;
            case 'openTab': openTab(attr(el, 'tab')); break;
            case 'toggleProfileOverlay': toggleProfileOverlay(); break;
            case 'toggleCartOverlay': toggleCartOverlay(); break;
            case 'toggleReviewOverlay': toggleReviewOverlay(); break;
            case 'verwijderAccount': verwijderAccount(); break;
            case 'toggleOrderDetail': toggleOrderDetail(intAttr(el, 'order-id')); break;
            case 'reorderOrder': reorderOrder(el); break;
            // --- winkelwagen ---
            case 'removeCartItem': removeCartItem(intAttr(el, 'product-id')); break;
            case 'applyDiscountCode': applyDiscountCode(); break;
            case 'removeDiscountCode': removeDiscountCode(); break;
            case 'clearCart': clearCart(); break;
            case 'calNav': calNav(intAttr(el, 'dir')); break;
            case 'calPickDay': calPickDay(attr(el, 'date')); break;
            case 'applySet': applySet(attr(el, 'key')); break;
            // --- productlijst & modals (index) ---
            case 'setAllCatsOpen': setAllCatsOpen(attr(el, 'open') === 'true'); break;
            case 'toggleCatHeader': toggleCatHeader(el); break;
            case 'openProductModal':
                openProductModal(
                    attr(el, 'name'),
                    attr(el, 'beschrijving'),
                    parseFloat(attr(el, 'prijs')) || 0,
                    intAttr(el, 'stock'),
                    attr(el, 'foto'),
                    intAttr(el, 'product-id')
                );
                break;
            case 'updateQty': updateQty(el, intAttr(el, 'change'), intAttr(el, 'max')); break;
            case 'addToCart': addToCart(intAttr(el, 'product-id'), intAttr(el, 'max'), el); break;
            case 'assortimentQty': assortimentQty(el, intAttr(el, 'change')); break;
            case 'assortimentAddToCart': assortimentAddToCart(el); break;
            case 'closeProductModal': closeProductModal(); break;
            // --- podium/visualizer ---
            case 'togglePodium': togglePodium(); break;
            case 'setStageMode': setStageMode(attr(el, 'mode')); break;
            case 'toggleBlackout': toggleBlackout(); break;
            case 'toggleSmokeTest': toggleSmokeTest(); break;
            case 'openTStandModal': openTStandModal(); break;
            case 'closeTStandModal': closeTStandModal(); break;
            case 'addEntireSetupToCart': addEntireSetupToCart(); break;
            // --- lightbox ---
            case 'closeLightbox': closeLightbox(); break;
            case 'lightboxNav': lightboxNav(intAttr(el, 'dir')); break;
            // --- admin dashboard ---
            case 'pakketAddRow': pakketAddRow(); break;
            // --- misc ---
            case 'print': window.print(); break;
            case 'confirm':
                if (!window.confirm(attr(el, 'bb-msg') || 'Zeker weten?')) {
                    e.preventDefault();
                }
                break;
        }
    });

    // Formulieren met data-bb-confirm (vervangt onsubmit="return confirm(...)")
    document.addEventListener('submit', function (e) {
        if (!e.target || !e.target.closest) return;
        var form = e.target.closest('form[data-bb-confirm]');
        if (form && !window.confirm(form.getAttribute('data-bb-confirm'))) {
            e.preventDefault();
        }
    });

    // Postcodecheck (huurpagina): leveren we gratis bij jou? Vlaanderen = 1500-3999 en 8000-9999
    document.addEventListener('submit', function (e) {
        if (!e.target || !e.target.closest) return;
        var form = e.target.closest('form[data-bb-submit="postcodeCheck"]');
        if (!form) return;
        e.preventDefault();
        var veld = form.querySelector('input[name=postcode]');
        var uit = form.querySelector('.postcode-resultaat');
        var pc = parseInt((veld.value || '').trim(), 10);
        uit.classList.remove('postcode-ja', 'postcode-nee');
        if (!/^\d{4}$/.test((veld.value || '').trim())) {
            uit.textContent = 'Vul een Belgische postcode van 4 cijfers in.';
            return;
        }
        if ((pc >= 1500 && pc <= 3999) || pc >= 8000) {
            uit.textContent = 'Goed nieuws: we leveren, bouwen op en breken af bij jou, gratis.';
            uit.classList.add('postcode-ja');
        } else {
            uit.textContent = 'Deze postcode ligt buiten Vlaanderen. Neem contact op, dan bekijken we samen een offerte op maat.';
            uit.classList.add('postcode-nee');
        }
    });

    // Wissel-events (vervangt inline onchange)
    document.addEventListener('change', function (e) {
        if (!e.target || !e.target.closest) return;
        var el = e.target.closest('[data-bb-change]');
        if (!el) return;
        switch (el.getAttribute('data-bb-change')) {
            case 'requestSubmitOrderStatus':
                if (el.form) {
                    el.form.requestSubmit(el.form.querySelector('[name=update_order_status]'));
                }
                break;
            case 'setTStandSlot':
                setTStandSlot(intAttr(el, 'stand'), intAttr(el, 'slot'), el.value);
                break;
        }
    });
})();
