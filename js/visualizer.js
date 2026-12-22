// ============================================================================
// Beam & Bass — podium-visualizer & shop-UI.
// Uit index.php geëxporteerd naar dit externe bestand (js/visualizer.js).
// De benodigde PHP-variabelen komen uit window.BB_CONFIG (js/bb-config.php).
// ============================================================================
/* global BB_CONFIG */

// Matomo-event sturen (cookieloos) als de tracker geladen is
function bbTrackEvent(categorie, actie, naam) {
	if (window._paq && typeof window._paq.push === 'function') {
		window._paq.push(['trackEvent', categorie, actie, naam]);
	}
}
	// Product Pop-up functies
	function openProductModal(name, beschrijving, prijs, stock, foto, productId) {
		const nameEl = document.getElementById('modalProductName');
		if (!nameEl) return; // modaal ontbreekt (bv. bij een laadfout); klik vangt niets om te vermijden dat errors vspringen
		nameEl.innerText = name;
		document.getElementById('modalProductDesc').innerText = beschrijving || 'Geen beschrijving beschikbaar.';
		document.getElementById('modalProductPrice').innerText = '€' + bbPrijs(parseFloat(prijs)) + ' / dag';
		document.getElementById('modalProductStock').innerText = stock + ' stuks';

		// Foto bepalen: EERST de foto die via het dashboard geüpload werd (kolom
		// products.foto, door PHP al omgezet naar de .webp-variant als die bestaat),
		// pas daarna de oude naamgeving image/products/<id>.jpg/.png/.webp, en
		// tot slot het logo. Vroeger stond <id>.jpg eerst, waardoor een nieuwe
		// upload genegeerd werd zolang er nog een oude <id>.jpg bestond.
		productId = parseInt(productId) || 0;
		const imgEl = document.getElementById('modalProductImg');
		const kandidaten = [];
		if (foto && foto.trim() !== '') {
			if (foto.includes('/')) {
				kandidaten.push(foto);
			} else {
				kandidaten.push('image/products/' + foto);
			}
		}
		if (productId > 0) {
			kandidaten.push('image/products/' + productId + '.jpg');
			kandidaten.push('image/products/' + productId + '.png');
			kandidaten.push('image/products/' + productId + '.webp');
		}
		kandidaten.push('image/website-icon.jpg');

		let kIdx = 0;
		imgEl.onerror = function () {
			kIdx++;
			if (kIdx < kandidaten.length) {
				imgEl.src = kandidaten[kIdx];
			} else {
				imgEl.onerror = null;
			}
		};
		imgEl.onload = function () { imgEl.onerror = null; };
		imgEl.style.display = 'inline-block';
		imgEl.src = kandidaten[0];

		document.getElementById('productModal').style.display = 'flex';
	}

	function closeProductModal() {
		const modal = document.getElementById('productModal');
		if (modal) modal.style.display = 'none';
	}

	function logonFirst(){
		toggleAuthOverlay();
		showToast('Log in of maak een account aan om te bestellen.', 'info');
	}

	function toggleAuthOverlay() {
		const overlay = document.getElementById('authOverlay');
		overlay.style.display = getComputedStyle(overlay).display === 'none' ? 'flex' : 'none';
	}

	function toggleProfileOverlay() {
		const overlay = document.getElementById('profileOverlay');
		overlay.style.display = (overlay.style.display === 'none' || overlay.style.display === '') ? 'flex' : 'none';
	}

	/* Uitklapbaar gebruikersmenu in de navigatiebalk */
	function toggleUserMenu(e) {
		if (e) e.stopPropagation();
		const dropdown = document.getElementById('userDropdown');
		const btn = document.getElementById('userMenuBtn');
		if (!dropdown || !btn) return;
		const open = dropdown.classList.toggle('open');
		btn.setAttribute('aria-expanded', open ? 'true' : 'false');
	}

	function closeUserMenu() {
		const dropdown = document.getElementById('userDropdown');
		const btn = document.getElementById('userMenuBtn');
		if (dropdown) dropdown.classList.remove('open');
		if (btn) btn.setAttribute('aria-expanded', 'false');
	}

	function menuOpenCart(e) {
		e.stopPropagation();
		closeUserMenu();
		toggleCartOverlay();
	}

	function menuOpenProfile(e) {
		e.stopPropagation();
		closeUserMenu();
		toggleProfileOverlay();
	}

	document.addEventListener('click', function(e) {
		const menu = document.getElementById('userMenu');
		if (menu && !menu.contains(e.target)) closeUserMenu();
	});

	const profileForm = document.getElementById('profileForm');
	const saveBtn = document.getElementById('saveBtn');
	
	if (profileForm) {
		profileForm.addEventListener('input', function() {
			saveBtn.disabled = false;
			saveBtn.style.backgroundColor = "#f59e0b";
			saveBtn.style.color = "black";
		});
	}

	// Toont/verbergt het formulier "Account verwijderen" in het profiel
	// (met een echt wachtwoordveld i.p.v. prompt(), dat het wachtwoord leesbaar toonde)
	function verwijderAccount() {
		const box = document.getElementById('deleteAccountBox');
		if (!box) return;
		const openen = box.classList.contains('bb-hidden');
		box.classList.toggle('bb-hidden', !openen);
		if (openen) {
			box.scrollIntoView({ behavior: 'smooth', block: 'center' });
			const pw = document.getElementById('deleteWachtwoord');
			if (pw) pw.focus();
		}
	}

	function openTab(tabId) {
		document.querySelectorAll('.tab-content').forEach(tc => tc.classList.remove('active'));
		document.querySelectorAll('.tab-btn').forEach(tb => tb.classList.remove('active'));
		
		document.getElementById(tabId).classList.add('active');
		if(tabId === 'loginTab') document.querySelectorAll('.tab-btn')[0].classList.add('active');
		else document.querySelectorAll('.tab-btn')[1].classList.add('active');
	}

	function showSection(id) {
		document.querySelectorAll('section').forEach(s => s.classList.remove('active'));
		const targetSection = document.getElementById(id);
		if(targetSection) targetSection.classList.add('active');

		const menuCheckbox = document.getElementById('menu-toggle');
		if (menuCheckbox) {
			menuCheckbox.checked = false;
		}

		// Onthoud de geopende pagina in de URL (werkt met F5 en deelbare links):
		// index.php?pagina=<slug>, zodat elke sectie een eigen, indexeerbaar adres heeft.
		// Andere parameters (bv. ?token= voor wachtwoordherstel) blijven staan.
		const slug = targetSection ? targetSection.getAttribute('data-pagina') : null;
		if (slug) {
			const url = new URL(window.location.href);
			url.hash = '';
			if (slug === 'home') url.searchParams.delete('pagina');
			else url.searchParams.set('pagina', slug);
			history.replaceState(null, '', url.pathname + url.search);
			const titel = targetSection.getAttribute('data-titel');
			if (titel) document.title = titel;
		} else {
			history.replaceState(null, '', '#' + id);
		}

		// Zwevende podiumbalk alleen in #huren tonen
		if (typeof updateFloatingPodiumBar === 'function') updateFloatingPodiumBar();
		// Podiumpaneel (opnieuw) binnen het venster laten passen
		if (typeof fitStageCanvas === 'function') fitStageCanvas();
	}

	function updateQty(btn, change, maxStock) {
		const container = btn.closest('.quantity-selector');
		const display = container.querySelector('.qty-display');
		const hiddenInput = container.querySelector('.qty-hidden');
		const minusBtn = container.querySelector('.minus');
		const plusBtn = container.querySelector('.plus');

		let currentVal = parseInt(hiddenInput.value) || 0;
		let newVal = currentVal + change;

		if (newVal < 0) newVal = 0;
		if (newVal > maxStock) newVal = maxStock;

		hiddenInput.value = newVal;
		display.innerText = newVal;

		if (newVal === 0) {
			minusBtn.classList.add('disabled');
		} else {
			minusBtn.classList.remove('disabled');
		}

		if (newVal >= maxStock) {
			plusBtn.classList.add('disabled');
		} else {
			plusBtn.classList.remove('disabled');
		}

		if (typeof syncVisualizer === 'function') syncVisualizer();

		// Alleen wanneer een T-statief wordt toegevoegd, de keuze pop-up openen
		const card = btn.closest('.product-card');
		if (card && card.getAttribute('data-role') === 't_stand' && change > 0 && newVal > currentVal) {
			openTStandModal();
		}
	}

	const isLoggedIn = BB_CONFIG.isLoggedIn;
	const csrfToken = BB_CONFIG.csrfToken;

	function cartRequest(payload) {
		return fetch('cart.php', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(Object.assign({ csrf_token: csrfToken }, payload))
		}).then(r => r.json());
	}

	function addToCart(productId, maxStock, btn) {
		if (!isLoggedIn) {
			logonFirst();
			return;
		}
		const container = btn.closest('.product-card').querySelector('.quantity-selector');
		const hiddenInput = container.querySelector('.qty-hidden');
		const aantal = parseInt(hiddenInput.value) || 0;

		if (aantal <= 0) {
			showToast('Kies eerst een aantal.', 'error');
			return;
		}

		cartRequest({ action: 'add', product_id: productId, aantal: aantal }).then(data => {
			if (!data.success) { showToast(data.error || 'Er ging iets mis.', 'error'); return; }
			renderCart(data);

			bbTrackEvent('Huurproces', 'Product toegevoegd aan winkelwagen', 'Product #' + productId + ' × ' + aantal);

			const display = container.querySelector('.qty-display');
			const minusBtn = container.querySelector('.minus');
			hiddenInput.value = 0;
			display.innerText = 0;
			minusBtn.classList.add('disabled');
			if (typeof syncVisualizer === 'function') syncVisualizer();

			const overlay = document.getElementById('cartOverlay');
			if (overlay.style.display !== 'flex') {
				btn.innerText = 'Toegevoegd!';
				setTimeout(() => { btn.innerText = 'Toevoegen aan winkelwagen'; }, 1200);
			}
		}).catch(() => showToast('Er ging iets mis bij het bijwerken van de winkelwagen.', 'error'));
	}

	function removeCartItem(productId) {
		cartRequest({ action: 'remove', product_id: productId }).then(data => {
			if (!data.success) { showToast(data.error || 'Er ging iets mis.', 'error'); return; }
			renderCart(data);
		});
	}

	function clearCart() {
		if (!confirm('Winkelwagen volledig leegmaken?')) return;
		cartRequest({ action: 'clear' }).then(data => {
			if (!data.success) { showToast(data.error || 'Er ging iets mis.', 'error'); return; }
			renderCart(data);
		});
	}

	function toggleCartOverlay() {
		if (!isLoggedIn) { logonFirst(); return; }
		const overlay = document.getElementById('cartOverlay');
		const opening = (overlay.style.display === 'none' || overlay.style.display === '');
		overlay.style.display = opening ? 'flex' : 'none';
		if (opening) {
			bbTrackEvent('Huurproces', 'Winkelwagen geopend');
			cartRequest({ action: 'list' }).then(data => { if (data.success) renderCart(data); });
		}
	}

	// Vaste pakketprijs: zoekt een set met vaste_prijs waarvan de items exact
	// overeenkomen met de inhoud van de winkelwagen. Geeft null terug als er
	// geen exacte match is (dan geldt de som van de losse producten).
	function getFixedPriceSetForCart(items) {
		if (!items || !items.length) return null;

		const cartMap = {};
		items.forEach(it => {
			cartMap[it.product_id] = (cartMap[it.product_id] || 0) + (parseInt(it.aantal) || 0);
		});

		for (const set of POPULAR_SETS) {
			if (set.vaste_prijs === null || set.vaste_prijs === undefined || !set.items.length) continue;

			const setMap = {};
			let verdubbeld = false;
			set.items.forEach(it => {
				if (setMap[it.product_id] !== undefined) verdubbeld = true;
				setMap[it.product_id] = parseInt(it.aantal) || 0;
			});
			if (verdubbeld) continue;

			const cartKeys = Object.keys(cartMap);
			const setKeys = Object.keys(setMap);
			if (cartKeys.length !== setKeys.length) continue;

			if (setKeys.every(k => cartMap[k] === setMap[k])) {
				return { set: set, dagPrijs: parseFloat(set.vaste_prijs) };
			}
		}
		return null;
	}

	// HTML-escape voor database-teksten die via innerHTML gerenderd worden
	// (productnamen in de winkelwagen, setnamen in de populaire sets, ...)
	function escSet(value) {
		return String(value ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
	}

	// Actieve kortingscode (server-side gecontroleerd via cart.php)
	let appliedDiscount = null;

	function applyDiscountCode() {
		if (!isLoggedIn) {
			logonFirst();
			return;
		}
		const input = document.getElementById('kortingscodeInput');
		const raw = input ? (input.value || '').trim().toUpperCase().replace(/\s+/g, '') : '';
		if (!raw) {
			showToast('Vul eerst een kortingscode in.', 'error');
			return;
		}
		const btn = document.getElementById('kortingscodeBtn');
		if (btn) btn.disabled = true;
		cartRequest({ action: 'check_discount', code: raw }).then(data => {
			if (btn) btn.disabled = false;
			if (!data || !data.success || !data.discount) {
				appliedDiscount = null;
				showToast(data && data.error ? data.error : 'Deze kortingscode is niet geldig.', 'error');
				if (typeof lastCartData !== 'undefined' && lastCartData) renderCart(lastCartData);
				return;
			}
			appliedDiscount = data.discount;
			showToast('Kortingscode ' + data.discount.code + ' toegepast!', 'success');
			if (typeof lastCartData !== 'undefined' && lastCartData) renderCart(lastCartData);
		}).catch(() => {
			if (btn) btn.disabled = false;
			showToast('Kortingscode kon niet gecontroleerd worden. Probeer het opnieuw.', 'error');
		});
	}

	function removeDiscountCode() {
		appliedDiscount = null;
		const input = document.getElementById('kortingscodeInput');
		if (input) input.value = '';
		if (typeof lastCartData !== 'undefined' && lastCartData) renderCart(lastCartData);
	}

	function renderCart(data) {
		if (data.unavailable) {
			calUnavailable = new Set(data.unavailable);
			renderCalendarGrid();
		}

		const badge = document.getElementById('cartBadge');
		badge.innerText = data.count;
		badge.classList.toggle('bb-hidden', !(data.count > 0));

		const list = document.getElementById('cartItemsList');
		const empty = document.getElementById('cartEmptyMsg');
		const checkoutBox = document.getElementById('cartCheckoutBox');

		if (!data.items.length) {
			list.innerHTML = '';
			empty.style.display = 'block';
			checkoutBox.style.display = 'none';
			document.getElementById('cartTotal').innerText = '€0';
			const vakLeeg = document.getElementById('spotifyVak');
			if (vakLeeg) vakLeeg.classList.add('bb-hidden');
			const kortingLeeg = document.getElementById('kortingsregel');
			if (kortingLeeg) kortingLeeg.style.display = 'none';
			return;
		}

		empty.style.display = 'none';
		checkoutBox.style.display = 'block';

		// Spotify-vak enkel tonen als er een DJ (role 'dj') in de winkelwagen zit
		const spotifyVak = document.getElementById('spotifyVak');
		if (spotifyVak) spotifyVak.classList.toggle('bb-hidden', !data.items.some(it => it.role === 'dj'));

		list.innerHTML = data.items.map(item => `
			<div class="cart-row">
				<span class="cart-name">${escSet(item.naam)}</span>
				<span>€${bbPrijs(item.prijs)}</span>
				<span class="cart-qty-display" title="Aantal">× ${item.aantal}</span>
				<span class="cart-subtotal">€${bbPrijs(item.subtotaal)}</span>
				<button type="button" class="btn-icon-remove" data-bb-action="removeCartItem" data-product-id="${item.product_id}" title="Verwijderen" aria-label="Verwijderen">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path></svg>
				</button>
			</div>
		`).join('');

		// Live totaalprijs met staffel dagen: dag 1 = 100%, extra dag = 25%
		// (percentage komt uit config.php via BB_CONFIG.staffelExtraDag)
		lastCartData = data;
		const rendagen = getSelectedRentalDays();
		const staffelExtraDag = (typeof BB_CONFIG.staffelExtraDag === 'number') ? BB_CONFIG.staffelExtraDag : 0.25;
		const staffelFactor = 1 + staffelExtraDag * (rendagen - 1);

		// Bij een exact passend pakket met vaste_prijs telt de pakketdagprijs
		// i.p.v. de som van de losse producten
		const fixedSet = getFixedPriceSetForCart(data.items);
		let staffelTotaal;
		let totaalLabel = '';
		if (fixedSet) {
			staffelTotaal = fixedSet.dagPrijs * staffelFactor;
			totaalLabel = ' — pakketprijs "' + fixedSet.set.naam + '"';
		} else {
			staffelTotaal = data.items.reduce((som, it) => som + it.prijs * it.aantal, 0) * staffelFactor;
		}
		// KORTINGSCODE: percentage over het subtotaal of vast bedrag,
		// eindtotaal blijft minimaal €0,00
		let eindTotaal = staffelTotaal;
		const kortingEl = document.getElementById('kortingsregel');
		const hiddenCodeEl = document.getElementById('toegepasteKortingscode');
		if (appliedDiscount) {
			let korting = appliedDiscount.korting_type === 'percentage'
				? staffelTotaal * (parseFloat(appliedDiscount.korting_waarde) / 100)
				: parseFloat(appliedDiscount.korting_waarde);
			korting = Math.min(Math.max(0, korting), staffelTotaal);
			eindTotaal = staffelTotaal - korting;
			if (kortingEl) {
				kortingEl.style.display = 'block';
				kortingEl.innerText = '🎟️ Kortingscode ' + appliedDiscount.code + ': -€' + bbPrijs(korting) + (appliedDiscount.korting_type === 'percentage' ? ' (' + appliedDiscount.korting_waarde + '%)' : '');
			}
			if (hiddenCodeEl) hiddenCodeEl.value = appliedDiscount.code;
			const verwijderBtn = document.getElementById('kortingscodeVerwijder');
			const codeBtn = document.getElementById('kortingscodeBtn');
			if (verwijderBtn) verwijderBtn.style.display = 'inline-block';
			if (codeBtn) codeBtn.style.display = 'none';
		} else {
			if (kortingEl) kortingEl.style.display = 'none';
			if (hiddenCodeEl) hiddenCodeEl.value = '';
			const verwijderBtn = document.getElementById('kortingscodeVerwijder');
			const codeBtn = document.getElementById('kortingscodeBtn');
			if (verwijderBtn) verwijderBtn.style.display = 'none';
			if (codeBtn) codeBtn.style.display = 'inline-block';
		}
		document.getElementById('cartTotal').innerText = '€' + bbPrijs(eindTotaal) + ' (' + rendagen + ' ' + (rendagen === 1 ? 'dag' : 'dagen') + ')' + totaalLabel;
	}

	let calUnavailable = new Set(BB_CONFIG.cartUnavailableDates || []);
	const calMinDate = new Date(new Date().setHours(0, 0, 0, 0));
	const calMaxDate = new Date(calMinDate.getTime() + BB_CONFIG.availabilityWindowDays * 24 * 60 * 60 * 1000);
	let calDisplayMonth = new Date(calMinDate.getFullYear(), calMinDate.getMonth(), 1);
	let calSelectStart = null;
	let calSelectEnd = null;

	function fmtDate(d) {
		return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
	}

	function calNav(delta) {
		const next = new Date(calDisplayMonth.getFullYear(), calDisplayMonth.getMonth() + delta, 1);
		const minMonth = new Date(calMinDate.getFullYear(), calMinDate.getMonth(), 1);
		const maxMonth = new Date(calMaxDate.getFullYear(), calMaxDate.getMonth(), 1);
		if (next < minMonth || next > maxMonth) return;
		calDisplayMonth = next;
		renderCalendarGrid();
	}

	function hasUnavailableInRange(start, end) {
		let cur = new Date(start);
		while (cur <= end) {
			if (calUnavailable.has(fmtDate(cur))) return true;
			cur.setDate(cur.getDate() + 1);
		}
		return false;
	}

	function calPickDay(dateStr) {
		const picked = new Date(dateStr + 'T00:00:00');

		if (!calSelectStart || (calSelectStart && calSelectEnd)) {
			calSelectStart = picked;
			calSelectEnd = null;
		} else if (picked < calSelectStart) {
			calSelectStart = picked;
			calSelectEnd = null;
		} else if (hasUnavailableInRange(calSelectStart, picked)) {
			showToast('Deze periode bevat een dag waarop een product uit je winkelwagen niet beschikbaar is. Kies een andere periode.', 'error');
			calSelectStart = picked;
			calSelectEnd = null;
		} else {
			calSelectEnd = picked;
		}

		document.getElementById('startdatum').value = calSelectStart ? fmtDate(calSelectStart) : '';
		document.getElementById('einddatum').value = calSelectEnd ? fmtDate(calSelectEnd) : '';

		const label = document.getElementById('rentalPeriodLabel');
		if (calSelectStart && calSelectEnd) {
			label.innerText = 'Periode: ' + fmtDate(calSelectStart) + ' tot ' + fmtDate(calSelectEnd);
		} else if (calSelectStart) {
			label.innerText = 'Startdatum: ' + fmtDate(calSelectStart) + ' — kies nu een einddatum.';
		} else {
			label.innerText = 'Kies een start- en einddatum in de kalender.';
		}

		// Totale huurprijs herberekenen op basis van het aantal gekozen dagen
		if (typeof lastCartData !== 'undefined' && lastCartData) {
			renderCart(lastCartData);
		}

		renderCalendarGrid();
	}

	function renderCalendarGrid() {
		const grid = document.getElementById('calGrid');
		if (!grid) return;

		const year = calDisplayMonth.getFullYear();
		const month = calDisplayMonth.getMonth();
		const monthNames = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
		document.getElementById('calMonthLabel').innerText = monthNames[month] + ' ' + year;

		const firstDay = new Date(year, month, 1);
		const startOffset = (firstDay.getDay() + 6) % 7;
		const daysInMonth = new Date(year, month + 1, 0).getDate();

		let html = '';
		['Ma', 'Di', 'Wo', 'Do', 'Vr', 'Za', 'Zo'].forEach(d => {
			html += `<div class="cal-weekday">${d}</div>`;
		});
		for (let i = 0; i < startOffset; i++) {
			html += '<div></div>';
		}
		for (let day = 1; day <= daysInMonth; day++) {
			const d = new Date(year, month, day);
			const dStr = fmtDate(d);
			const isPast = d < calMinDate;
			const isUnavailable = calUnavailable.has(dStr);
			const inSelectedRange = calSelectStart && (
				(calSelectEnd && d >= calSelectStart && d <= calSelectEnd) ||
				(!calSelectEnd && dStr === fmtDate(calSelectStart))
			);

			// Kleuren via CSS-classes (donker thema, zie .cal-day in css/stylesheet.css)
			let klasse = 'cal-day';
			const clickable = !(isPast || isUnavailable);
			if (isPast) klasse += ' cal-day-past';
			else if (isUnavailable) klasse += ' cal-day-unavailable';
			if (inSelectedRange) klasse += ' cal-day-selected';

			html += `<div class="${klasse}" ${clickable ? `data-bb-action="calPickDay" data-date="${dStr}"` : ''} title="${isUnavailable ? 'Niet beschikbaar' : ''}">${day}</div>`;
		}

		grid.innerHTML = html;
	}

	renderCalendarGrid();

	const checkoutFormEl = document.getElementById('checkoutForm');
	if (checkoutFormEl) {
		checkoutFormEl.addEventListener('submit', function (e) {
			const start = document.getElementById('startdatum').value;
			const end = document.getElementById('einddatum').value;
			if (!start || !end) {
				e.preventDefault();
				showToast('Kies eerst een volledige huurperiode in de kalender.', 'error');
			}
		});

		// Live herberekening van de totaalprijs (incl. staffel en pakketprijs)
		// zodra de huurtijden worden ingevuld of aangepast
		['change', 'input'].forEach(evtName => {
			checkoutFormEl.querySelectorAll('input[name="Tijd_Van"], input[name="Tijd_Tot"]').forEach(tijdInput => {
				tijdInput.addEventListener(evtName, function () {
					if (typeof lastCartData !== 'undefined' && lastCartData) {
						renderCart(lastCartData);
					}
				});
			});
		});
	}

const ROLE_CONFIG = {
		top:              { kind: 'lane',    standHeight: 300, draw: drawTopCabinet,     label: 'Top' },
		big_speaker:      { kind: 'lane',    standHeight: 315, draw: drawBigSpeaker,     label: 'Grote Speaker 15"' },
		small_speaker:    { kind: 'lane',    standHeight: 280, draw: drawSmallSpeaker,   label: 'Kleine Speaker 12"' },
		battery_speaker:  { kind: 'lane',    standHeight: 235, draw: drawBatterySpeaker, label: 'JBL EON One Compact' },
		light:            { kind: 'lane',    standHeight: 360, draw: drawLightStand,     label: 'Licht' },
		gigbar:           { kind: 'lane',    standHeight: 355, draw: drawGigbar,         label: 'Lichtbar (GigBAR)' },
		t_stand:          { kind: 'lane',    standHeight: 350, draw: drawTStand,         label: 'T-statief' },
		moving_head:      { kind: 'lane',    standHeight: 260, draw: drawMovingHead,     label: 'Moving Head' },
		wash_moving_head: { kind: 'lane',    standHeight: 255, draw: drawWashMovingHead, label: 'Wash Moving Head' },
		washer:           { kind: 'lane',    standHeight: 240, draw: drawWasher,         label: 'Washer' },
		laser:            { kind: 'center',  standHeight: 280, draw: drawLaser,          label: 'Laser' },
		par_light:        { kind: 'floor',   draw: drawParFloorLight,                    label: 'Par Spot (vloerlicht)' },
		pin_pointer:      { kind: 'lane',    standHeight: 200, draw: drawPinPointer,     label: 'Pin Pointer' },
		microphone:       { kind: 'center',  standHeight: 165, draw: drawMicrophone,     label: 'Microfoon' },
		smoke_vertical:   { kind: 'machine',                                             label: 'Verticale Rook' },
		smoke_horizontal: { kind: 'machine',                                             label: 'Horizontale Rook' },
		low_fogger:       { kind: 'machine',                                             label: 'Low Fogger' },
		co2_jet:          { kind: 'machine',                                             label: 'CO² Jet' },
		hazer:            { kind: 'machine',                                             label: 'Hazer' },
		cold_spark:       { kind: 'machine',                                             label: 'Cold Spark' },
		sub:              { kind: 'ground',                                              label: 'Sub' },
		monitor:          { kind: 'front',                                               label: 'Monitor' },
		floor_light:      { kind: 'floor',                                               label: 'LED-bar' },
		effect:           { kind: 'toggle',                                              label: 'Effect' },
		dj:               { kind: 'toggle',                                              label: 'DJ' },
		dj_booth:         { kind: 'toggle',                                              label: 'DJ-booth' }
	};

	// Rollen die aan een T-statief gehangen kunnen worden
	const MOUNTABLE_LIGHT_ROLES = ['moving_head', 'wash_moving_head', 'washer', 'par_light', 'pin_pointer', 'laser'];

	let visualState = {};
	let lastTotals = {};
	let tStandAssignments = []; // Bijv. [ ['moving_head', 'par_light', null, null], ... ]

	function syncVisualizer() {
		const totals = {};

		document.querySelectorAll('.product-card').forEach(card => {
			const role = card.getAttribute('data-role');
			if (!role || !ROLE_CONFIG[role]) return;

			const qtyInput = card.querySelector('.qty-hidden');
			if (!qtyInput) return;

			const qty = parseInt(qtyInput.value) || 0;
			totals[role] = (totals[role] || 0) + qty;
		});

		lastTotals = totals;

		// Aantal actieve T-statieven op het podium synchroniseren
		// (geen limiet meer: elk geselecteerd statief wordt ook getekend)
		const tStandCount = totals['t_stand'] || 0;

		while (tStandAssignments.length < tStandCount) {
			tStandAssignments.push([null, null, null, null]);
		}
		if (tStandAssignments.length > tStandCount) {
			tStandAssignments.length = tStandCount;
		}

		// Controleer of alle toegewezen lichten nog steeds geselecteerd zijn
		const usedByTStands = {};
		for (let s = 0; s < tStandAssignments.length; s++) {
			for (let i = 0; i < 4; i++) {
				const r = tStandAssignments[s][i];
				if (r) {
					if ((usedByTStands[r] || 0) < (totals[r] || 0)) {
						usedByTStands[r] = (usedByTStands[r] || 0) + 1;
					} else {
						tStandAssignments[s][i] = null;
					}
				}
			}
		}

		// Toon/verberg bewerk-knop onder het canvas
		const editBtn = document.getElementById('editTStandBtn');
		if (editBtn) {
			editBtn.style.display = tStandCount > 0 ? 'block' : 'none';
		}

		const nextState = {};
		Object.keys(ROLE_CONFIG).forEach(role => {
			const actual = totals[role] || 0;
			const mounted = usedByTStands[role] || 0;
			const standalone = Math.max(0, actual - mounted);
			// Geen weergavelimiet: elk geselecteerd losstaand product wordt
			// daadwerkelijk op het podium geplaatst (de auto-zoom maakt dat mogelijk)
			nextState[role] = { count: standalone, actual: actual, max: standalone };
		});
		visualState = nextState;

		// Upsell-tip: bewegend licht (incl. T-statieven & gigbar) zonder rookmachine/hazer
		const smokeTip = document.getElementById('smokeTip');
		if (smokeTip) {
			const heeftLichtStralen = ['moving_head', 'wash_moving_head', 'laser', 't_stand', 'gigbar'].some(r => (totals[r] || 0) > 0);
			const heeftRook = ['effect', 'smoke_vertical', 'smoke_horizontal', 'low_fogger', 'co2_jet', 'hazer'].some(r => (totals[r] || 0) > 0);
			smokeTip.style.display = (heeftLichtStralen && !heeftRook) ? 'block' : 'none';
		}

		// Live dagprijs van de huidige opstelling bijwerken
		if (typeof updateSetupPriceBox === 'function') updateSetupPriceBox();
		// Selectie-badges in de categoriebalken bijwerken
		if (typeof updateCatBadges === 'function') updateCatBadges();
		// Zichtbare onderdelen (knoppen/tip/prijsbox) kunnen mee veranderen -> canvas opnieuw in het venster passen
		if (typeof fitStageCanvas === 'function') fitStageCanvas();
	}

	// ============================================================
	// INKLAPBARE CATEGORIEEN IN #RentForm (accordion-stijl)
	// ============================================================
	function toggleCatHeader(headerBtn) {
		const blok = headerBtn.closest('.cat-accordion');
		if (!blok) return;
		setCatOpen(blok, !blok.classList.contains('open'));
	}

	function setCatOpen(blok, open) {
		if (!blok) return;
		const body = blok.querySelector('.cat-body');
		if (!body) return;
		blok.classList.toggle('open', open);
		body.style.display = open ? 'block' : 'none';
		const header = blok.querySelector('.cat-header');
		if (header) header.setAttribute('aria-expanded', open ? 'true' : 'false');
	}

	function setAllCatsOpen(open) {
		document.querySelectorAll('#RentForm .cat-accordion').forEach(blok => setCatOpen(blok, open));
	}

	// Gekleurde badge per categorie met het aantal geselecteerde stuks
	function updateCatBadges() {
		document.querySelectorAll('.cat-accordion').forEach(blok => {
			const badge = blok.querySelector('.cat-badge');
			if (!badge) return;
			let geselecteerd = 0;
			blok.querySelectorAll('.product-card .qty-hidden').forEach(inp => {
				geselecteerd += parseInt(inp.value) || 0;
			});
			if (geselecteerd > 0) {
				badge.innerText = geselecteerd + ' geselecteerd';
				badge.style.display = 'inline-block';
			} else {
				badge.style.display = 'none';
			}
		});
	}

	// "N producten"-teller in elke categoriebalk vullen
	function initCatCounters() {
		document.querySelectorAll('.cat-accordion').forEach(blok => {
			const aantal = blok.querySelectorAll('.product-card').length;
			const cnt = blok.querySelector('.cat-count');
			if (cnt) cnt.innerText = aantal + ' product' + (aantal === 1 ? '' : 'en');
		});
	}

	// Live zoekveld: treffers blijven zichtbaar (en de categorie klapt open),
	// niet-treffers verdwijnen; bij leeg veld keert alles terug
	function initProductSearch() {
		const zoekveld = document.getElementById('productZoekveld');
		if (!zoekveld) return;

		zoekveld.addEventListener('input', function () {
			const q = zoekveld.value.trim().toLowerCase();

			document.querySelectorAll('#RentForm .cat-accordion').forEach(blok => {
				let treffers = 0;
				blok.querySelectorAll('.product-card').forEach(kaart => {
					const naamEl = kaart.querySelector('h4');
					const naam = naamEl ? naamEl.innerText.toLowerCase() : '';
					const match = q === '' || naam.includes(q);
					kaart.style.display = match ? '' : 'none';
					if (match) treffers++;
				});

				if (q !== '') {
					setCatOpen(blok, treffers > 0);
				}
			});
		});
	}

	// ASSORTIMENTPAGINA: live zoeken op naam, categorie en beschrijving.
	// Categorieën zonder treffer verdwijnen, net als hun knop in de categorie-index.
	function initAssortimentSearch() {
		const zoekveld = document.getElementById('assortimentZoekveld');
		if (!zoekveld) return;
		const leegMelding = document.getElementById('assortimentGeenResultaat');

		zoekveld.addEventListener('input', function () {
			const q = zoekveld.value.trim().toLowerCase();
			let totaal = 0;

			document.querySelectorAll('#assortiment .cat-accordion').forEach(blok => {
				const catNaam = (blok.querySelector('.cat-name') || {}).textContent || '';
				const catMatch = q !== '' && catNaam.toLowerCase().includes(q);
				let treffers = 0;
				blok.querySelectorAll('.assortiment-card').forEach(kaart => {
					const tekst = (kaart.getAttribute('data-zoek') || '').toLowerCase();
					const match = q === '' || catMatch || tekst.includes(q);
					kaart.style.display = match ? '' : 'none';
					if (match) treffers++;
				});
				blok.style.display = treffers > 0 ? '' : 'none';
				if (q !== '' && treffers > 0) setCatOpen(blok, true);
				const chip = document.querySelector('.assortiment-chip[data-target="' + blok.id + '"]');
				if (chip) chip.style.display = treffers > 0 ? '' : 'none';
				totaal += treffers;
			});

			if (leegMelding) leegMelding.style.display = totaal === 0 ? 'block' : 'none';
		});
	}

	// ASSORTIMENTPAGINA: aantal kiezen (eigen klassen, zodat de podium-visualizer
	// en de prijsberekening van #huren deze kaarten negeren)
	function assortimentQty(btn, change) {
		const kaart = btn.closest('.assortiment-card');
		if (!kaart) return;
		const max = parseInt(kaart.getAttribute('data-max-stock')) || 0;
		const display = kaart.querySelector('.assort-qty-display');
		let aantal = (parseInt(display.textContent) || 1) + change;
		if (aantal < 1) aantal = 1;
		if (aantal > max) aantal = max;
		display.textContent = aantal;
		kaart.querySelector('.assort-minus').classList.toggle('disabled', aantal <= 1);
		kaart.querySelector('.assort-plus').classList.toggle('disabled', aantal >= max);
	}

	function assortimentAddToCart(btn) {
		if (!isLoggedIn) { logonFirst(); return; }
		const kaart = btn.closest('.assortiment-card');
		if (!kaart) return;
		const productId = parseInt(kaart.getAttribute('data-product-id')) || 0;
		const display = kaart.querySelector('.assort-qty-display');
		const aantal = parseInt(display.textContent) || 0;
		if (productId <= 0 || aantal <= 0) return;

		btn.disabled = true;
		cartRequest({ action: 'add', product_id: productId, aantal: aantal }).then(data => {
			if (!data.success) { showToast(data.error || 'Er ging iets mis.', 'error'); return; }
			renderCart(data);
			bbTrackEvent('Huurproces', 'Product toegevoegd vanuit assortiment', 'Product #' + productId + ' × ' + aantal);
			const naam = (kaart.querySelector('h4') || {}).textContent || 'Product';
			showToast(naam + ' (' + aantal + '×) toegevoegd aan je winkelwagen.', 'success');
			btn.textContent = 'Toegevoegd!';
			setTimeout(() => { btn.textContent = 'In winkelwagen'; }, 1200);
			display.textContent = 1;
			assortimentQty(btn, 0);
		}).catch(() => showToast('Er ging iets mis bij het bijwerken van de winkelwagen.', 'error'))
		  .finally(() => { btn.disabled = false; });
	}

	// Live dagprijs van de huidige podiumopstelling (excl. eventuele meerdaagse korting)
	function updateSetupPriceBox() {
		// De zwevende mobiele podiumbalk toont dezelfde live dagprijs
		const barPrijsEl = document.getElementById('podiumBarPrijs');
		let dagPrijsBalk = 0;

		let dagPrijs = 0;
		const gekozen = [];
		document.querySelectorAll('.product-card').forEach(card => {
			const qtyInput = card.querySelector('.qty-hidden');
			const qty = qtyInput ? (parseInt(qtyInput.value) || 0) : 0;
			if (qty > 0) {
				const unitPrice = parseFloat(qtyInput.getAttribute('data-unitprice')) || 0;
				dagPrijs += unitPrice * qty;
				gekozen.push({ product_id: card.dataset.productId, aantal: qty });
			}
		});
		const vasteSet = getFixedPriceSetForCart(gekozen); // zelfde pakketprijs als in de winkelwagen
		if (vasteSet) dagPrijs = vasteSet.dagPrijs;
		dagPrijsBalk = dagPrijs;

		if (barPrijsEl) barPrijsEl.innerText = '€' + bbPrijs(dagPrijsBalk);

		const boxEl = document.getElementById('setupPriceBox');
		if (!boxEl) return;

		const waardeEl = document.getElementById('setupPriceValue');
		if (waardeEl) waardeEl.innerText = '€' + bbPrijs(dagPrijs);
		boxEl.style.display = dagPrijs > 0 ? 'flex' : 'none';
	}

	// ============================================================
	// PODIUM OPEN/DICHT (mobiel) + ZWEVENDE 'BEKIJK PODIUM'-BALK
	// Op smalle schermen start het podium ingeklapt; de zwevende balk
	// (en de titelknop op het paneel) opent én sluit het podium.
	// Desktop (>900px) toont het paneel altijd volledig open.
	// ============================================================
	function isMobileLayout() {
		return window.matchMedia('(max-width: 900px)').matches;
	}

	function podiumIsOpen() {
		const stage = document.getElementById('visualizer-container');
		return !!stage && !stage.classList.contains('collapsed');
	}

	function updatePodiumToggleUI() {
		const stage = document.getElementById('visualizer-container');
		const btn = document.getElementById('podiumToggleBtn');
		if (!stage || !btn) return;
		const open = !stage.classList.contains('collapsed');
		btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		const chevron = btn.querySelector('.stage-toggle-chevron');
		if (chevron) chevron.textContent = open ? '▴' : '▾';
		const label = btn.querySelector('.stage-toggle-label');
		if (label) label.textContent = open ? 'Podium verbergen' : 'Podium bekijken';
	}

	function setPodiumOpen(open) {
		const stage = document.getElementById('visualizer-container');
		if (!stage) return;
		if (!isMobileLayout()) open = true; // desktop: paneel altijd open
		stage.classList.toggle('collapsed', !open);
		updatePodiumToggleUI();
		if (typeof fitStageCanvas === 'function') fitStageCanvas();
		updateFloatingPodiumBar();
	}

	// Wordt aangeroepen door de zwevende balk en de titelknop op het paneel:
	// klik = open (en naar het podium scrollen), nogmaals klik = dicht.
	function togglePodium() {
		const stage = document.getElementById('visualizer-container');
		if (!stage) return;
		if (podiumIsOpen() && isMobileLayout()) {
			setPodiumOpen(false);
		} else {
			setPodiumOpen(true);
			stage.scrollIntoView({ behavior: 'smooth', block: 'start' });
		}
	}

	function updateFloatingPodiumBar() {
		const bar = document.getElementById('floatingPodiumBar');
		if (!bar) return;
		const huren = document.getElementById('huren');
		const inHuren = !!(huren && huren.classList.contains('active'));
		// Op mobiel in #huren is de balk altijd zichtbaar: de knop is de open/dicht-toggle
		const toon = isMobileLayout() && inHuren;
		bar.classList.toggle('visible', toon);
		bar.setAttribute('aria-hidden', toon ? 'false' : 'true');
		const label = document.getElementById('podiumBarBtnLabel');
		if (label) label.textContent = podiumIsOpen() ? 'Sluit podium' : 'Bekijk podium';
	}

	window.addEventListener('scroll', updateFloatingPodiumBar, { passive: true });
	window.addEventListener('resize', function () {
		if (typeof fitStageCanvas === 'function') fitStageCanvas();
		updateFloatingPodiumBar();
	});

	function openTStandModal() {
		const modal = document.getElementById('tStandModal');
		if (!modal) return;
		renderTStandModal();
		modal.style.display = 'flex';
	}

	function closeTStandModal() {
		const modal = document.getElementById('tStandModal');
		if (!modal) return;
		modal.style.display = 'none';
	}

	function setTStandSlot(standIdx, slotIdx, roleValue) {
		if (!tStandAssignments[standIdx]) return;
		tStandAssignments[standIdx][slotIdx] = roleValue || null;
		syncVisualizer();
		renderTStandModal();
	}

	function renderTStandModal() {
		const body = document.getElementById('tStandModalBody');
		if (!body) return;

		if (tStandAssignments.length === 0) {
			body.innerHTML = '<p class="tstand-empty">Er is momenteel geen T-statief geselecteerd.</p>';
			return;
		}

		const assignedCounts = {};
		tStandAssignments.forEach(slots => {
			slots.forEach(r => {
				if (r) assignedCounts[r] = (assignedCounts[r] || 0) + 1;
			});
		});

		const hasAnySelectedLights = MOUNTABLE_LIGHT_ROLES.some(r => (lastTotals[r] || 0) > 0);
		let html = '';

		if (!hasAnySelectedLights) {
			html += `
				<div class="tstand-warning">
					Er staan momenteel nog geen lichten op de visualisatie. Sluit dit venster, voeg eerst lichten toe (bv. Moving Head, Par Spot, Washer, Laser of Pin Pointer) en open daarna deze instellingen opnieuw.
				</div>
			`;
		}

		tStandAssignments.forEach((slots, sIdx) => {
			const sideLabel = tStandAssignments.length === 2 ? (sIdx === 0 ? ' (Links)' : ' (Rechts)') : '';
			html += `
				<div class="tstand-card">
					<h4 class="tstand-title">T-statief #${sIdx + 1}${sideLabel}</h4>
					<div class="tstand-grid">
			`;

			for (let slotIdx = 0; slotIdx < 4; slotIdx++) {
				const currentVal = slots[slotIdx] || '';
				html += `
					<div>
						<label class="tstand-label">Positie ${slotIdx + 1}:</label>
						<select data-bb-change="setTStandSlot" data-stand="${sIdx}" data-slot="${slotIdx}"
							class="tstand-select">
							<option value="">-- Leeg --</option>
				`;

				MOUNTABLE_LIGHT_ROLES.forEach(role => {
					const totalSelected = lastTotals[role] || 0;
					if (totalSelected <= 0) return;

					const usedElsewhere = (assignedCounts[role] || 0) - (currentVal === role ? 1 : 0);
					const freeCount = totalSelected - usedElsewhere;
					const selectedAttr = currentVal === role ? 'selected' : '';
					const disabledAttr = freeCount <= 0 ? 'disabled' : '';
					const label = ROLE_CONFIG[role].label || role;

					html += `<option value="${role}" ${selectedAttr} ${disabledAttr}>${label} (${Math.max(0, freeCount)} vrij)</option>`;
				});

				html += `
						</select>
					</div>
				`;
			}

			html += `
					</div>
				</div>
			`;
		});

		body.innerHTML = html;
	}

	const canvas = document.getElementById('stageCanvas');
	let ctx = null;
	if (canvas) {
		ctx = canvas.getContext('2d');
	}

	const STAGE_W = 900;
	const STAGE_H = 562.5;

	const MODE_SPEED = { party: 1, calm: 0.3 };
	let stageMode = 'party';
	let blackoutOn = false;
	let smokeTestOn = false;

	function resizeCanvas() {
		if (!canvas || !ctx) return;
		const rect = canvas.parentElement.getBoundingClientRect();
		const dpr = window.devicePixelRatio || 1;
		canvas.width = rect.width * dpr;
		canvas.height = rect.height * dpr;
		const scale = dpr * rect.width / STAGE_W;
		ctx.setTransform(scale, 0, 0, scale, 0, 0);
	}

	if (canvas) {
		new ResizeObserver(resizeCanvas).observe(canvas.parentElement);
	}

	// ============================================================
	// FIT: canvasbreedte zo begrenzen dat het HELE podiumpaneel
	// (canvas + hint + modusknoppen + prijs + knoppen) binnen het
	// browservenster past, zonder dat de klant hoeft te scrollen.
	// De wrap houdt dabei de vaste verhouding STAGE_W:STAGE_H (16:10),
	// dus de breedte wordt begrensd op basis van de beschikbare hoogte.
	// ============================================================
	function fitStageCanvas() {
		const stage = document.getElementById('visualizer-container');
		if (!canvas || !stage || !stage.offsetParent) return;
		const wrap = canvas.parentElement;
		const mobile = isMobileLayout();
		if (!mobile) stage.classList.remove('collapsed'); // desktop altijd open
		if (mobile && stage.classList.contains('collapsed')) {
			wrap.style.maxWidth = '';
			return;
		}
		const cs = getComputedStyle(stage);
		const padY = (parseFloat(cs.paddingTop) || 0) + (parseFloat(cs.paddingBottom) || 0);
		const padX = (parseFloat(cs.paddingLeft) || 0) + (parseFloat(cs.paddingRight) || 0);

		// Beschikbare hoogte voor het hele paneel binnen het venster
		let availH;
		if (mobile) {
			// sticky header (82px) bovenaan + ruimte voor zwevende podiumbalk onderaan (148px) + marge
			availH = window.innerHeight - 82 - 148 - 8;
		} else {
			const huren = document.getElementById('huren');
			const rentTop = parseFloat(getComputedStyle(huren).getPropertyValue('--rent-top')) || 96;
			availH = window.innerHeight - rentTop - 12;
		}

		// Hoogte van alle andere paneel-onderdelen (knoppen, prijs, tip, ...)
		let othersH = 0;
		Array.prototype.forEach.call(stage.children, function (el) {
			if (el === wrap) return;
			const es = getComputedStyle(el);
			if (es.display === 'none' || es.visibility === 'hidden') return;
			othersH += el.offsetHeight + (parseFloat(es.marginTop) || 0) + (parseFloat(es.marginBottom) || 0);
		});

		const availWrapH = availH - padY - othersH;
		const availWrapW = stage.clientWidth - padX;
		const ratio = STAGE_W / STAGE_H; // 16/10
		let w = Math.min(availWrapW, availWrapH * ratio);
		if (!isFinite(w) || w <= 0) w = availWrapW;
		w = Math.max(120, Math.min(w, availWrapW));
		wrap.style.maxWidth = Math.floor(w) + 'px';
	}

	let smokeParticles = [];
	for (let i = 0; i < 50; i++) {
		smokeParticles.push({
			x: Math.random() * STAGE_W, y: Math.random() * STAGE_H,
			radius: Math.random() * 80 + 30, alpha: Math.random() * 0.12 + 0.02,
			speedX: (Math.random() - 0.5) * 0.3, speedY: -Math.random() * 0.2 - 0.05
		});
	}

	// Klikbare rookmachines en hazers naast de DJ + extra rookwolken bij klik
	let clickableMachines = [];
	let machineBursts = {};
	let burstClouds = [];

	// Vonkdeeltjes voor de cold sparks (omhoog geschoten, vallen met zwaartekracht)
	let sparkParticles = [];

	// Klik op een cold spark: korte, krachtige vonkfontein
	function triggerColdSparks(machine) {
		machineBursts[machine.id] = 1.0;
		spawnColdSparks(machine.x, machine.y, 3.5);
	}

	// Nieuwe vonkdeeltjes genereren (intensity: 0.x = zachte sfeer, hoog = echte fontein)
	function spawnColdSparks(x, y, intensity) {
		const n = Math.max(1, Math.round(2.2 * intensity));
		for (let i = 0; i < n; i++) {
			if (sparkParticles.length > 420) {
				sparkParticles.shift(); // harde limiet op het aantal deeltjes
			}
			sparkParticles.push({
				x: x + 7 + (Math.random() - 0.5) * 4, // gele uitgangsring rechts bovenop
				y: y - 35,                          // boven het mondstuk
				vx: (Math.random() - 0.5) * 1.8,
				vy: -(5.2 + Math.random() * 5.2),   // schiet omhoog
				life: 1,
				decay: 0.010 + Math.random() * 0.012,
				size: 1.0 + Math.random() * 1.6
			});
		}
	}

	function triggerExtraSmoke(machine) {
		machineBursts[machine.id] = 1.0;

		const type = machine.type;
		// Per type: aantal wolken, startpositie, snelheid, grootte, alpha, verval
		const isHazer = type === 'hazer';
		const isFogger = type === 'low_fogger';
		const isHorizontal = type === 'smoke_horizontal';
		const isCO2 = type === 'co2_jet';

		const aantalWolken = isHazer ? 22 : isFogger ? 35 : isCO2 ? 40 : 28;

		for (let i = 0; i < aantalWolken; i++) {
			let bx, by, bvx, bvy, bradius, balpha, bdecay, bcolored, bhue;

			if (isHazer) {
				// Hazer: dunne, lang hangende nevel die langzaam wegtrekt
				bx = machine.x + (Math.random() - 0.5) * 20;
				by = machine.y - 16;
				bvx = machine.dir * (1.2 + Math.random() * 2.4);
				bvy = -0.2 - Math.random() * 0.9;
				bradius = 18 + Math.random() * 24;
				balpha = 0.35;
				bdecay = 0.0018; // traag verval = lang hangen
				bcolored = false;
			} else if (isFogger) {
				// Low fogger: dikke, lage rook tegen de grond, lang hangen
				bx = machine.x + (Math.random() - 0.5) * 30;
				by = machine.y - 6;
				bvx = machine.dir * (0.6 + Math.random() * 1.6);
				bvy = -0.05 - Math.random() * 0.2;
				bradius = 24 + Math.random() * 30;
				balpha = 0.55;
				bdecay = 0.0022; // langzaam verval, dikke wolken
				bcolored = false;
			} else if (isHorizontal) {
				// Horizontale rookmachine: horizontale straal, korter dan hazer
				bx = machine.x + machine.dir * 10 + (Math.random() - 0.5) * 10;
				by = machine.y - 22;
				bvx = machine.dir * (2.5 + Math.random() * 3.5);
				bvy = -0.3 - Math.random() * 0.8;
				bradius = 14 + Math.random() * 16;
				balpha = 0.6;
				bdecay = 0.005; // medium verval
				bcolored = i < 10;
			} else if (isCO2) {
				// CO² jet: korte, krachtige burst die heel snel verdwijnt
				bx = machine.x + (Math.random() - 0.5) * 8;
				by = machine.y - 30;
				bvx = machine.dir * (3 + Math.random() * 4);
				bvy = -3.5 - Math.random() * 4;
				bradius = 10 + Math.random() * 14;
				balpha = 0.7;
				bdecay = 0.018; // zeer snel verval = kort hangen
				bcolored = i < 14;
			} else {
				// Verticale rookmachine (default)
				bx = machine.x + (Math.random() - 0.5) * 20;
				by = machine.y - 34;
				bvx = (Math.random() - 0.5) * 2.2;
				bvy = -2.8 - Math.random() * 3.6;
				bradius = 12 + Math.random() * 18;
				balpha = 0.65;
				bdecay = 0.006; // medium-kort verval
				bcolored = i < 12;
			}

			burstClouds.push({
				x: bx, y: by, vx: bvx, vy: bvy,
				radius: bradius, alpha: balpha,
				decay: bdecay,
				hue: (time * 50 + i * 12) % 360,
				colored: bcolored
			});
		}
	}

	if (canvas) {
		canvas.addEventListener('mousemove', function (e) {
			const rect = canvas.getBoundingClientRect();
			const rawX = (e.clientX - rect.left) * (STAGE_W / rect.width);
			const rawY = (e.clientY - rect.top) * (STAGE_H / rect.height);
			// Muiscördinaten terugrekenen door de huidige auto-zoom rond het
			// ankerpunt (midden van de podiumvloer), zodat machines ook in
			// uitgezoomde stand aanklikbaar blijven
			const stageX = STAGE_W / 2 + (rawX - STAGE_W / 2) / currentZoom;
			const stageY = (STAGE_H - 84) + (rawY - (STAGE_H - 84)) / currentZoom;

			const overMachine = clickableMachines.some(m =>
				stageX >= m.x - m.w / 2 - 8 &&
				stageX <= m.x + m.w / 2 + 8 &&
				stageY >= m.y - m.h - 12 &&
				stageY <= m.y + 10
			);
			canvas.style.cursor = overMachine ? 'pointer' : 'default';
		});

		canvas.addEventListener('click', function (e) {
			const rect = canvas.getBoundingClientRect();
			const rawX = (e.clientX - rect.left) * (STAGE_W / rect.width);
			const rawY = (e.clientY - rect.top) * (STAGE_H / rect.height);
			// Muiscördinaten terugrekenen door de huidige auto-zoom rond het
			// ankerpunt (midden van de podiumvloer), zodat machines ook in
			// uitgezoomde stand aanklikbaar blijven
			const stageX = STAGE_W / 2 + (rawX - STAGE_W / 2) / currentZoom;
			const stageY = (STAGE_H - 84) + (rawY - (STAGE_H - 84)) / currentZoom;

			for (let i = clickableMachines.length - 1; i >= 0; i--) {
				const m = clickableMachines[i];
				if (
					stageX >= m.x - m.w / 2 - 8 &&
					stageX <= m.x + m.w / 2 + 8 &&
					stageY >= m.y - m.h - 12 &&
					stageY <= m.y + 10
				) {
					if (m.type === 'cold_spark') {
						triggerColdSparks(m);
					} else {
						triggerExtraSmoke(m);
					}
					break;
				}
			}
		});
	}

	function laneOffsets(roles) {
		const inner = 210, outer = STAGE_W / 2 - 60;
		const n = roles.length;
		return roles.map((_, i) => n === 1 ? (inner + outer) / 2 : inner + (outer - inner) * (i / (n - 1)));
	}

	// Geschatte halve breedte (px) per productrol. Gebruikt voor de onderlinge
	// tussenruimte (zodat producten niet over elkaar getekend worden) en voor
	// het berekenen van de benodigde podiumbreedte bij het auto-uitzoomen.
	const ROLE_HALF_WIDTH = {
		top: 41, big_speaker: 46, small_speaker: 34, battery_speaker: 30,
		light: 78, gigbar: 88, t_stand: 98,
		moving_head: 45, wash_moving_head: 50, washer: 40,
		par_light: 24, pin_pointer: 14, laser: 40, microphone: 16,
		smoke_vertical: 24, smoke_horizontal: 30, low_fogger: 60, co2_jet: 26, hazer: 29, cold_spark: 40,
		sub: 52, monitor: 38, floor_light: 42,
		dj: 150, dj_booth: 150, effect: 0
	};

	// Plaatst n stuks van één rol symmetrisch rond centerX: afwisselend links
	// en rechts naast het midden, met per stap meer afstand. Bij even aantallen
	// evenveel links als rechts (bv. 4 speakers = 2 links, 2 rechts). De
	// tussenruimte is minimaal de productbreedte + marge zodat niets overlapt.
	function spreadPositions(n, centerX, baseOffset, halfWidth) {
		if (n <= 0) return [];
		if (n === 1) return [centerX - baseOffset];
		const spacing = Math.max(halfWidth * 2 + 26, 26);
		const positions = [];
		for (let i = 0; i < n; i++) {
			const side = (i % 2 === 0) ? -1 : 1;
			const ring = Math.floor(i / 2);
			positions.push(centerX + side * (baseOffset + ring * spacing));
		}
		return positions;
	}

	let time = 0;
	// Huidige zoomfactor van het podium (1 = normaal; lager = uitgezoomd)
	let currentZoom = 1;
	const ZOOM_MIN = 0.42;

	function animateStage() {
		if (!canvas || !ctx) return;
		time += 0.03 * (MODE_SPEED[stageMode] || 1);
		const w = STAGE_W;
		const h = STAGE_H;

		ctx.clearRect(0, 0, w, h);

		let bgGrad = ctx.createLinearGradient(0, 0, 0, h);
		bgGrad.addColorStop(0, '#010204');
		bgGrad.addColorStop(0.5, '#060a16');
		bgGrad.addColorStop(1, '#0d1424');
		ctx.fillStyle = bgGrad;
		ctx.fillRect(0, 0, w, h);

		// Achterwand: gordijnplooien (subtiele verticale banen)
		for (let fx = 0; fx < w; fx += 46) {
			const fold = ctx.createLinearGradient(fx, 0, fx + 46, 0);
			fold.addColorStop(0, 'rgba(148, 163, 184, 0.05)');
			fold.addColorStop(0.5, 'rgba(148, 163, 184, 0)');
			fold.addColorStop(1, 'rgba(0, 0, 0, 0.12)');
			ctx.fillStyle = fold;
			ctx.fillRect(fx, 0, 46, h - 84);
		}

		// Truss bovenaan: twee liggers met diagonaal lattice
		ctx.strokeStyle = '#1c2635';
		ctx.lineWidth = 3;
		ctx.beginPath(); ctx.moveTo(0, 40); ctx.lineTo(w, 40); ctx.stroke();
		ctx.beginPath(); ctx.moveTo(0, 58); ctx.lineTo(w, 58); ctx.stroke();
		ctx.lineWidth = 1.5;
		ctx.strokeStyle = '#141c2a';
		for (let tx = -18; tx < w; tx += 36) {
			ctx.beginPath(); ctx.moveTo(tx, 58); ctx.lineTo(tx + 36, 40); ctx.stroke();
			ctx.beginPath(); ctx.moveTo(tx, 40); ctx.lineTo(tx + 36, 58); ctx.stroke();
		}

		const centerX = w / 2;
		const baseY = h - 84;
		clickableMachines = [];

		const laneRoles = Object.keys(ROLE_CONFIG).filter(role =>
			ROLE_CONFIG[role].kind === 'lane' && visualState[role] && visualState[role].count > 0
		);
		const offsets = laneOffsets(laneRoles);
		// Schuif ringen van lane-rollen opzij die door grotere aantallen (meer
		// dan 2 stuks) in elkaar zouden drukken: de buitenkant van de vorige
		// rol + productbreedte + marge is het minimum voor de volgende ring.
		for (let i = 1; i < laneRoles.length; i++) {
			const hwPrev = ROLE_HALF_WIDTH[laneRoles[i - 1]] || 40;
			const hwCur = ROLE_HALF_WIDTH[laneRoles[i]] || 40;
			const countPrev = visualState[laneRoles[i - 1]].count;
			const spacingPrev = Math.max(hwPrev * 2 + 26, 26);
			const outerPrev = offsets[i - 1] + (Math.max(1, Math.ceil(countPrev / 2)) - 1) * spacingPrev;
			const minDist = outerPrev + hwPrev + hwCur + 30;
			if (offsets[i] < minDist) offsets[i] = minDist;
		}
		const lanePositions = {};
		laneRoles.forEach((role, i) => {
			const d = offsets[i];
			lanePositions[role] = spreadPositions(visualState[role].count, centerX, d, ROLE_HALF_WIDTH[role] || 40);
		});

		// Omgevingsrook (bij effect, verticale rookmachine, hazer of rook-test)
		const hasAnySmoke = (visualState.effect && visualState.effect.count > 0)
			|| (visualState.smoke_vertical && visualState.smoke_vertical.count > 0)
			|| (visualState.smoke_horizontal && visualState.smoke_horizontal.count > 0)
			|| (visualState.low_fogger && visualState.low_fogger.count > 0)
			|| (visualState.co2_jet && visualState.co2_jet.count > 0)
			|| (visualState.hazer && visualState.hazer.count > 0)
			|| smokeTestOn;

		if (hasAnySmoke) {
			ctx.save();
			smokeParticles.forEach((p, i) => {
				p.x += p.speedX + Math.sin(time * 0.5 + i) * 0.2;
				p.y += p.speedY;
				if (p.y < -60) { p.y = h + 60; p.x = Math.random() * w; }
				if (p.x < -60) p.x = w + 60;
				if (p.x > w + 60) p.x = -60;
				let grad = ctx.createRadialGradient(p.x, p.y, 0, p.x, p.y, p.radius);
				grad.addColorStop(0, `rgba(148, 163, 184, ${p.alpha * 1.2})`);
				grad.addColorStop(1, 'rgba(148, 163, 184, 0)');
				ctx.fillStyle = grad;
				ctx.beginPath(); ctx.arc(p.x, p.y, p.radius, 0, Math.PI * 2); ctx.fill();
			});
			ctx.restore();
		}

		// === Plaatsing van alle producten + benodigde podiumbreedte ===
		// De buitenste objecten (incl. productbreedte + veilige marge) bepalen
		// hoeveel virtuele podiumbreedte nodig is; daaruit volgt de auto-zoom.
		let minExtentX = centerX - 170;   // DJ-booth (~300px breed) als basis
		let maxExtentX = centerX + 170;
		const EXTENT_MARGIN = 24;
		const trackExtent = (x, halfW) => {
			minExtentX = Math.min(minExtentX, x - halfW - EXTENT_MARGIN);
			maxExtentX = Math.max(maxExtentX, x + halfW + EXTENT_MARGIN);
		};

		laneRoles.forEach(role => {
			lanePositions[role].forEach(x => trackExtent(x, ROLE_HALF_WIDTH[role] || 40));
		});

		const subCount = visualState.sub ? visualState.sub.count : 0;
		const subPositions = spreadPositions(subCount, centerX, 245, ROLE_HALF_WIDTH.sub);
		subPositions.forEach(x => trackExtent(x, ROLE_HALF_WIDTH.sub));

		const monitorCount = visualState.monitor ? visualState.monitor.count : 0;
		const monitorPositions = monitorCount === 1
			? [centerX]
			: spreadPositions(monitorCount, centerX, 110, ROLE_HALF_WIDTH.monitor);
		monitorPositions.forEach(x => trackExtent(x, ROLE_HALF_WIDTH.monitor));

		const micCount = visualState.microphone ? visualState.microphone.count : 0;
		const micPositions = spreadPositions(micCount, centerX, 85, ROLE_HALF_WIDTH.microphone);
		micPositions.forEach(x => trackExtent(x, ROLE_HALF_WIDTH.microphone));

		const smokeCount = visualState.smoke_vertical ? visualState.smoke_vertical.count : 0;
		const smokePositions = spreadPositions(smokeCount, centerX, 178, ROLE_HALF_WIDTH.smoke_vertical)
			.map((x, i) => ({ x: x, dir: (i % 2 === 0) ? -1 : 1, id: 'smoke_' + i }));
		smokePositions.forEach(pos => trackExtent(pos.x, ROLE_HALF_WIDTH.smoke_vertical));

		const hazerCount = visualState.hazer ? visualState.hazer.count : 0;
		const hazerPositions = spreadPositions(hazerCount, centerX, w / 2 - 42, ROLE_HALF_WIDTH.hazer)
			.map((x, i) => ({ x: x, dir: (i % 2 === 0) ? 1 : -1, id: 'hazer_' + i }));
		hazerPositions.forEach(pos => trackExtent(pos.x, ROLE_HALF_WIDTH.hazer));

		const smokeHorizCount = visualState.smoke_horizontal ? visualState.smoke_horizontal.count : 0;
		const smokeHorizPositions = spreadPositions(smokeHorizCount, centerX, 210, ROLE_HALF_WIDTH.smoke_horizontal)
			.map((x, i) => ({ x: x, dir: (i % 2 === 0) ? -1 : 1, id: 'smokeh_' + i }));
		smokeHorizPositions.forEach(pos => trackExtent(pos.x, ROLE_HALF_WIDTH.smoke_horizontal));

		const foggerCount = visualState.low_fogger ? visualState.low_fogger.count : 0;
		const foggerPositions = spreadPositions(foggerCount, centerX, 260, ROLE_HALF_WIDTH.low_fogger)
			.map((x, i) => ({ x: x, dir: (i % 2 === 0) ? -1 : 1, id: 'fogger_' + i }));
		foggerPositions.forEach(pos => trackExtent(pos.x, ROLE_HALF_WIDTH.low_fogger));

		const co2Count = visualState.co2_jet ? visualState.co2_jet.count : 0;
		const co2Positions = spreadPositions(co2Count, centerX, 300, ROLE_HALF_WIDTH.co2_jet)
			.map((x, i) => ({ x: x, dir: (i % 2 === 0) ? -1 : 1, id: 'co2_' + i }));
		co2Positions.forEach(pos => trackExtent(pos.x, ROLE_HALF_WIDTH.co2_jet));

		const sparkCount = visualState.cold_spark ? visualState.cold_spark.count : 0;
		const sparkPositions = spreadPositions(sparkCount, centerX, 320, ROLE_HALF_WIDTH.cold_spark);
		sparkPositions.forEach(x => trackExtent(x, ROLE_HALF_WIDTH.cold_spark));

		const floorCount = visualState.floor_light ? visualState.floor_light.count : 0;
		const floorPositions = floorLightPositions(floorCount, centerX);
		floorPositions.forEach(x => trackExtent(x, ROLE_HALF_WIDTH.floor_light));

		// Par spots als vloerlichten: eigen rij op de grond, in de gaten tussen
		// de LED-bars (nooit recht voor een bar)
		const parFloorCount = visualState.par_light ? visualState.par_light.count : 0;
		const parFloorPositions = parFloorLightPositions(parFloorCount, centerX, floorPositions);
		parFloorPositions.forEach(x => trackExtent(x, ROLE_HALF_WIDTH.par_light));

		if (visualState.laser && visualState.laser.count > 0) {
			trackExtent(centerX, ROLE_HALF_WIDTH.laser);
		}

		// Auto-zoom: vloeiend uit- en inzoomen zodra de opstelling breder is
		// dan het standaardpodium (met een herkenbaar minimum)
		const requiredWidth = maxExtentX - minExtentX;
		const targetZoom = Math.max(ZOOM_MIN, Math.min(1, STAGE_W / Math.max(STAGE_W, requiredWidth)));
		currentZoom += (targetZoom - currentZoom) * 0.12;

		// Podiumvloer: altijd over de volledige breedte tekenen zodat er bij
		// het uitzoomen geen lege randen aan de zijkanten ontstaan
		let floorGrad = ctx.createLinearGradient(0, h - 84, 0, h);
		floorGrad.addColorStop(0, '#0a0f1c');
		floorGrad.addColorStop(1, '#02040a');
		ctx.fillStyle = floorGrad;
		ctx.fillRect(0, h - 84, w, 84);
		// houten planken: horizontale naden + verspringende verticale naden
		ctx.strokeStyle = 'rgba(0, 0, 0, 0.55)';
		ctx.lineWidth = 1;
		for (let py = h - 84 + 16; py < h; py += 16) {
			ctx.beginPath(); ctx.moveTo(0, py); ctx.lineTo(w, py); ctx.stroke();
		}
		ctx.strokeStyle = 'rgba(255, 255, 255, 0.035)';
		for (let row = 0; row < 5; row++) {
			const py = h - 84 + row * 16;
			for (let px = (row % 2) * 55; px < w; px += 110) {
				ctx.beginPath(); ctx.moveTo(px, py); ctx.lineTo(px, py + 16); ctx.stroke();
			}
		}
		// rand van het podiumblad
		ctx.fillStyle = '#223047';
		ctx.fillRect(0, h - 84, w, 2);
		ctx.fillStyle = 'rgba(0, 0, 0, 0.4)';
		ctx.fillRect(0, h - 82, w, 3);

		// Alle apparatuur, statieven, lichtstralen, rookwolken en de DJ-booth
		// schalen vloeiend rond het midden van de podiumvloer
		ctx.save();
		ctx.translate(centerX, baseY);
		ctx.scale(currentZoom, currentZoom);
		ctx.translate(-centerX, -baseY);

		if (lanePositions.light) {
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			let beamColor1 = `hsla(${Math.sin(time * 0.7) * 50 + 210}, 95%, 65%, 0.22)`;
			let beamColor2 = `hsla(${Math.cos(time * 0.5) * 50 + 310}, 95%, 65%, 0.22)`;
			lanePositions.light.forEach((x, i) => {
				drawLightBeam(x, 100, x - 220, h, i % 2 === 0 ? beamColor1 : beamColor2);
				drawLightBeam(x, 100, x + 220, h, i % 2 === 0 ? beamColor2 : beamColor1);
			});
			ctx.restore();
		}

		if (floorPositions.length) {
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			floorPositions.forEach((x, i) => {
				drawUpBeam(x, baseY + 34, baseY - 380, (time * 45 + i * 80) % 360);
			});
			ctx.restore();
		}

		// Up-light stralen van de par-vloerlichten (korter dan de LED-bar stralen)
		if (parFloorPositions.length) {
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			parFloorPositions.forEach((x, i) => {
				drawUpBeam(x, baseY + 10, baseY - 300, (time * 35 + x) % 360);
			});
			ctx.restore();
		}

		// Lichtvlekken op de vloer waar de bundels neerkomen
		if (lanePositions.light) {
			lanePositions.light.forEach((x, i) => {
				const hue1 = Math.sin(time * 0.7) * 50 + 210;
				const hue2 = Math.cos(time * 0.5) * 50 + 310;
				drawLightPool(x - 220, baseY + 46, 72, i % 2 === 0 ? hue1 : hue2, 0.14);
				drawLightPool(x + 220, baseY + 46, 72, i % 2 === 0 ? hue2 : hue1, 0.14);
			});
		}
		floorPositions.forEach((x, i) => {
			drawLightPool(x, baseY + 38, 62, (time * 45 + i * 80) % 360, 0.18);
		});

		// Subwoofers (symmetrisch links/rechts, ook bij meer dan 2 stuks)
		if (subCount > 0) {
			subPositions.forEach((x, i) => {
				let label = 'dB SUB 618';
				if (subCount === 2) label = (i === 0) ? 'SUB 618 (L)' : 'SUB 618 (R)';
				else if (subCount > 2) label = 'SUB 618 ' + (i + 1);
				drawSubwoofer(x, baseY - 118, 90, 118, label);
			});
		}

		// Laser centraal achter DJ
		if (visualState.laser && visualState.laser.count > 0) {
			drawLaser(centerX, baseY, 340);
		}

		// DJ + DJ-booth
		const djWanted = (visualState.dj && visualState.dj.count > 0) || (visualState.dj_booth && visualState.dj_booth.count > 0);
		if (djWanted) {
			drawDJBooth(centerX, baseY, visualState.sub && visualState.sub.count > 0);
		} else {
			drawDJPlaceholder(centerX, baseY);
		}

		// Vloermonitoren (symmetrisch, ook bij meer dan 2 stuks)
		if (monitorCount > 0) {
			monitorPositions.forEach(x => drawMonitorWedge(x, baseY));
		}

		// Microfoons vooraan op het podium (symmetrisch, ook bij meer dan 2 stuks)
		if (micCount > 0) {
			micPositions.forEach(x => drawMicrophone(x, baseY, ROLE_CONFIG.microphone.standHeight));
		}

		// Alle statief- en lane-producten (speakers, moving heads, wash MH, gigbar, par, pin, washer, T-statief)
		laneRoles.forEach(role => {
			const cfg = ROLE_CONFIG[role];
			lanePositions[role].forEach((x, idx) => cfg.draw(x, baseY, cfg.standHeight, idx));
		});

		// Klikbare rookmachine(s) en hazer(s) links en rechts naast de DJ-booth
		smokePositions.forEach(pos => drawVerticalSmoke(pos.x, baseY + 8, pos.dir, pos.id));

		hazerPositions.forEach(pos => drawHazer(pos.x, baseY + 12, pos.dir, pos.id));

		smokeHorizPositions.forEach(pos => drawSmokeHorizontal(pos.x, baseY + 8, pos.dir, pos.id));

		foggerPositions.forEach(pos => drawLowFogger(pos.x, baseY + 10, pos.dir, pos.id));

		co2Positions.forEach(pos => drawCO2Jet(pos.x, baseY + 8, pos.dir, pos.id));

		// Cold sparks (vonkfonteinen) buiten de subwoofers, klikbaar
		sparkPositions.forEach((x, i) => drawColdSpark(x, baseY + 8, 'spark_' + i));

		// Par spots als vloerlichten op de grond, áchter de LED-bars (dus eerst
		// tekenen: de bars staan ervoor en mogen de pars niet verbergen)
		parFloorPositions.forEach(x => drawParFloorLight(x, baseY));

		// LED-bars vooraan op de vloer
		floorPositions.forEach(x => drawFloorLight(x, baseY));

		// Extra rookwolken na klik op rookmachine of hazer
		if (burstClouds.length > 0) {
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			for (let i = burstClouds.length - 1; i >= 0; i--) {
				const c = burstClouds[i];
				c.x += c.vx;
				c.y += c.vy;
				c.vx *= 0.985;
				c.vy *= 0.97;
				c.radius += 0.55;
				c.alpha -= (c.decay || 0.0045);

				if (c.alpha <= 0) {
					burstClouds.splice(i, 1);
					continue;
				}

				const grad = ctx.createRadialGradient(c.x, c.y, 2, c.x, c.y, c.radius);
				if (c.colored) {
					grad.addColorStop(0, `hsla(${c.hue}, 95%, 65%, ${c.alpha})`);
				} else {
					grad.addColorStop(0, `rgba(226, 232, 240, ${c.alpha})`);
				}
				grad.addColorStop(1, 'rgba(226, 232, 240, 0)');
				ctx.fillStyle = grad;
				ctx.beginPath();
				ctx.arc(c.x, c.y, c.radius, 0, Math.PI * 2);
				ctx.fill();
			}
			ctx.restore();
		}

		// Vonkdeeltjes van de cold sparks: omhoog, zwaartekracht, flikkerend uitdoven
		if (sparkParticles.length > 0) {
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			for (let i = sparkParticles.length - 1; i >= 0; i--) {
				const s = sparkParticles[i];
				s.vy += 0.12;      // zwaartekracht
				s.vx *= 0.99;      // luchtweerstand
				s.x += s.vx;
				s.y += s.vy;
				s.life -= s.decay;

				if (s.life <= 0 || s.y > h) {
					sparkParticles.splice(i, 1);
					continue;
				}

				const flikker = 0.6 + Math.random() * 0.4;
				const alpha = Math.max(0, s.life) * flikker;
				const grad = ctx.createRadialGradient(s.x, s.y, 0, s.x, s.y, s.size * 4);
				grad.addColorStop(0, `rgba(255, 255, 255, ${alpha})`);
				grad.addColorStop(0.4, `rgba(215, 228, 255, ${alpha * 0.7})`);
				grad.addColorStop(1, 'rgba(190, 215, 255, 0)');
				ctx.fillStyle = grad;
				ctx.beginPath();
				ctx.arc(s.x, s.y, s.size * 4, 0, Math.PI * 2);
				ctx.fill();
			}
			ctx.restore();
		}

		// Sluit de zoom-transformatie af vóór de UI-elementen op canvas-niveau
		ctx.restore();

		// Vignette: de randen van het beeld donkerder voor diepte
		const vig = ctx.createRadialGradient(centerX, h * 0.42, h * 0.25, centerX, h * 0.5, h * 0.95);
		vig.addColorStop(0, 'rgba(0, 0, 0, 0)');
		vig.addColorStop(1, 'rgba(0, 0, 0, 0.5)');
		ctx.fillStyle = vig;
		ctx.fillRect(0, 0, w, h);

		// Zoom-indicator rechtsboven zodra het podium automatisch is uitgezoomd
		if (currentZoom < 0.98) {
			ctx.textAlign = 'right';
			ctx.font = '12px Arial';
			ctx.fillStyle = 'rgba(148, 163, 184, 0.85)';
			ctx.fillText('🔍 Uitzoom: ' + Math.round(currentZoom * 100) + '%', w - 16, 24);
			ctx.textAlign = 'left';
		}

		if (blackoutOn) {
			ctx.fillStyle = 'rgba(0, 0, 0, 0.92)';
			ctx.fillRect(0, 0, w, h);
		}

		requestAnimationFrame(animateStage);
	}

	// ============================================================
	// ALLE DRAW-FUNCTIES VOOR DE PRODUCTEN
	// ============================================================

	// ============================================================
	// GEDEELDE TEKENTOOLS voor realistischere producten
	// ============================================================

	// Zachte lichtvlek op de vloer waar een bundel neerkomt (screen-blend)
	function drawLightPool(cx, cy, rx, hue, alpha) {
		ctx.save();
		ctx.globalCompositeOperation = 'screen';
		const g = ctx.createRadialGradient(cx, cy, 1, cx, cy, rx);
		g.addColorStop(0, `hsla(${hue}, 100%, 62%, ${alpha})`);
		g.addColorStop(1, `hsla(${hue}, 100%, 62%, 0)`);
		ctx.fillStyle = g;
		ctx.beginPath();
		ctx.ellipse(cx, cy, rx, rx * 0.22, 0, 0, Math.PI * 2);
		ctx.fill();
		ctx.restore();
	}

	// Zachte schaduw onder een object op de vloer
	function drawFloorShadow(x, baseY, rx) {
		ctx.fillStyle = 'rgba(0, 0, 0, 0.5)';
		ctx.beginPath();
		ctx.ellipse(x, baseY + 3, rx, Math.max(3, rx * 0.16), 0, 0, Math.PI * 2);
		ctx.fill();
	}

	// Metalen paal van een statief (horizontale sheen)
	function drawPole(x, topY, bottomY, halfW) {
		const g = ctx.createLinearGradient(x - halfW, 0, x + halfW, 0);
		g.addColorStop(0, '#151c2a');
		g.addColorStop(0.45, '#b7c2d4');
		g.addColorStop(1, '#151c2a');
		ctx.fillStyle = g;
		ctx.fillRect(x - halfW, topY, halfW * 2, bottomY - topY);
	}

	// Statief met drie poten (middelste poot achter, donkerder) + rubberen voeten
	function drawTripod(x, baseY, hubY, spread) {
		ctx.lineCap = 'round';
		ctx.strokeStyle = '#1a2230';
		ctx.lineWidth = 3.5;
		ctx.beginPath(); ctx.moveTo(x, hubY); ctx.lineTo(x, baseY + 2); ctx.stroke();
		ctx.strokeStyle = '#46536a';
		ctx.lineWidth = 3.5;
		ctx.beginPath(); ctx.moveTo(x, hubY); ctx.lineTo(x - spread, baseY); ctx.stroke();
		ctx.beginPath(); ctx.moveTo(x, hubY); ctx.lineTo(x + spread, baseY); ctx.stroke();
		// rubberen voeten
		ctx.fillStyle = '#05070d';
		ctx.beginPath(); ctx.ellipse(x, baseY + 2.5, 5, 2.4, 0, 0, Math.PI * 2); ctx.fill();
		ctx.beginPath(); ctx.ellipse(x - spread, baseY + 0.5, 5, 2.4, 0, 0, Math.PI * 2); ctx.fill();
		ctx.beginPath(); ctx.ellipse(x + spread, baseY + 0.5, 5, 2.4, 0, 0, Math.PI * 2); ctx.fill();
	}

	// Perforatie-rooster van een speakerkast (cached offscreen, transparante achtergrond)
	const grilleCache = {};
	function grilleDots(w, h) {
		const key = w + 'x' + h;
		if (grilleCache[key]) return grilleCache[key];
		const c = document.createElement('canvas');
		c.width = Math.max(2, Math.ceil(w));
		c.height = Math.max(2, Math.ceil(h));
		const g = c.getContext('2d');
		g.fillStyle = 'rgba(3, 5, 10, 0.62)';
		for (let y = 2.5; y < c.height; y += 4) {
			for (let x = 2.5 + ((Math.floor(y / 4) % 2) * 2); x < c.width; x += 4) {
				g.beginPath(); g.arc(x, y, 1.05, 0, Math.PI * 2); g.fill();
			}
		}
		grilleCache[key] = c;
		return c;
	}

	// Woofer: rubberen surround, conus met lichtval, dust cap en montageschroeven
	function drawWoofer(cx, cy, r) {
		// surround (rubber, iets lichter dan de kast)
		let g = ctx.createRadialGradient(cx, cy, r * 0.78, cx, cy, r);
		g.addColorStop(0, '#3d4657');
		g.addColorStop(0.55, '#1c2331');
		g.addColorStop(1, '#05070d');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.arc(cx, cy, r, 0, Math.PI * 2); ctx.fill();
		// conus met diagonale lichtval
		g = ctx.createRadialGradient(cx - r * 0.28, cy - r * 0.32, r * 0.08, cx, cy, r * 0.82);
		g.addColorStop(0, '#55688c');
		g.addColorStop(0.45, '#26334c');
		g.addColorStop(1, '#0a0f1a');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.arc(cx, cy, r * 0.8, 0, Math.PI * 2); ctx.fill();
		// conus-rand
		ctx.strokeStyle = 'rgba(0,0,0,0.55)';
		ctx.lineWidth = 1;
		ctx.beginPath(); ctx.arc(cx, cy, r * 0.8, 0, Math.PI * 2); ctx.stroke();
		// dust cap
		g = ctx.createRadialGradient(cx - r * 0.08, cy - r * 0.1, 1, cx, cy, r * 0.32);
		g.addColorStop(0, '#6b7ea3');
		g.addColorStop(1, '#151e30');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.arc(cx, cy, r * 0.32, 0, Math.PI * 2); ctx.fill();
		// montageschroeven rond de rand
		ctx.fillStyle = '#0c1220';
		for (let i = 0; i < 6; i++) {
			const a = i / 6 * Math.PI * 2 + 0.35;
			ctx.beginPath(); ctx.arc(cx + Math.cos(a) * r * 0.9, cy + Math.sin(a) * r * 0.9, 1.4, 0, Math.PI * 2); ctx.fill();
		}
	}

	// Compressie-driver met rechthoekige hoorn/waveguide (EON-stijl)
	function drawTweeter(cx, cy, r) {
		const w = r * 2.5, h = r * 1.75;
		// hoornmond
		let g = ctx.createLinearGradient(cx - w / 2, cy - h / 2, cx + w / 2, cy + h / 2);
		g.addColorStop(0, '#33405a');
		g.addColorStop(0.5, '#0a0f1a');
		g.addColorStop(1, '#1c2739');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.roundRect(cx - w / 2, cy - h / 2, w, h, [3]); ctx.fill();
		ctx.strokeStyle = '#000';
		ctx.lineWidth = 1;
		ctx.stroke();
		// keel (throat) van de driver
		g = ctx.createRadialGradient(cx, cy, 1, cx, cy, r * 0.6);
		g.addColorStop(0, '#05070d');
		g.addColorStop(0.75, '#1c2739');
		g.addColorStop(1, '#02040a');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.arc(cx, cy, r * 0.6, 0, Math.PI * 2); ctx.fill();
		ctx.strokeStyle = '#2c3a52';
		ctx.lineWidth = 1.2;
		ctx.beginPath(); ctx.arc(cx, cy, r * 0.38, 0, Math.PI * 2); ctx.stroke();
	}

	// Zeshoekige LED-lens (hexagon)
	function hexPath(cx, cy, r) {
		ctx.beginPath();
		for (let i = 0; i < 6; i++) {
			const a = Math.PI / 3 * i - Math.PI / 6;
			const px = cx + Math.cos(a) * r;
			const py = cy + Math.sin(a) * r;
			if (i === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
		}
		ctx.closePath();
	}

	// Speakerbehuizing (JBL EON-stijl): zwarte kast, stalen hoekbeschermers,
	// ingelaten roosterpaneel met badge, handgrepen, woofer, hoorn en LED
	function drawSpeakerCabinet(x, topY, w, h, opt) {
		ctx.save();
		ctx.translate(x - w / 2, topY);
		const rounded = opt.rounded !== false;
		const path = () => {
			ctx.beginPath();
			if (rounded && ctx.roundRect) {
				ctx.roundRect(0, 0, w, h, [9, 9, 5, 5]);
			} else {
				ctx.moveTo(7, 0); ctx.lineTo(w - 7, 0); ctx.lineTo(w, h); ctx.lineTo(0, h); ctx.closePath();
			}
		};
		// kast: zwart getextureerd materiaal
		let g = ctx.createLinearGradient(0, 0, 0, h);
		g.addColorStop(0, '#252a36');
		g.addColorStop(0.45, '#151a24');
		g.addColorStop(1, '#07090f');
		ctx.fillStyle = g;
		path(); ctx.fill();
		// zijdelingse lichtval
		g = ctx.createLinearGradient(0, 0, w, 0);
		g.addColorStop(0, 'rgba(255,255,255,0.15)');
		g.addColorStop(0.35, 'rgba(255,255,255,0.04)');
		g.addColorStop(1, 'rgba(0,0,0,0.38)');
		ctx.fillStyle = g;
		path(); ctx.fill();
		ctx.strokeStyle = '#000000';
		ctx.lineWidth = 1;
		path(); ctx.stroke();
		// stalen hoekbeschermers
		if (rounded) {
			ctx.fillStyle = '#3a414f';
			[[3, 3], [w - 8, 3], [3, h - 8], [w - 8, h - 8]].forEach(([cx0, cy0]) => {
				ctx.beginPath(); ctx.roundRect(cx0, cy0, 5, 5, [1.5]); ctx.fill();
			});
		}
		// handgrepen aan de zijkanten (ingesnoept, met highlight)
		ctx.fillStyle = '#04060b';
		ctx.fillRect(1.5, h * 0.42, 5, 18);
		ctx.fillRect(w - 6.5, h * 0.42, 5, 18);
		ctx.fillStyle = 'rgba(255,255,255,0.09)';
		ctx.fillRect(1.5, h * 0.42, 5, 3);
		ctx.fillRect(w - 6.5, h * 0.42, 5, 3);
		// roosterpaneel met omranding
		ctx.fillStyle = '#05070d';
		ctx.fillRect(6, 6, w - 12, h - 12);
		ctx.strokeStyle = '#2a3242';
		ctx.lineWidth = 1;
		ctx.strokeRect(6, 6, w - 12, h - 12);
		// drivers
		if (opt.tweeterR) drawTweeter(w / 2, opt.tweeterY, opt.tweeterR);
		if (opt.wooferR) drawWoofer(w / 2, opt.wooferY, opt.wooferR);
		// merk-badge: standaard bovenaan; JBL EON heeft een klein vierkant
		// zilveren badge onderaan in het midden van het rooster (zie productfoto)
		if (opt.badge && opt.badgePos === 'bottom') {
			const by = h - (opt.led ? 26 : 20);
			ctx.fillStyle = '#1b1f29';
			ctx.beginPath(); ctx.roundRect(w / 2 - 6.5, by, 13, 11, [1.5]); ctx.fill();
			ctx.strokeStyle = '#aeb6c4'; ctx.lineWidth = 0.9; ctx.stroke();
			ctx.fillStyle = '#e5e9f0';
			ctx.font = 'bold 4.6px Arial';
			ctx.textAlign = 'center';
			ctx.fillText(opt.badge, w / 2, by + 7.2);
		} else if (opt.badge) {
			ctx.fillStyle = '#c7ccd6';
			ctx.beginPath(); ctx.roundRect(w / 2 - 12, 9, 24, 7, [2]); ctx.fill();
			ctx.fillStyle = '#10131c';
			ctx.font = 'bold 5.5px Arial';
			ctx.textAlign = 'center';
			ctx.fillText(opt.badge, w / 2, 14.6);
		}
		// baspoort (slot)
		if (opt.port) {
			ctx.fillStyle = '#000000';
			ctx.beginPath(); ctx.roundRect(w / 2 - 15, h - 15, 30, 7, [3.5]); ctx.fill();
			ctx.strokeStyle = '#1c2739'; ctx.lineWidth = 1; ctx.stroke();
		}
		// perforatie over de drivers heen (rooster zit vóór de conus)
		ctx.drawImage(grilleDots(w - 12, h - 12), 6, 6);
		// zichtbare roosterschroeven in de hoeken (dB Technologies OPERA)
		if (opt.screws) {
			ctx.fillStyle = '#5b6474';
			[[10, 10], [w - 10, 10], [10, h - 10], [w - 10, h - 10]].forEach(([sx, sy]) => {
				ctx.beginPath(); ctx.arc(sx, sy, 1.7, 0, Math.PI * 2); ctx.fill();
			});
			// lichtgrijze roosterrand
			ctx.strokeStyle = 'rgba(160, 170, 186, 0.35)';
			ctx.lineWidth = 1;
			ctx.strokeRect(6.5, 6.5, w - 13, h - 13);
		}
		// bovenkap met ingelaten handgreep (JBL EON: brede lip met sleuf)
		if (opt.topCap) {
			const cg = ctx.createLinearGradient(0, -5, 0, 7);
			cg.addColorStop(0, '#363c4a');
			cg.addColorStop(1, '#141820');
			ctx.fillStyle = cg;
			ctx.beginPath(); ctx.roundRect(-2, -4, w + 4, 10, [5, 5, 2, 2]); ctx.fill();
			ctx.strokeStyle = '#000'; ctx.lineWidth = 1; ctx.stroke();
			ctx.fillStyle = '#05070b';
			ctx.beginPath(); ctx.roundRect(w / 2 - 13, -2.5, 26, 5, [2.5]); ctx.fill();
			ctx.fillStyle = 'rgba(255,255,255,0.08)';
			ctx.fillRect(w / 2 - 12, 2, 24, 1);
		}
		// status-LED onderaan
		if (opt.led) {
			ctx.fillStyle = opt.led;
			ctx.shadowColor = opt.led; ctx.shadowBlur = 8;
			const ledW = opt.ledW || 26;
			ctx.fillRect(w / 2 - ledW / 2, h - 10, ledW, 3);
			ctx.shadowBlur = 0;
		}
		ctx.restore();
	}

	// Par-can die onder een (dwars)balk hangt: beugel + cilindervormige can + lens
	function drawHangingParCan(sx, barBottomY, color, hueShift) {
		const hue = hueShift !== undefined ? hueShift : ((time * 40 + sx) % 360);
		// beugel (yoke)
		ctx.strokeStyle = '#2c3a52';
		ctx.lineWidth = 2.5;
		ctx.lineCap = 'round';
		ctx.beginPath(); ctx.moveTo(sx - 8, barBottomY); ctx.lineTo(sx - 8, barBottomY + 8); ctx.stroke();
		ctx.beginPath(); ctx.moveTo(sx + 8, barBottomY); ctx.lineTo(sx + 8, barBottomY + 8); ctx.stroke();
		// can
		let g = ctx.createLinearGradient(sx - 10, 0, sx + 10, 0);
		g.addColorStop(0, '#0a0f1a');
		g.addColorStop(0.5, '#4a586f');
		g.addColorStop(1, '#0a0f1a');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.roundRect(sx - 10, barBottomY + 6, 20, 20, [4]); ctx.fill();
		ctx.strokeStyle = '#05070d'; ctx.lineWidth = 1; ctx.stroke();
		// lens onderaan, gekleurd en gloeiend
		const col = color || `hsl(${hue}, 100%, 60%)`;
		ctx.fillStyle = col;
		ctx.shadowColor = col; ctx.shadowBlur = 12;
		ctx.beginPath(); ctx.ellipse(sx, barBottomY + 26, 7, 3.5, 0, 0, Math.PI * 2); ctx.fill();
		ctx.shadowBlur = 0;
		return barBottomY + 26; // lens-positie (voor bundels)
	}
	function drawLightBeam(x1, y1, x2, y2, color) {
		// brede, zachte buitenbundel
		let grad = ctx.createLinearGradient(x1, y1, x2, y2);
		grad.addColorStop(0, color);
		grad.addColorStop(1, 'transparent');
		ctx.beginPath(); ctx.moveTo(x1, y1); ctx.lineTo(x2 - 150, y2);
		ctx.lineTo(x2 + 150, y2); ctx.closePath(); ctx.fillStyle = grad; ctx.fill();
		// smalle, fellere kern
		const core = ctx.createLinearGradient(x1, y1, x2, y2);
		core.addColorStop(0, color.replace('0.22', '0.42'));
		core.addColorStop(1, 'transparent');
		ctx.beginPath(); ctx.moveTo(x1, y1); ctx.lineTo(x2 - 60, y2);
		ctx.lineTo(x2 + 60, y2); ctx.closePath(); ctx.fillStyle = core; ctx.fill();
	}

	function drawLightStand(x, baseY, height) {
		height = height || 360;
		const topY = baseY - height;
		const barW = 168, barH = 12;
		const barY = topY - 4;

		drawFloorShadow(x, baseY, 52);
		drawTripod(x, baseY, baseY - 52, 46);
		drawPole(x, barY + barH, baseY - 52, 4);

		// dwarsbalk met eindkappen
		let g = ctx.createLinearGradient(0, barY, 0, barY + barH);
		g.addColorStop(0, '#4b5b74');
		g.addColorStop(1, '#101828');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.roundRect(x - barW / 2, barY, barW, barH, [3]); ctx.fill();
		ctx.strokeStyle = '#05070d'; ctx.lineWidth = 1; ctx.stroke();
		ctx.fillStyle = '#0a0f1a';
		ctx.fillRect(x - barW / 2 - 3, barY + 2, 4, barH - 4);
		ctx.fillRect(x + barW / 2 - 1, barY + 2, 4, barH - 4);

		// vier par-cans onder de balk, elk met een korte neerwaartse bundel
		const colors = ['#ef4444', '#f59e0b', '#3b82f6', '#10b981'];
		[-63, -21, 21, 63].forEach((off, i) => {
			const sx = x + off;
			const lensY = drawHangingParCan(sx, barY + barH, colors[i]);
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			const bg = ctx.createLinearGradient(0, lensY, 0, baseY);
			bg.addColorStop(0, colors[i] + '55');
			bg.addColorStop(1, 'transparent');
			ctx.fillStyle = bg;
			ctx.beginPath();
			ctx.moveTo(sx - 6, lensY); ctx.lineTo(sx + 6, lensY);
			ctx.lineTo(sx + (off >= 0 ? 55 : -55), baseY); ctx.lineTo(sx - (off >= 0 ? 55 : -55), baseY);
			ctx.closePath(); ctx.fill();
			ctx.restore();
		});

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('Licht', x, baseY + 18);
	}

	function drawTopCabinet(x, baseY, height) {
		height = height || 300;
		const topY = baseY - height;
		const w = 82, h = 135;
		const boxBottom = topY + h;

		drawFloorShadow(x, baseY, 38);
		drawTripod(x, baseY, baseY - 40, 32);
		drawPole(x, boxBottom, baseY - 40, 3.5);
		// montageplaatje tussen kast en paal
		ctx.fillStyle = '#0f172a';
		ctx.fillRect(x - 11, boxBottom - 4, 22, 6);

		drawSpeakerCabinet(x, topY, w, h, {
			wooferR: 31, wooferY: 86,
			tweeterR: 10, tweeterY: 24,
			led: '#1D4ED8', rounded: false, badge: 'JBL'
		});

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('Top', x, baseY + 18);
	}

	// ID 1: Grote speaker 15 inch (JBL EON1715)
	// ID 1: Grote speaker 15 inch (JBL EON1715)
	function drawBigSpeaker(x, baseY, height) {
		height = height || 315;
		const topY = baseY - height;
		const w = 92, h = 152;
		const boxBottom = topY + h;

		drawFloorShadow(x, baseY, 42);
		drawTripod(x, baseY, baseY - 45, 36);
		drawPole(x, boxBottom, baseY - 45, 4);
		ctx.fillStyle = '#0f172a';
		ctx.fillRect(x - 12, boxBottom - 4, 24, 6);

		// JBL EON715 (foto): bovenkap met handgreepsleuf, zeshoek-rooster over het
		// hele front, klein JBL-badge onderaan en een groene status-LED
		drawSpeakerCabinet(x, topY, w, h, {
			wooferR: 36, wooferY: 98,
			tweeterR: 11, tweeterY: 30,
			led: '#22c55e', ledW: 8, rounded: true, badge: 'JBL', badgePos: 'bottom', topCap: true
		});

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('JBL EON715', x, baseY + 18);
	}

	// ID 4: Kleine speaker 12 inch (dB Technologies OPERA)
	// ID 4: Kleine speaker 12 inch (dB Technologies OPERA)
	function drawSmallSpeaker(x, baseY, height) {
		height = height || 280;
		const topY = baseY - height;
		const w = 68, h = 112;
		const boxBottom = topY + h;

		drawFloorShadow(x, baseY, 32);
		drawTripod(x, baseY, baseY - 38, 28);
		drawPole(x, boxBottom, baseY - 38, 3);
		ctx.fillStyle = '#0f172a';
		ctx.fillRect(x - 9, boxBottom - 4, 18, 6);

		// dB Technologies OPERA 12 (foto): rechte kast, rooster over het volledige
		// front met 4 zichtbare schroeven en lichtgrijze rand, geen logo vooraan
		drawSpeakerCabinet(x, topY, w, h, {
			wooferR: 25, wooferY: 70,
			tweeterR: 8, tweeterY: 22,
			led: null, rounded: false, screws: true
		});

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('dB OPERA 12', x, baseY + 18);
	}

	// ID 11: Batterijspeaker JBL EON One Compact — compacte 8"-PA-speaker op
	// batterij: afgeronde kast met geïntegreerde handgreep bovenaan, rooster
	// over het front, JBL-logo, en een batterij-indicator met 4 groene LED's.
	function drawBatterySpeaker(x, baseY, height) {
		height = height || 235;
		const topY = baseY - height;
		const w = 58, h = 78;
		const boxBottom = topY + h;

		drawFloorShadow(x, baseY, 28);
		drawTripod(x, baseY, baseY - 34, 24);
		drawPole(x, boxBottom, baseY - 34, 2.6);
		ctx.fillStyle = '#0f172a';
		ctx.fillRect(x - 8, boxBottom - 3, 16, 5);

		ctx.save();
		ctx.translate(x - w / 2, topY);

		// kast: licht taps naar boven met sterk afgeronde hoeken
		const body = () => {
			ctx.beginPath();
			ctx.moveTo(6, 0);
			ctx.lineTo(w - 6, 0);
			ctx.quadraticCurveTo(w, 0, w, 7);
			ctx.lineTo(w + 1.5, h - 6);
			ctx.quadraticCurveTo(w + 1.5, h, w - 5, h);
			ctx.lineTo(5, h);
			ctx.quadraticCurveTo(-1.5, h, -1.5, h - 6);
			ctx.lineTo(0, 7);
			ctx.quadraticCurveTo(0, 0, 6, 0);
			ctx.closePath();
		};
		let g = ctx.createLinearGradient(0, 0, w, h);
		g.addColorStop(0, '#2a303c');
		g.addColorStop(0.5, '#151a23');
		g.addColorStop(1, '#07090e');
		ctx.fillStyle = g;
		body(); ctx.fill();
		ctx.strokeStyle = '#000'; ctx.lineWidth = 1; body(); ctx.stroke();

		// geïntegreerde handgreep: uitsparing in de bovenkant
		ctx.fillStyle = '#03050a';
		ctx.beginPath(); ctx.roundRect(w / 2 - 14, 3, 28, 6, [3]); ctx.fill();
		ctx.fillStyle = 'rgba(255,255,255,0.10)';
		ctx.fillRect(w / 2 - 13, 9, 26, 1);

		// rooster over het front met 8" woofer en kleine hoorn
		ctx.fillStyle = '#05070d';
		ctx.beginPath(); ctx.roundRect(4, 13, w - 8, h - 20, [4]); ctx.fill();
		drawWoofer(w / 2, 46, 18);
		drawTweeter(w / 2, 22, 5);
		ctx.drawImage(grilleDots(w - 8, h - 20), 4, 13);
		ctx.strokeStyle = 'rgba(120, 130, 146, 0.35)';
		ctx.beginPath(); ctx.roundRect(4, 13, w - 8, h - 20, [4]); ctx.stroke();

		// JBL-logo (oranje/wit) linksonder op het rooster
		ctx.fillStyle = '#f97316';
		ctx.fillRect(7, h - 15, 3, 6);
		ctx.fillStyle = '#e5e9f0';
		ctx.font = 'bold 5.5px Arial';
		ctx.textAlign = 'left';
		ctx.fillText('JBL', 11.5, h - 10);

		// batterij-indicator: 4 LED's rechtsonder, laadniveau loopt traag op en af
		const level = 2 + Math.round((Math.sin(time * 0.25 + x) + 1) * 1);
		for (let i = 0; i < 4; i++) {
			const on = i < level;
			ctx.fillStyle = on ? '#22c55e' : '#1f2937';
			if (on) { ctx.shadowColor = '#22c55e'; ctx.shadowBlur = 4; }
			ctx.fillRect(w - 24 + i * 4.5, h - 13, 3, 3);
			ctx.shadowBlur = 0;
		}

		// rubberen voetjes
		ctx.fillStyle = '#020306';
		ctx.fillRect(5, h - 1, 8, 2.5);
		ctx.fillRect(w - 13, h - 1, 8, 2.5);
		ctx.restore();

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('EON One Compact', x, baseY + 18);
	}

	// ID 5: Subwoofer 18 inch (dB Technologies SUB 618)
	// ID 5: Subwoofer 18 inch (dB Technologies SUB 618)
	function drawSubwoofer(x, y, w, h, label) {
		drawFloorShadow(x, y + h, w * 0.6);

		// dB Technologies SUB 618: rechte, iets hogere dan brede houten kast
		// (zwart gestructureerd), stalen rooster over het volledige front met
		// schroeven en lichte rand, 18" woofer, baspoort onderaan achter het
		// rooster, klein dB-logo, zijhandgrepen en een M20-paalbus bovenop
		ctx.save();
		ctx.translate(x - w / 2, y);

		// kast
		let g = ctx.createLinearGradient(0, 0, 0, h);
		g.addColorStop(0, '#22262f');
		g.addColorStop(0.5, '#14171e');
		g.addColorStop(1, '#08090d');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.roundRect(0, 0, w, h, [3]); ctx.fill();
		g = ctx.createLinearGradient(0, 0, w, 0);
		g.addColorStop(0, 'rgba(255,255,255,0.12)');
		g.addColorStop(0.35, 'rgba(255,255,255,0.03)');
		g.addColorStop(1, 'rgba(0,0,0,0.35)');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.roundRect(0, 0, w, h, [3]); ctx.fill();
		ctx.strokeStyle = '#000'; ctx.lineWidth = 1;
		ctx.beginPath(); ctx.roundRect(0, 0, w, h, [3]); ctx.stroke();

		// handgrepen in de zijwanden
		ctx.fillStyle = '#04060b';
		ctx.fillRect(1, h * 0.3, 4, 16);
		ctx.fillRect(w - 5, h * 0.3, 4, 16);
		ctx.fillStyle = 'rgba(255,255,255,0.08)';
		ctx.fillRect(1, h * 0.3, 4, 2);
		ctx.fillRect(w - 5, h * 0.3, 4, 2);

		// roosterveld met woofer en baspoort erachter
		const gx = 5, gy = 5, gw = w - 10, gh = h - 10;
		ctx.fillStyle = '#05070d';
		ctx.fillRect(gx, gy, gw, gh);
		drawWoofer(w / 2, gy + gh * 0.43, Math.min(gw, gh) * 0.43);
		ctx.fillStyle = '#000';
		ctx.beginPath(); ctx.roundRect(gx + 6, gy + gh - 13, gw - 12, 7, [2]); ctx.fill();
		ctx.strokeStyle = '#1c2533'; ctx.lineWidth = 1; ctx.stroke();
		ctx.drawImage(grilleDots(gw, gh), gx, gy);

		// lichte roosterrand + schroeven
		ctx.strokeStyle = 'rgba(160, 170, 186, 0.35)';
		ctx.strokeRect(gx + 0.5, gy + 0.5, gw - 1, gh - 1);
		ctx.fillStyle = '#5b6474';
		[[gx + 4, gy + 4], [gx + gw - 4, gy + 4], [gx + 4, gy + gh - 4], [gx + gw - 4, gy + gh - 4],
		 [gx + 4, gy + gh / 2], [gx + gw - 4, gy + gh / 2]].forEach(([sx, sy]) => {
			ctx.beginPath(); ctx.arc(sx, sy, 1.5, 0, Math.PI * 2); ctx.fill();
		});

		// dB-logo rechtsonder op het rooster
		ctx.fillStyle = '#e5e9f0';
		ctx.font = 'bold 7px Arial';
		ctx.textAlign = 'right';
		ctx.fillText('dB', gx + gw - 8, gy + gh - 17);

		// M20-paalbus bovenop
		ctx.fillStyle = '#0b0e15';
		ctx.beginPath(); ctx.ellipse(w / 2, 1.5, 7, 2.2, 0, 0, Math.PI * 2); ctx.fill();
		ctx.strokeStyle = '#3a4150'; ctx.stroke();
		ctx.fillStyle = '#000';
		ctx.beginPath(); ctx.ellipse(w / 2, 1.5, 3.2, 1, 0, 0, Math.PI * 2); ctx.fill();

		// rubberen voeten
		ctx.fillStyle = '#020306';
		ctx.fillRect(5, h - 1, 10, 3);
		ctx.fillRect(w - 15, h - 1, 10, 3);
		ctx.restore();

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText(label, x, y + h + 14);
	}

	// ID 16: DJ + DJ-booth
	// ID 16: DJ + DJ-booth
	function drawDJBooth(centerX, baseY, hasSub) {
		const boothW = 300, boothH = hasSub ? 125 : 145;
		const boothX = centerX - boothW / 2, boothY = baseY - boothH;

		drawFloorShadow(centerX, baseY, boothW * 0.55);

		// kast met plooien in het frontdoek
		let grad = ctx.createLinearGradient(boothX, boothY, boothX, boothY + boothH);
		grad.addColorStop(0, '#1e293b'); grad.addColorStop(1, '#02040a');
		ctx.fillStyle = grad;
		ctx.beginPath(); ctx.roundRect(boothX, boothY, boothW, boothH, [6, 6, 0, 0]); ctx.fill();
		ctx.strokeStyle = 'rgba(255,255,255,0.05)';
		ctx.lineWidth = 1;
		for (let px = boothX + 18; px < boothX + boothW - 12; px += 22) {
			ctx.beginPath(); ctx.moveTo(px, boothY + 6); ctx.lineTo(px, boothY + boothH - 4); ctx.stroke();
		}
		// merk op het frontdoek
		ctx.fillStyle = 'rgba(226, 232, 240, 0.5)';
		ctx.font = 'bold 8px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('BEAM & BASS', centerX, boothY + 12);

		// LED-wand met eq-bars
		ctx.fillStyle = '#02040a'; ctx.fillRect(boothX + 18, boothY + 14, boothW - 36, boothH - 34);
		const eqBars = 16;
		const barW = (boothW - 52) / eqBars;
		for (let i = 0; i < eqBars; i++) {
			const barH = 10 + Math.abs(Math.sin(time * 5 + i * 0.5)) * (boothH - 58);
			const hue = (time * 50 + i * 18) % 360;
			ctx.fillStyle = `hsla(${hue}, 90%, 60%, 0.9)`;
			ctx.fillRect(boothX + 26 + i * barW, boothY + boothH - 20 - barH, barW - 3, barH);
		}

		// tafelblad
		const topY = boothY;
		ctx.fillStyle = '#141d2e';
		ctx.fillRect(centerX - 112, topY - 13, 224, 13);
		ctx.fillStyle = '#2b3a55';
		ctx.fillRect(centerX - 112, topY - 13, 224, 3);

		// twee CDJ-decks met jog wheel en scherm
		const deck = (dx) => {
			const dw = 58, dh = 30, dx0 = dx - dw / 2, dy0 = topY - 13 - dh;
			ctx.fillStyle = '#0a0f1a';
			ctx.beginPath(); ctx.roundRect(dx0, dy0, dw, dh, [3]); ctx.fill();
			ctx.strokeStyle = '#334155'; ctx.lineWidth = 1; ctx.stroke();
			ctx.fillStyle = '#1e293b';
			ctx.beginPath(); ctx.arc(dx0 + dw / 2, dy0 + 19, 9.5, 0, Math.PI * 2); ctx.fill();
			ctx.strokeStyle = '#64748b'; ctx.stroke();
			const ja = time * 4 + dx;
			ctx.strokeStyle = '#e2e8f0'; ctx.lineWidth = 1.5;
			ctx.beginPath(); ctx.moveTo(dx0 + dw / 2, dy0 + 19);
			ctx.lineTo(dx0 + dw / 2 + Math.cos(ja) * 9, dy0 + 19 + Math.sin(ja) * 9); ctx.stroke();
			ctx.fillStyle = '#082f49';
			ctx.fillRect(dx0 + 7, dy0 + 4, 20, 7);
			ctx.fillStyle = '#1D4ED8';
			ctx.fillRect(dx0 + 9, dy0 + 6, 10 + Math.abs(Math.sin(time * 3 + dx)) * 6, 3);
		};
		deck(centerX - 64);
		deck(centerX + 64);

		// mixer met faders en knoppen
		ctx.fillStyle = '#0a0f1a';
		ctx.beginPath(); ctx.roundRect(centerX - 21, topY - 43, 42, 30, [3]); ctx.fill();
		ctx.strokeStyle = '#334155'; ctx.lineWidth = 1; ctx.stroke();
		for (let f = 0; f < 3; f++) {
			ctx.strokeStyle = '#475569';
			ctx.beginPath(); ctx.moveTo(centerX - 12 + f * 12, topY - 38); ctx.lineTo(centerX - 12 + f * 12, topY - 19); ctx.stroke();
			const fy = topY - 38 + (0.3 + 0.4 * Math.abs(Math.sin(time * 2 + f))) * 19;
			ctx.fillStyle = '#e2e8f0';
			ctx.fillRect(centerX - 14 + f * 12, fy, 4, 3);
		}
		ctx.fillStyle = '#f59e0b';
		ctx.beginPath(); ctx.arc(centerX - 12, topY - 41, 1.8, 0, Math.PI * 2); ctx.fill();
		ctx.beginPath(); ctx.arc(centerX + 12, topY - 41, 1.8, 0, Math.PI * 2); ctx.fill();

		// DJ: lijf, armen naar de decks, hoofd met hoofdtelefoon
		const bounce = Math.sin(time * 6) * 3.5;
		const djHeadY = topY - 72 + bounce;
		const djBodyY = topY - 20 + bounce;

		const jacketGrad = ctx.createLinearGradient(centerX - 45, topY, centerX + 45, djBodyY);
		jacketGrad.addColorStop(0, '#243350');
		jacketGrad.addColorStop(1, '#090d16');
		ctx.fillStyle = jacketGrad;
		ctx.beginPath();
		ctx.moveTo(centerX - 48, topY);
		ctx.lineTo(centerX + 48, topY);
		ctx.lineTo(centerX + 38, djBodyY);
		ctx.lineTo(centerX - 38, djBodyY);
		ctx.closePath();
		ctx.fill();
		// armen naar de decks
		ctx.strokeStyle = '#1b2740';
		ctx.lineWidth = 8;
		ctx.lineCap = 'round';
		ctx.beginPath(); ctx.moveTo(centerX - 38, topY - 6); ctx.lineTo(centerX - 64, topY - 40); ctx.stroke();
		ctx.beginPath(); ctx.moveTo(centerX + 38, topY - 6); ctx.lineTo(centerX + 64, topY - 40); ctx.stroke();
		// handen
		ctx.fillStyle = '#fbcfe8';
		ctx.beginPath(); ctx.arc(centerX - 64, topY - 42, 5.5, 0, Math.PI * 2); ctx.fill();
		ctx.beginPath(); ctx.arc(centerX + 64, topY - 42, 5.5, 0, Math.PI * 2); ctx.fill();
		// nek + hoofd
		ctx.fillStyle = '#fbcfe8';
		ctx.fillRect(centerX - 8, djHeadY + 12, 16, 16);
		ctx.beginPath(); ctx.arc(centerX, djHeadY, 18, 0, Math.PI * 2); ctx.fill();
		// haar
		ctx.fillStyle = '#0f172a';
		ctx.beginPath(); ctx.arc(centerX, djHeadY - 4, 18, Math.PI, Math.PI * 2); ctx.fill();
		// hoofdtelefoon
		ctx.strokeStyle = '#22d3ee'; ctx.lineWidth = 4;
		ctx.shadowColor = '#22d3ee'; ctx.shadowBlur = 15;
		ctx.beginPath();
		ctx.arc(centerX, djHeadY, 20, Math.PI * 0.15, Math.PI * 0.85, true);
		ctx.stroke();
		ctx.shadowBlur = 0;
		ctx.fillStyle = '#02040a';
		ctx.fillRect(centerX - 22, djHeadY - 4, 6, 12);
		ctx.fillRect(centerX + 16, djHeadY - 4, 6, 12);
	}

	function drawDJPlaceholder(centerX, baseY) {
		let boothW = 300, boothH = 120, boothX = centerX - boothW / 2, boothY = baseY - boothH;

		ctx.save();
		ctx.setLineDash([10, 8]);
		ctx.strokeStyle = 'rgba(148, 163, 184, 0.35)';
		ctx.lineWidth = 2;
		ctx.beginPath();
		ctx.roundRect(boothX, boothY, boothW, boothH, [6, 6, 0, 0]);
		ctx.stroke();

		ctx.fillStyle = 'rgba(148, 163, 184, 0.6)';
		ctx.font = '13px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('Kies "DJ" om de DJ en DJ-booth hier te tonen', centerX, boothY + boothH / 2 + 5);
		ctx.restore();
	}

	// ID 6: Spot Moving Head (Varytec Hero Spot 60)
	// ID 6: Spot Moving Head (Varytec Hero Spot 60)
	function drawMovingHead(x, baseY, height) {
		height = height || 260;
		const topY = baseY - height;

		drawFloorShadow(x, baseY, 34);
		drawTripod(x, baseY, baseY - 40, 30);
		drawPole(x, topY, baseY - 40, 4);

		// base van de moving head: brede zwarte voet (iets breder onderaan) met
		// VARYTEC-logo, LCD-scherm en 4 knoppen, op rubberen voetjes
		ctx.fillStyle = '#05070b';
		ctx.fillRect(x - 22, topY + 7, 6, 3);
		ctx.fillRect(x + 16, topY + 7, 6, 3);
		const baseG = ctx.createLinearGradient(0, topY - 10, 0, topY + 8);
		baseG.addColorStop(0, '#262c37');
		baseG.addColorStop(1, '#090c12');
		ctx.fillStyle = baseG;
		ctx.beginPath();
		ctx.moveTo(x - 23, topY - 10); ctx.lineTo(x + 23, topY - 10);
		ctx.lineTo(x + 26, topY + 8); ctx.lineTo(x - 26, topY + 8);
		ctx.closePath(); ctx.fill();
		ctx.strokeStyle = '#2a3242';
		ctx.lineWidth = 1;
		ctx.stroke();
		ctx.fillStyle = 'rgba(203, 213, 225, 0.7)';
		ctx.font = 'bold 3.6px Arial';
		ctx.textAlign = 'left';
		ctx.fillText('VARYTEC', x - 23, topY + 6);
		// backlit LCD met statusregel
		ctx.fillStyle = '#0b2a3a';
		ctx.fillRect(x - 20, topY - 8, 20, 7);
		ctx.fillStyle = '#67e8f9';
		ctx.fillRect(x - 18, topY - 6.5, 12 + Math.abs(Math.sin(time * 2 + x)) * 5, 4);
		// 4 bedienknoppen rechts van het scherm
		ctx.fillStyle = '#1e293b';
		for (let i = 0; i < 4; i++) {
			ctx.beginPath(); ctx.arc(x + 5 + i * 4.4, topY - 4.5, 1.7, 0, Math.PI * 2); ctx.fill();
		}
		ctx.fillStyle = '#22d3ee';
		ctx.beginPath(); ctx.arc(x + 5, topY - 4.5, 0.8, 0, Math.PI * 2); ctx.fill();

		const swing = Math.sin(time * 1.8 + x) * 0.65;
		const hue = (time * 40 + x * 10) % 360;
		const pivotY = topY - 10;

		ctx.save();
		ctx.translate(x, pivotY);
		ctx.rotate(swing);

		// yoke (Hero-stijl): brede, mat-zwarte U-beugel met afgeronde armen,
		// rechterarm met verticaal "HERO"-logo en ventilatiesleufjes
		const yokeG = ctx.createLinearGradient(-20, 0, 20, 0);
		yokeG.addColorStop(0, '#0b0e14');
		yokeG.addColorStop(0.5, '#1f2530');
		yokeG.addColorStop(1, '#0b0e14');
		ctx.fillStyle = yokeG;
		ctx.beginPath(); ctx.roundRect(-20, -30, 7, 36, [3]); ctx.fill();
		ctx.beginPath(); ctx.roundRect(13, -30, 7, 36, [3]); ctx.fill();
		ctx.beginPath(); ctx.roundRect(-20, 0, 40, 7, [2]); ctx.fill();
		ctx.strokeStyle = '#000'; ctx.lineWidth = 0.8;
		ctx.beginPath(); ctx.roundRect(13, -30, 7, 36, [3]); ctx.stroke();
		ctx.save();
		ctx.translate(17, -12);
		ctx.rotate(Math.PI / 2);
		ctx.fillStyle = 'rgba(148, 163, 184, 0.55)';
		ctx.font = 'bold 4.5px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('HERO', 0, 1.5);
		ctx.restore();
		ctx.strokeStyle = 'rgba(0,0,0,0.7)';
		for (let vy = -28; vy < -22; vy += 2) {
			ctx.beginPath(); ctx.moveTo(14.5, vy); ctx.lineTo(18.5, vy); ctx.stroke();
		}

		// kantelende kop: ronde cilinder met dikke voorring (zoals op de foto)
		const headG = ctx.createRadialGradient(-5, -34, 2, 0, -28, 17);
		headG.addColorStop(0, '#323a48');
		headG.addColorStop(0.7, '#151a23');
		headG.addColorStop(1, '#07090d');
		ctx.fillStyle = headG;
		ctx.beginPath(); ctx.roundRect(-13, -44, 26, 34, [12]); ctx.fill();
		ctx.strokeStyle = '#05070d';
		ctx.lineWidth = 1;
		ctx.stroke();
		// draaipunten van de kop in de yoke
		ctx.fillStyle = '#2a313d';
		ctx.beginPath(); ctx.arc(-14, -26, 3, 0, Math.PI * 2); ctx.fill();
		ctx.beginPath(); ctx.arc(14, -26, 3, 0, Math.PI * 2); ctx.fill();

		// lens met concentrische rubberen ringen rond de gloeiende lens
		ctx.fillStyle = '#0c0f15';
		ctx.beginPath(); ctx.arc(0, -40, 12, 0, Math.PI * 2); ctx.fill();
		ctx.strokeStyle = '#2b3240';
		ctx.lineWidth = 1.4;
		ctx.beginPath(); ctx.arc(0, -40, 11, 0, Math.PI * 2); ctx.stroke();
		ctx.strokeStyle = '#1b2029';
		ctx.beginPath(); ctx.arc(0, -40, 8.8, 0, Math.PI * 2); ctx.stroke();
		const beamColor = `hsla(${hue}, 100%, 65%, 0.95)`;
		const lensG = ctx.createRadialGradient(-1.5, -41.5, 0.5, 0, -40, 7);
		lensG.addColorStop(0, '#ffffff');
		lensG.addColorStop(0.35, beamColor);
		lensG.addColorStop(1, `hsla(${hue}, 100%, 30%, 0.95)`);
		ctx.fillStyle = lensG;
		ctx.shadowColor = beamColor; ctx.shadowBlur = 20;
		ctx.beginPath(); ctx.arc(0, -40, 7, 0, Math.PI * 2); ctx.fill();
		ctx.shadowBlur = 0;
		// gobo-patroon in de lens (draaiend)
		ctx.strokeStyle = 'rgba(0,0,0,0.35)';
		ctx.lineWidth = 0.9;
		for (let gi = 0; gi < 3; gi++) {
			const ga = time * 1.5 + gi * Math.PI / 3;
			ctx.beginPath();
			ctx.moveTo(Math.cos(ga) * 6, -40 + Math.sin(ga) * 6);
			ctx.lineTo(-Math.cos(ga) * 6, -40 - Math.sin(ga) * 6);
			ctx.stroke();
		}

		// bundelkegel vanuit de lens
		ctx.globalCompositeOperation = 'screen';
		const beamHeight = 280;
		const coneGrad = ctx.createLinearGradient(0, -40, 0, -40 - beamHeight);
		coneGrad.addColorStop(0, `hsla(${hue}, 100%, 60%, 0.3)`);
		coneGrad.addColorStop(1, 'transparent');
		ctx.fillStyle = coneGrad;
		ctx.beginPath();
		ctx.moveTo(-6, -40); ctx.lineTo(6, -40);
		ctx.lineTo(95, -40 - beamHeight); ctx.lineTo(-95, -40 - beamHeight);
		ctx.closePath();
		ctx.fill();
		ctx.restore();

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('Hero Spot 60', x, baseY + 18);
	}

	// ID 7: Wash Moving Head (Varytec Hero Wash 1940 IP)
	// ID 7: Wash Moving Head (Varytec Hero Wash 1940 IP)
	function drawWashMovingHead(x, baseY, height) {
		height = height || 255;
		const topY = baseY - height;

		drawFloorShadow(x, baseY, 36);
		drawTripod(x, baseY, baseY - 40, 30);
		drawPole(x, topY, baseY - 40, 4);

		// base (foto): zwarte voet met koelribben bovenaan, blauw LCD "001",
		// menu-/pijltjesknoppen en vier pootjes
		ctx.fillStyle = '#05070b';
		[-22, -9, 5, 18].forEach(px => ctx.fillRect(x + px, topY + 7, 4, 4));
		const wBaseG = ctx.createLinearGradient(0, topY - 10, 0, topY + 8);
		wBaseG.addColorStop(0, '#242a35');
		wBaseG.addColorStop(1, '#090c12');
		ctx.fillStyle = wBaseG;
		ctx.beginPath(); ctx.roundRect(x - 27, topY - 10, 54, 18, [4]); ctx.fill();
		ctx.strokeStyle = '#2a3242'; ctx.lineWidth = 1; ctx.stroke();
		ctx.strokeStyle = 'rgba(0,0,0,0.6)';
		for (let rx = x - 24; rx <= x + 24; rx += 3) {
			ctx.beginPath(); ctx.moveTo(rx, topY - 9); ctx.lineTo(rx, topY - 6); ctx.stroke();
		}
		ctx.fillStyle = '#1d4ed8';
		ctx.fillRect(x - 5, topY - 4, 10, 8);
		ctx.fillStyle = '#bfdbfe';
		ctx.font = 'bold 4.5px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('001', x, topY + 1.8);
		ctx.fillStyle = '#2a313d';
		[[-10, -1.5], [-10, 2.5], [10, -1.5], [10, 2.5]].forEach(([bx, by]) => {
			ctx.beginPath(); ctx.arc(x + bx, topY + by, 1.5, 0, Math.PI * 2); ctx.fill();
		});

		const swing = Math.sin(time * 1.3 + x) * 0.55;
		const hue = (time * 30 + x * 12) % 360;

		ctx.save();
		ctx.translate(x, topY - 10);
		ctx.rotate(swing);

		// yoke-armen: brede, platte U-beugel die rond de grote trommel past
		const washYokeG = ctx.createLinearGradient(-26, 0, 26, 0);
		washYokeG.addColorStop(0, '#0b0e14');
		washYokeG.addColorStop(0.5, '#222833');
		washYokeG.addColorStop(1, '#0b0e14');
		ctx.fillStyle = washYokeG;
		ctx.beginPath(); ctx.roundRect(-27, -36, 7, 42, [3]); ctx.fill();
		ctx.beginPath(); ctx.roundRect(20, -36, 7, 42, [3]); ctx.fill();
		ctx.beginPath(); ctx.roundRect(-27, 0, 54, 7, [2]); ctx.fill();
		ctx.fillStyle = '#5b6474';
		[[-23.5, -32], [-23.5, -6], [23.5, -32], [23.5, -6]].forEach(([bx, by]) => {
			ctx.beginPath(); ctx.arc(bx, by, 0.9, 0, Math.PI * 2); ctx.fill();
		});

		// kop (Hero Wash 1940 IP, foto): grote ronde trommel met koelribben
		// rondom, zwarte frontring en 19 zeshoekige lenzen in honingraat
		const faceY = -28, faceR = 17;
		ctx.fillStyle = '#0d1016';
		for (let i = 0; i < 16; i++) {
			const a = i / 16 * Math.PI * 2;
			ctx.save();
			ctx.translate(Math.cos(a) * (faceR + 1.5), faceY + Math.sin(a) * (faceR + 1.5));
			ctx.rotate(a);
			ctx.fillRect(-1.5, -1.6, 3.5, 3.2);
			ctx.restore();
		}
		const drumG = ctx.createRadialGradient(-6, faceY - 6, 2, 0, faceY, faceR + 1);
		drumG.addColorStop(0, '#30384a');
		drumG.addColorStop(1, '#080a0f');
		ctx.fillStyle = drumG;
		ctx.beginPath(); ctx.arc(0, faceY, faceR + 1, 0, Math.PI * 2); ctx.fill();
		ctx.strokeStyle = '#000';
		ctx.lineWidth = 1;
		ctx.stroke();
		// frontglas
		const lensColor = `hsla(${hue}, 100%, 65%, 0.95)`;
		const glassG = ctx.createRadialGradient(0, faceY, 2, 0, faceY, faceR - 1);
		glassG.addColorStop(0, `hsla(${hue}, 100%, 55%, 0.55)`);
		glassG.addColorStop(1, `hsla(${hue}, 100%, 25%, 0.65)`);
		ctx.fillStyle = glassG;
		ctx.beginPath(); ctx.arc(0, faceY, faceR - 1.5, 0, Math.PI * 2); ctx.fill();
		// 19 hex-lenzen: 1 in het midden, ring van 6, ring van 12
		const lensPts = [[0, 0]];
		for (let i = 0; i < 6; i++) {
			const a = i / 6 * Math.PI * 2 + Math.PI / 6;
			lensPts.push([Math.cos(a) * 6.2, Math.sin(a) * 6.2]);
		}
		for (let i = 0; i < 12; i++) {
			const a = i / 12 * Math.PI * 2 + Math.PI / 6;
			const rr = (i % 2 === 0) ? 12.4 : 10.8;
			lensPts.push([Math.cos(a) * rr, Math.sin(a) * rr]);
		}
		ctx.shadowColor = lensColor; ctx.shadowBlur = 10;
		lensPts.forEach(([lx, ly]) => {
			const lg = ctx.createRadialGradient(lx - 0.8, faceY + ly - 0.8, 0.3, lx, faceY + ly, 3.2);
			lg.addColorStop(0, '#ffffff');
			lg.addColorStop(0.45, lensColor);
			lg.addColorStop(1, `hsla(${hue}, 100%, 35%, 0.9)`);
			ctx.fillStyle = lg;
			hexPath(lx, faceY + ly, 3.1);
			ctx.fill();
		});
		ctx.shadowBlur = 0;
		ctx.strokeStyle = 'rgba(0,0,0,0.45)';
		ctx.lineWidth = 0.6;
		lensPts.forEach(([lx, ly]) => { hexPath(lx, faceY + ly, 3.1); ctx.stroke(); });

		// brede waaierbundel
		ctx.globalCompositeOperation = 'screen';
		const beamHeight = 290;
		const coneGrad = ctx.createLinearGradient(0, -38, 0, -38 - beamHeight);
		coneGrad.addColorStop(0, `hsla(${hue}, 95%, 60%, 0.34)`);
		coneGrad.addColorStop(1, 'transparent');
		ctx.fillStyle = coneGrad;
		ctx.beginPath();
		ctx.moveTo(-16, -38);
		ctx.lineTo(16, -38);
		ctx.lineTo(150, -38 - beamHeight);
		ctx.lineTo(-150, -38 - beamHeight);
		ctx.closePath();
		ctx.fill();
		ctx.restore();

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('Hero Wash 1940', x, baseY + 18);
	}

	// ID 9: Blinder + wash
	// ID 9: Blinder + wash
	function drawWasher(x, baseY, height) {
		height = height || 240;
		const topY = baseY - height;

		drawFloorShadow(x, baseY, 34);
		drawTripod(x, baseY, baseY - 42, 30);
		drawPole(x, topY + 4, baseY - 42, 3.5);

		// U-beugel aan de zijkanten met stelknop (Varytec Colors SonicStrobe, foto)
		ctx.fillStyle = '#0b0e14';
		ctx.fillRect(x - 35, topY - 4, 4, 12);
		ctx.fillRect(x + 31, topY - 4, 4, 12);
		ctx.fillRect(x - 35, topY + 6, 70, 3);
		ctx.fillStyle = '#1a1f29';
		ctx.beginPath(); ctx.roundRect(x + 33, topY - 3, 6, 5, [2]); ctx.fill();
		ctx.beginPath(); ctx.roundRect(x - 39, topY - 3, 6, 5, [2]); ctx.fill();

		// brede platte behuizing met dunne zwarte rand
		let g = ctx.createLinearGradient(0, topY - 15, 0, topY + 10);
		g.addColorStop(0, '#262c37');
		g.addColorStop(1, '#07090e');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.roundRect(x - 31, topY - 15, 62, 26, [2]); ctx.fill();
		ctx.strokeStyle = '#000'; ctx.lineWidth = 1; ctx.stroke();

		// RGB-pixelmatrix: bovenste helft loopt van rood naar groen, onderste
		// helft van blauw naar magenta (zoals op de foto), kleuren schuiven mee
		const hue = (time * 45 + x) % 360;
		const pxW = 2.6, pxH = 2.6;
		for (let r = 0; r < 7; r++) {
			const ly = topY - 12.5 + r * pxH + (r >= 3 ? 4 : 0);
			if (r === 3) continue;
			for (let c = 0; c < 22; c++) {
				const lx = x - 28.5 + c * pxW;
				const base = r < 3 ? (hue + c * 6) : (hue + 200 + c * 5);
				ctx.fillStyle = `hsl(${base % 360}, 100%, ${55 + ((c + r) % 2) * 8}%)`;
				ctx.fillRect(lx, ly, pxW - 0.6, pxH - 0.6);
			}
		}
		// zachte gloed over de matrix
		ctx.save();
		ctx.globalCompositeOperation = 'screen';
		ctx.shadowColor = `hsl(${hue}, 100%, 60%)`; ctx.shadowBlur = 14;
		ctx.fillStyle = `hsla(${hue}, 100%, 60%, 0.12)`;
		ctx.fillRect(x - 29, topY - 13, 58, 22);
		ctx.restore();

		// witte strobe-strip (3 rijen SMD's) in het midden, flitst
		const strobeOn = Math.sin(time * 16 + x) > 0.75;
		ctx.fillStyle = strobeOn ? '#ffffff' : '#c9d2de';
		if (strobeOn) { ctx.shadowColor = '#ffffff'; ctx.shadowBlur = 18; }
		ctx.fillRect(x - 29, topY - 4.6, 58, 3.6);
		ctx.shadowBlur = 0;
		ctx.strokeStyle = 'rgba(0,0,0,0.35)';
		ctx.lineWidth = 0.5;
		for (let sx = x - 28; sx < x + 29; sx += 2) {
			ctx.beginPath(); ctx.moveTo(sx, topY - 4.6); ctx.lineTo(sx, topY - 1); ctx.stroke();
		}
		if (strobeOn) {
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			const fl = ctx.createRadialGradient(x, topY - 3, 2, x, topY - 3, 70);
			fl.addColorStop(0, 'rgba(255,255,255,0.35)');
			fl.addColorStop(1, 'rgba(255,255,255,0)');
			ctx.fillStyle = fl;
			ctx.beginPath(); ctx.arc(x, topY - 3, 70, 0, Math.PI * 2); ctx.fill();
			ctx.restore();
		}

		// zachte gloed naar beneden
		ctx.save();
		ctx.globalCompositeOperation = 'screen';
		const wg = ctx.createLinearGradient(0, topY + 8, 0, baseY);
		wg.addColorStop(0, `hsla(${hue}, 100%, 60%, 0.12)`);
		wg.addColorStop(1, 'transparent');
		ctx.fillStyle = wg;
		ctx.beginPath();
		ctx.moveTo(x - 24, topY + 8); ctx.lineTo(x + 24, topY + 8);
		ctx.lineTo(x + 70, baseY); ctx.lineTo(x - 70, baseY);
		ctx.closePath(); ctx.fill();
		ctx.restore();

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('SonicStrobe', x, baseY + 18);
	}

	// ID 8: Lichtbar (Chauvet DJ GigBAR 2)
	// ID 8: Lichtbar (Chauvet DJ GigBAR 2)
	// ID 8: Lichtbar (Chauvet DJ GigBAR 2) — zilverkleurige bar op zwart statief,
	// laser + 4 strobes bovenop, 2 par-cans in het midden en 2 derby's aan de buitenkant
	function drawGigbar(x, baseY, height) {
		height = height || 355;
		const topY = baseY - height;
		const barW = 176, barH = 12;
		const barY = topY + 14;   // bovenkant van de dwarsbalk
		const hubY = baseY - 55;  // punt waar de poten samenkomen

		drawFloorShadow(x, baseY, 56);

		// drie zwarte poten met kruisverbindingen ertussen (zoals op de foto)
		ctx.lineCap = 'round';
		ctx.strokeStyle = '#111827';
		ctx.lineWidth = 4;
		ctx.beginPath(); ctx.moveTo(x, hubY); ctx.lineTo(x - 50, baseY); ctx.stroke();
		ctx.beginPath(); ctx.moveTo(x, hubY); ctx.lineTo(x + 50, baseY); ctx.stroke();
		ctx.beginPath(); ctx.moveTo(x, hubY); ctx.lineTo(x, baseY + 2); ctx.stroke();
		ctx.lineWidth = 2;
		ctx.strokeStyle = '#1f2937';
		ctx.beginPath(); ctx.moveTo(x - 34, baseY - 22); ctx.lineTo(x + 34, baseY - 22); ctx.stroke();
		ctx.beginPath(); ctx.moveTo(x - 26, baseY - 34); ctx.lineTo(x, baseY - 10); ctx.stroke();
		ctx.beginPath(); ctx.moveTo(x + 26, baseY - 34); ctx.lineTo(x, baseY - 10); ctx.stroke();

		// centrale zwarte paal met klemring
		const poleGrad = ctx.createLinearGradient(x - 4, 0, x + 4, 0);
		poleGrad.addColorStop(0, '#0b0f16');
		poleGrad.addColorStop(0.5, '#3a4354');
		poleGrad.addColorStop(1, '#0b0f16');
		ctx.fillStyle = poleGrad;
		ctx.fillRect(x - 4, barY, 8, hubY - barY);
		ctx.fillStyle = '#0f172a';
		ctx.fillRect(x - 8, hubY - 6, 16, 8);

		// zilverkleurige dwarsbalk met bouten en merkje
		let barGrad = ctx.createLinearGradient(0, barY, 0, barY + barH);
		barGrad.addColorStop(0, '#aab6c6');
		barGrad.addColorStop(0.45, '#8b98ab');
		barGrad.addColorStop(1, '#5f6d82');
		ctx.fillStyle = barGrad;
		ctx.fillRect(x - barW / 2, barY, barW, barH);
		ctx.strokeStyle = '#475569';
		ctx.lineWidth = 1;
		ctx.strokeRect(x - barW / 2, barY, barW, barH);
		ctx.fillStyle = '#556274';
		for (let bx = x - barW / 2 + 10; bx < x + barW / 2 - 6; bx += 22) {
			const rel = bx - x;
			if (Math.abs(rel) > 24 && Math.abs(rel) < 52) continue; // hier zitten de strobe-cellen in de balk
			ctx.beginPath(); ctx.arc(bx, barY + barH / 2, 1.6, 0, Math.PI * 2); ctx.fill();
		}
		ctx.fillStyle = '#334155';
		ctx.font = 'bold 7px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('GIGBAR', x, barY + barH - 3);
		// eindkappen
		ctx.fillStyle = '#334155';
		ctx.fillRect(x - barW / 2 - 3, barY - 1, 4, barH + 2);
		ctx.fillRect(x + barW / 2 - 1, barY - 1, 4, barH + 2);

		// bovenop: laser in het midden + 4 strobe-cellen in een rijtje
		ctx.fillStyle = '#0a0f1a';
		ctx.beginPath(); ctx.roundRect(x - 9, barY - 12, 18, 12, [2]); ctx.fill();
		ctx.strokeStyle = '#334155'; ctx.lineWidth = 1; ctx.stroke();
		const laserHue = (time * 90) % 360;
		ctx.fillStyle = `hsl(${laserHue}, 100%, 60%)`;
		ctx.shadowColor = ctx.fillStyle; ctx.shadowBlur = 8;
		ctx.beginPath(); ctx.arc(x, barY - 8, 3, 0, Math.PI * 2); ctx.fill();
		ctx.shadowBlur = 0;
		const strobeOn = Math.sin(time * 14) > 0.6;
		[-46, -30, 30, 46].forEach(off => {
			// strobe-cellen verzonken IN de donkergrijze balk
			ctx.fillStyle = strobeOn ? '#ffffff' : '#3d4a5e';
			if (strobeOn) { ctx.shadowColor = '#ffffff'; ctx.shadowBlur = 12; }
			ctx.beginPath(); ctx.roundRect(x + off - 5, barY + 2, 10, barH - 4, [2]); ctx.fill();
			ctx.shadowBlur = 0;
			ctx.strokeStyle = 'rgba(0, 0, 0, 0.45)';
			ctx.lineWidth = 1;
			ctx.stroke();
		});
		// dunne laserstralen vanaf de top van de laser
		ctx.save();
		ctx.globalCompositeOperation = 'screen';
		for (let i = -2; i <= 2; i++) {
			const a = i * 0.3 + Math.sin(time * 4 + i) * 0.2;
			ctx.beginPath();
			ctx.moveTo(x, barY - 10);
			ctx.lineTo(x + Math.sin(a) * 130, barY - 10 - Math.cos(a) * 150);
			ctx.strokeStyle = `hsla(${laserHue}, 100%, 55%, 0.7)`;
			ctx.lineWidth = 1.5;
			ctx.stroke();
		}
		ctx.restore();

		// onder de balk: 2 par-cans in het midden, 2 derby's aan de buitenkant
		const mountY = barY + barH;

		// par-cans (midden): ronde 4-in-1 LED-face
		[-28, 28].forEach((off, i) => {
			const sx = x + off;
			const hue = (time * 40 + i * 120) % 360;
			ctx.strokeStyle = '#1f2937';
			ctx.lineWidth = 2.5;
			ctx.beginPath(); ctx.moveTo(sx - 9, mountY); ctx.lineTo(sx - 9, mountY + 7); ctx.stroke();
			ctx.beginPath(); ctx.moveTo(sx + 9, mountY); ctx.lineTo(sx + 9, mountY + 7); ctx.stroke();
			const cg = ctx.createRadialGradient(sx - 3, mountY + 14, 2, sx, mountY + 17, 12);
			cg.addColorStop(0, '#3b4a61');
			cg.addColorStop(1, '#0a0f1a');
			ctx.fillStyle = cg;
			ctx.beginPath(); ctx.arc(sx, mountY + 17, 11.5, 0, Math.PI * 2); ctx.fill();
			ctx.strokeStyle = '#05070d'; ctx.lineWidth = 1; ctx.stroke();
			const col = `hsl(${hue}, 100%, 60%)`;
			ctx.fillStyle = col;
			ctx.shadowColor = col; ctx.shadowBlur = 10;
			[[-4.5, -3.5], [4.5, -3.5], [-4.5, 3.5], [4.5, 3.5]].forEach(p => {
				ctx.beginPath(); ctx.arc(sx + p[0], mountY + 17 + p[1], 3.2, 0, Math.PI * 2); ctx.fill();
			});
			ctx.shadowBlur = 0;
			// neerwaartse bundel uit de par
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			const bg = ctx.createLinearGradient(0, mountY + 28, 0, baseY);
			bg.addColorStop(0, `hsla(${hue}, 100%, 60%, 0.35)`);
			bg.addColorStop(1, 'transparent');
			ctx.fillStyle = bg;
			ctx.beginPath();
			ctx.moveTo(sx - 8, mountY + 28); ctx.lineTo(sx + 8, mountY + 28);
			ctx.lineTo(sx + (off >= 0 ? 42 : -42), baseY); ctx.lineTo(sx - (off >= 0 ? 42 : -42), baseY);
			ctx.closePath(); ctx.fill();
			ctx.restore();
		});

		// derby's (buiten): kast met draaiende spiegel en gekleurde straaltjes
		[-68, 68].forEach((off, i) => {
			const sx = x + off;
			const hue = (time * 60 + i * 180) % 360;
			ctx.strokeStyle = '#1f2937';
			ctx.lineWidth = 2.5;
			ctx.beginPath(); ctx.moveTo(sx, mountY); ctx.lineTo(sx, mountY + 6); ctx.stroke();
			let dg = ctx.createLinearGradient(sx - 11, 0, sx + 11, 0);
			dg.addColorStop(0, '#0a0f1a');
			dg.addColorStop(0.5, '#4a586f');
			dg.addColorStop(1, '#0a0f1a');
			ctx.fillStyle = dg;
			ctx.beginPath(); ctx.roundRect(sx - 11, mountY + 5, 22, 18, [4]); ctx.fill();
			ctx.strokeStyle = '#05070d'; ctx.lineWidth = 1; ctx.stroke();
			// gefacetteerd rechthoekig lensvlak (GigBAR-derby, foto): raster van
			// kleine lensjes dat in de kleur van de derby oplicht
			ctx.fillStyle = `hsl(${hue}, 100%, 22%)`;
			ctx.beginPath(); ctx.roundRect(sx - 8.5, mountY + 9, 17, 12, [2]); ctx.fill();
			ctx.shadowColor = `hsl(${hue}, 100%, 60%)`; ctx.shadowBlur = 10;
			for (let ly = 0; ly < 3; ly++) {
				for (let lx = 0; lx < 5; lx++) {
					const lit = ((lx + ly + Math.floor(time * 6)) % 3) === 0;
					ctx.fillStyle = `hsl(${(hue + ly * 25) % 360}, 100%, ${lit ? 72 : 48}%)`;
					ctx.fillRect(sx - 7.5 + lx * 3.1, mountY + 10 + ly * 3.6, 2.6, 3);
				}
			}
			ctx.shadowBlur = 0;
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			for (let r = -1; r <= 1; r++) {
				const a = r * 0.45 + time * 2;
				ctx.beginPath();
				ctx.moveTo(sx, mountY + 24);
				ctx.lineTo(sx + Math.sin(a) * 70, mountY + 24 + Math.cos(a) * 90);
				ctx.strokeStyle = `hsla(${(hue + r * 60) % 360}, 100%, 60%, 0.5)`;
				ctx.lineWidth = 1.5;
				ctx.stroke();
			}
			ctx.restore();
		});

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('Lichtbar', x, baseY + 18);
	}

	function drawUpBeam(x, yBottom, yTop, hue) {
		// brede, zachte waas
		let g = ctx.createLinearGradient(0, yBottom, 0, yTop);
		g.addColorStop(0, `hsla(${hue}, 100%, 65%, 0.35)`);
		g.addColorStop(1, `hsla(${hue}, 100%, 65%, 0)`);
		ctx.beginPath(); ctx.moveTo(x - 18, yBottom); ctx.lineTo(x + 18, yBottom);
		ctx.lineTo(x + 110, yTop); ctx.lineTo(x - 110, yTop); ctx.closePath();
		ctx.fillStyle = g; ctx.fill();
		// fellere kern
		g = ctx.createLinearGradient(0, yBottom, 0, yTop);
		g.addColorStop(0, `hsla(${hue}, 100%, 70%, 0.3)`);
		g.addColorStop(1, `hsla(${hue}, 100%, 70%, 0)`);
		ctx.beginPath(); ctx.moveTo(x - 7, yBottom); ctx.lineTo(x + 7, yBottom);
		ctx.lineTo(x + 45, yTop); ctx.lineTo(x - 45, yTop); ctx.closePath();
		ctx.fillStyle = g; ctx.fill();
	}

	function floorLightPositions(n, centerX) {
		if (n <= 0) return [];
		if (n === 1) return [centerX];
		// Tot 8 bars past de rij binnen 600px rond het midden; daarna blijft de
		// tussenruimte minimaal 90px en groeit de totale breedte van de rij mee
		// (de auto-zoom van het podium maakt de bredere rij zichtbaar).
		const spacing = n <= 8 ? Math.min(300, 600 / (n - 1)) : Math.max(600 / (n - 1), 90);
		return Array.from({ length: n }, (_, i) => centerX + (i - (n - 1) / 2) * spacing);
	}

	// Posities voor par-vloerlichten: als er LED-bars staan, gaan de pars in de
	// GATEN tussen de bars (plus een halve stap aan de uiteinden), zodat ze nooit
	// recht voor een LED-bar staan. Zonder bars: eigen rij rond het midden.
	// Daarna worden conflicten met bars/andere pars weggeschoven.
	function parFloorLightPositions(n, centerX, barPositions) {
		if (n <= 0) return [];
		const parHalf = ROLE_HALF_WIDTH.par_light || 24;
		const minBarGap = parHalf + 6;          // mag dicht bij een bar, maar er niet op
		const parSpacing = Math.max(parHalf * 2 + 16, 56);
		const bars = (barPositions || []).slice().sort((a, b) => a - b);

		let candidates;
		if (bars.length === 0) {
			const spacing = n > 1 ? Math.max(Math.min(300, 600 / (n - 1)), parSpacing) : 0;
			candidates = Array.from({ length: n }, (_, i) => centerX + (i - (n - 1) / 2) * spacing);
		} else {
			const barSpacing = bars.length > 1 ? (bars[bars.length - 1] - bars[0]) / (bars.length - 1) : 90;
			candidates = [bars[0] - barSpacing / 2];
			for (let i = 0; i < bars.length - 1; i++) candidates.push((bars[i] + bars[i + 1]) / 2);
			candidates.push(bars[bars.length - 1] + barSpacing / 2);
			// meer pars dan gaten? rij aan beide kanten uitbreiden
			while (candidates.length < n) {
				candidates.push(candidates[candidates.length - 1] + parSpacing);
				candidates.unshift(candidates[0] - parSpacing);
			}
			// verdeel de pars gelijkmatig over de beschikbare gaten
			const picked = [];
			for (let i = 0; i < n; i++) {
				picked.push(candidates[Math.round(i * (candidates.length - 1) / Math.max(1, n - 1))]);
			}
			candidates = picked;
		}

		// conflicten oplossen: schuif weg van LED-bars en al geplaatste pars
		const out = [];
		for (const x0 of candidates) {
			let x = x0;
			let guard = 0;
			while (guard++ < 300) {
				let clash = false;
				for (const bx of bars) {
					if (Math.abs(x - bx) < minBarGap) { clash = true; break; }
				}
				if (!clash) {
					for (const px of out) {
						if (Math.abs(x - px) < parSpacing) { clash = true; break; }
					}
				}
				if (!clash) break;
				x += (x >= centerX ? 1 : -1) * 6;
			}
			out.push(x);
		}
		return out.sort((a, b) => a - b);
	}

	// ID 14: LED-bar op de vloer
	// ID 14: LED-bar op de vloer
	function drawFloorLight(x, baseY) {
		const y = baseY + 32;
		const barW = 84, barH = 13;

		drawFloorShadow(x, baseY + 4, barW * 0.55);
		drawLightPool(x, baseY + 6, 66, (time * 45 + x) % 360, 0.16);

		// beugel (foto): twee schuine zijplaten op een platte voetbalk
		ctx.fillStyle = '#0a0d13';
		ctx.fillRect(x - 22, y + barH + 4, 44, 3);
		ctx.beginPath();
		ctx.moveTo(x - 20, y + barH + 4); ctx.lineTo(x - 16, y + barH - 1);
		ctx.lineTo(x - 12, y + barH - 1); ctx.lineTo(x - 15, y + barH + 4); ctx.closePath(); ctx.fill();
		ctx.beginPath();
		ctx.moveTo(x + 20, y + barH + 4); ctx.lineTo(x + 16, y + barH - 1);
		ctx.lineTo(x + 12, y + barH - 1); ctx.lineTo(x + 15, y + barH + 4); ctx.closePath(); ctx.fill();
		ctx.fillStyle = '#b08d3c';
		ctx.beginPath(); ctx.arc(x - 6, y + barH + 5.5, 1.3, 0, Math.PI * 2); ctx.fill();
		ctx.beginPath(); ctx.arc(x + 6, y + barH + 5.5, 1.3, 0, Math.PI * 2); ctx.fill();

		// behuizing: smalle zwarte aluminium bar
		let g = ctx.createLinearGradient(0, y, 0, y + barH);
		g.addColorStop(0, '#20252f');
		g.addColorStop(1, '#05070b');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.roundRect(x - barW / 2, y, barW, barH, [1.5]); ctx.fill();
		ctx.strokeStyle = '#000'; ctx.lineWidth = 1; ctx.stroke();

		// 3 rijen SMD-LED's (Varytec Blitz Bar 240): boven en onder wisselen de
		// helften oranje/groen, middelste rij is een witte strobe-rij
		const swap = Math.sin(time * 1.6 + x * 0.01) > 0;
		const orange = '#fb923c', green = '#22c55e';
		const dots = 26;
		const step = (barW - 6) / dots;
		const strobeOn = Math.sin(time * 13 + x) > 0.8;
		ctx.shadowBlur = 5;
		for (let i = 0; i < dots; i++) {
			const lx = x - barW / 2 + 3 + i * step;
			const leftHalf = i < dots / 2;
			const topCol = (leftHalf !== swap) ? orange : green;
			const botCol = (leftHalf !== swap) ? green : orange;
			ctx.fillStyle = topCol; ctx.shadowColor = topCol;
			ctx.fillRect(lx, y + 2, step - 0.9, 2.4);
			ctx.fillStyle = strobeOn ? '#ffffff' : '#dbe3ee';
			ctx.shadowColor = '#ffffff';
			ctx.fillRect(lx, y + 5.3, step - 0.9, 2.4);
			ctx.fillStyle = botCol; ctx.shadowColor = botCol;
			ctx.fillRect(lx, y + 8.6, step - 0.9, 2.4);
		}
		ctx.shadowBlur = 0;

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('Blitz Bar 240', x, y + 30);
	}

	function drawMonitorWedge(x, baseY) {
		drawFloorShadow(x, baseY, 42);
		ctx.save();
		ctx.translate(x - 38, baseY - 32);

		// wigvormige kast
		let g = ctx.createLinearGradient(0, 0, 76, 32);
		g.addColorStop(0, '#273349');
		g.addColorStop(1, '#070b14');
		ctx.fillStyle = g;
		ctx.beginPath();
		ctx.moveTo(0, 32); ctx.lineTo(76, 32); ctx.lineTo(76, 12); ctx.lineTo(0, 0);
		ctx.closePath(); ctx.fill();
		ctx.strokeStyle = '#000'; ctx.lineWidth = 1; ctx.stroke();

		// drivers op het schuine vlak, met rooster eroverheen
		ctx.save();
		ctx.beginPath();
		ctx.moveTo(2, 30); ctx.lineTo(74, 30); ctx.lineTo(74, 13); ctx.lineTo(2, 2);
		ctx.closePath(); ctx.clip();
		ctx.fillStyle = '#04060b';
		ctx.fillRect(0, 0, 76, 32);
		drawWoofer(48, 22, 12);
		drawTweeter(24, 12, 6);
		ctx.drawImage(grilleDots(74, 30), 1, 1);
		ctx.restore();

		// afgeronde rubberen zijwang met handgreepuitsparing (dB Technologies, foto)
		ctx.fillStyle = '#10141c';
		ctx.beginPath();
		ctx.moveTo(70, 32); ctx.lineTo(78, 32); ctx.quadraticCurveTo(80, 18, 76, 11); ctx.lineTo(70, 11);
		ctx.closePath(); ctx.fill();
		ctx.fillStyle = '#020306';
		ctx.beginPath(); ctx.roundRect(72.5, 17, 3, 9, [1.5]); ctx.fill();
		// blauw dB-logo linksonder op het rooster
		ctx.fillStyle = '#2563eb';
		ctx.beginPath(); ctx.roundRect(14, 19, 9, 8, [1]); ctx.fill();
		ctx.fillStyle = '#ffffff';
		ctx.font = 'bold 5px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('dB', 18.5, 25);

		ctx.restore();
		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('Monitor', x, baseY + 18);
	}

	// ID 12: Laser (Laserworld DS-3000RGB MK5)
	// ID 12: Laser (Laserworld DS-3000RGB MK5)
	function drawLaser(x, baseY, height) {
		height = height || 280;
		const topY = baseY - height;

		drawFloorShadow(x, baseY, 30);
		drawTripod(x, baseY, baseY - 40, 28);
		drawPole(x, topY + 6, baseY - 40, 3.5);

		// Laserworld DS-3000RGB MK5 (foto): brede U-beugel over de kast met
		// stelhendel, mat-zwarte kast met korrelstructuur, gele waarschuwings-
		// stickers, uitgangsvenster, witte sierlijn en koelribben rechts
		ctx.strokeStyle = '#0b0e14';
		ctx.lineWidth = 3.5;
		ctx.lineJoin = 'round';
		ctx.beginPath();
		ctx.moveTo(x - 20, topY - 4); ctx.lineTo(x - 20, topY - 22);
		ctx.lineTo(x + 26, topY - 22); ctx.lineTo(x + 26, topY + 2);
		ctx.stroke();
		ctx.fillStyle = '#2a303b';
		[x - 8, x + 3, x + 14].forEach(hx => { ctx.beginPath(); ctx.arc(hx, topY - 22, 1.1, 0, Math.PI * 2); ctx.fill(); });
		// stelhendel aan de beugel
		ctx.strokeStyle = '#0b0e14'; ctx.lineWidth = 2.2;
		ctx.beginPath(); ctx.moveTo(x + 26, topY + 2); ctx.lineTo(x + 33, topY - 6); ctx.stroke();
		ctx.fillStyle = '#9aa3b2';
		ctx.beginPath(); ctx.arc(x + 26, topY + 2, 1.8, 0, Math.PI * 2); ctx.fill();

		const lg = ctx.createLinearGradient(0, topY - 12, 0, topY + 12);
		lg.addColorStop(0, '#20252e');
		lg.addColorStop(1, '#0a0c11');
		ctx.fillStyle = lg;
		ctx.beginPath(); ctx.roundRect(x - 24, topY - 12, 48, 24, [2]); ctx.fill();
		ctx.strokeStyle = '#000'; ctx.lineWidth = 1;
		ctx.stroke();
		// bovenvlak (lichte perspectief-rand)
		ctx.fillStyle = '#2b313c';
		ctx.fillRect(x - 24, topY - 12, 48, 2.5);
		// koelribben rechtsonder
		ctx.strokeStyle = 'rgba(0,0,0,0.85)';
		ctx.lineWidth = 0.8;
		for (let fx = x + 15; fx <= x + 22; fx += 1.6) {
			ctx.beginPath(); ctx.moveTo(fx, topY + 2); ctx.lineTo(fx, topY + 10); ctx.stroke();
		}
		// witte sierlijn
		ctx.fillStyle = 'rgba(226, 232, 240, 0.8)';
		ctx.fillRect(x - 23, topY + 3, 37, 0.8);
		// gele waarschuwingsstickers
		ctx.fillStyle = '#f59e0b';
		ctx.fillRect(x - 21, topY - 5, 7, 4);
		ctx.beginPath(); ctx.moveTo(x - 3, topY + 10); ctx.lineTo(x + 1, topY + 4.5); ctx.lineTo(x + 5, topY + 10); ctx.closePath(); ctx.fill();
		ctx.fillStyle = 'rgba(203, 213, 225, 0.85)';
		ctx.font = 'bold 4px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('LASERWORLD', x + 2, topY + 15.5);

		// uitgangsvenster met galvo-spiegels en gloeiende apertuur
		ctx.fillStyle = '#02040a';
		ctx.fillRect(x - 5, topY - 8, 10, 9);
		ctx.strokeStyle = '#2b3240'; ctx.lineWidth = 0.8;
		ctx.strokeRect(x - 5, topY - 8, 10, 9);
		const apHue = (time * 80) % 360;
		ctx.fillStyle = `hsl(${apHue}, 100%, 60%)`;
		ctx.shadowColor = ctx.fillStyle; ctx.shadowBlur = 8;
		ctx.beginPath(); ctx.arc(x, topY - 3.5, 1.6, 0, Math.PI * 2); ctx.fill();
		ctx.shadowBlur = 0;

		// RGB-waaier van stralen
		ctx.save();
		ctx.globalCompositeOperation = 'screen';
		for (let i = -3; i <= 3; i++) {
			const angle = i * 0.35 + Math.sin(time * 3.5 + i) * 0.25;
			ctx.beginPath();
			ctx.moveTo(x, topY - 3.5);
			ctx.lineTo(x + Math.sin(angle) * 240, topY - 3.5 - Math.cos(angle) * 240);
			ctx.strokeStyle = `hsla(${(i * 120 + time * 80) % 360}, 100%, 55%, 0.8)`;
			ctx.lineWidth = 2;
			ctx.stroke();
		}
		ctx.restore();

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('DS-3000RGB', x, baseY + 18);
	}

	// ID 10: Par light als VLOERLICHT (uplight) — staat op de grond, niet op een
	// statief. Wordt iets achter de LED-bars getekend (zie parFloorLightPositions).
	// ID 10: Par light als VLOERLICHT (uplight) — staat op de grond, niet op een
	// statief. Wordt iets achter de LED-bars getekend (zie parFloorLightPositions).
	function drawParFloorLight(x, baseY) {
		const y = baseY + 18; // can staat op de grond, net achter de LED-bars (baseY + 32)
		const hue = (time * 35 + x) % 360;

		drawFloorShadow(x, baseY + 2, 26);
		drawLightPool(x, baseY + 4, 52, hue, 0.28);

		// grondplaat
		ctx.fillStyle = '#131b2a';
		ctx.beginPath(); ctx.ellipse(x, y + 4, 13, 4, 0, 0, Math.PI * 2); ctx.fill();

		// juk (beugel) aan beide kanten van de can
		ctx.strokeStyle = '#3d4a5f';
		ctx.lineWidth = 3;
		ctx.lineCap = 'round';
		ctx.beginPath(); ctx.moveTo(x - 11, y + 4); ctx.lineTo(x - 11, y - 12); ctx.stroke();
		ctx.beginPath(); ctx.moveTo(x + 11, y + 4); ctx.lineTo(x + 11, y - 12); ctx.stroke();

		// behuizing (Varytec Event Par IP65, foto): gegoten zwarte trommel met
		// diepe koelribben rondom, iets breder dan hoog
		let g = ctx.createLinearGradient(x - 10, 0, x + 10, 0);
		g.addColorStop(0, '#07090d');
		g.addColorStop(0.5, '#2c3340');
		g.addColorStop(1, '#07090d');
		ctx.fillStyle = g;
		ctx.beginPath(); ctx.roundRect(x - 10, y - 12, 20, 16, [3]); ctx.fill();
		ctx.strokeStyle = '#000'; ctx.lineWidth = 1; ctx.stroke();
		// koelribben (verticaal, zoals de gegoten vinnen op de foto)
		ctx.strokeStyle = 'rgba(0,0,0,0.75)';
		ctx.lineWidth = 1;
		for (let fx = x - 8; fx <= x + 8; fx += 2.4) {
			ctx.beginPath(); ctx.moveTo(fx, y - 10); ctx.lineTo(fx, y + 3); ctx.stroke();
		}
		// geribbelde stelknoppen van de juk
		ctx.fillStyle = '#11151d';
		ctx.beginPath(); ctx.roundRect(x - 14, y - 11, 4.5, 7, [1.5]); ctx.fill();
		ctx.beginPath(); ctx.roundRect(x + 9.5, y - 11, 4.5, 7, [1.5]); ctx.fill();
		ctx.strokeStyle = 'rgba(255,255,255,0.12)'; ctx.lineWidth = 0.6;
		for (let ky = y - 10; ky < y - 4; ky += 1.5) {
			ctx.beginPath(); ctx.moveTo(x - 13.5, ky); ctx.lineTo(x - 10, ky); ctx.stroke();
			ctx.beginPath(); ctx.moveTo(x + 10, ky); ctx.lineTo(x + 13.5, ky); ctx.stroke();
		}

		// frontring met schroeven + 14 LED's (in perspectief van bovenaf)
		ctx.fillStyle = '#0b0e14';
		ctx.beginPath(); ctx.ellipse(x, y - 12, 10.5, 4.6, 0, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = '#4b5563';
		for (let i = 0; i < 8; i++) {
			const a = i / 8 * Math.PI * 2;
			ctx.beginPath(); ctx.arc(x + Math.cos(a) * 9.6, y - 12 + Math.sin(a) * 4.1, 0.5, 0, Math.PI * 2); ctx.fill();
		}
		const color = `hsla(${hue}, 100%, 55%, 0.95)`;
		ctx.fillStyle = `hsla(${hue}, 100%, 25%, 0.9)`;
		ctx.beginPath(); ctx.ellipse(x, y - 12, 8, 3.4, 0, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = color;
		ctx.shadowColor = color; ctx.shadowBlur = 14;
		[[-5, -1.4], [-1.7, -1.6], [1.7, -1.6], [5, -1.4],
		 [-6.4, 0], [-3.2, 0], [0, 0], [3.2, 0], [6.4, 0],
		 [-5, 1.4], [-1.7, 1.6], [1.7, 1.6], [5, 1.4], [0, -2.6]].forEach(([lx, ly]) => {
			ctx.beginPath(); ctx.ellipse(x + lx, y - 12 + ly, 1.25, 0.65, 0, 0, Math.PI * 2); ctx.fill();
		});
		ctx.shadowBlur = 0;

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('Event Par IP65', x, y + 18);
	}

	// ID 11: Pin pointer (BeamZ PS10W)
	// ID 11: Pin pointer (BeamZ PS10W)
	function drawPinPointer(x, baseY, height) {
		height = height || 200;
		const topY = baseY - height;

		drawFloorShadow(x, baseY, 18);
		drawTripod(x, baseY, baseY - 36, 22);
		drawPole(x, topY, baseY - 36, 2.5);

		// armatuur: kleine kast met lens bovenaan
		ctx.fillStyle = '#1e293b';
		ctx.beginPath(); ctx.roundRect(x - 10, topY - 12, 20, 18, [3]); ctx.fill();
		ctx.strokeStyle = '#05070d'; ctx.lineWidth = 1; ctx.stroke();
		ctx.fillStyle = '#02040a';
		ctx.fillRect(x - 7, topY - 16, 14, 5);
		// lens met metalen ring
		ctx.strokeStyle = '#8b98ab';
		ctx.lineWidth = 1.6;
		ctx.beginPath(); ctx.arc(x, topY - 12, 5, 0, Math.PI * 2); ctx.stroke();
		ctx.fillStyle = 'rgba(255,255,255,0.95)';
		ctx.shadowColor = '#ffffff'; ctx.shadowBlur = 12;
		ctx.beginPath(); ctx.arc(x, topY - 12, 4, 0, Math.PI * 2); ctx.fill();
		ctx.shadowBlur = 0;

		// smalle witte bundel omhoog
		ctx.save();
		ctx.globalCompositeOperation = 'screen';
		const beamGrad = ctx.createLinearGradient(x, topY - 16, x, topY - 220);
		beamGrad.addColorStop(0, 'rgba(255, 255, 255, 0.95)');
		beamGrad.addColorStop(1, 'rgba(255, 255, 255, 0)');
		ctx.fillStyle = beamGrad;
		ctx.beginPath();
		ctx.moveTo(x - 1, topY - 16);
		ctx.lineTo(x + 1, topY - 16);
		ctx.lineTo(x + 7, topY - 220);
		ctx.lineTo(x - 7, topY - 220);
		ctx.fill();
		ctx.restore();

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('BeamZ PS10W', x, baseY + 18);
	}

	// ID 13: Microfoon op statief
	// ID 13: Microfoon op boom-statief
	function drawMicrophone(x, baseY, height) {
		height = height || 165;
		const topY = baseY - height;

		// ronde voet
		ctx.fillStyle = '#0f172a';
		ctx.beginPath(); ctx.ellipse(x, baseY - 1, 20, 5, 0, 0, Math.PI * 2); ctx.fill();
		ctx.strokeStyle = '#334155'; ctx.lineWidth = 1; ctx.stroke();

		// statiefpaal
		drawPole(x, topY + 14, baseY - 3, 2.5);

		// zwenkarm (boom) schuin omhoog naar links
		ctx.strokeStyle = '#9aa7bd'; ctx.lineWidth = 3; ctx.lineCap = 'round';
		ctx.beginPath(); ctx.moveTo(x, topY + 14); ctx.lineTo(x - 26, topY - 10); ctx.stroke();

		// klem + handmicrofoon aan het einde van de boom
		ctx.save();
		ctx.translate(x - 26, topY - 10);
		ctx.rotate(-0.5);
		ctx.fillStyle = '#1e293b';
		ctx.beginPath(); ctx.roundRect(-4, -6, 8, 12, [2]); ctx.fill();
		// mat-zwarte handzender (Sennheiser EW-DX 835-S, foto) met antennekapje
		// onderaan en een blauw backlit display in de body
		const bodyG = ctx.createLinearGradient(-4.5, 0, 4.5, 0);
		bodyG.addColorStop(0, '#05070b');
		bodyG.addColorStop(0.45, '#2a303b');
		bodyG.addColorStop(1, '#05070b');
		ctx.fillStyle = bodyG;
		ctx.beginPath(); ctx.roundRect(-4.5, -24, 9, 24, [2.5]); ctx.fill();
		ctx.fillStyle = '#11151c';
		ctx.beginPath(); ctx.roundRect(-3, 0, 6, 4, [1]); ctx.fill();
		ctx.fillStyle = '#3b82f6';
		ctx.shadowColor = '#60a5fa'; ctx.shadowBlur = 4;
		ctx.fillRect(-2.6, -19, 5.2, 5);
		ctx.shadowBlur = 0;
		ctx.fillStyle = '#dbeafe';
		ctx.fillRect(-1.8, -17.6, 3, 0.8);
		// smalle zilveren ring met merknaam tussen body en grille
		ctx.fillStyle = '#9aa3b2';
		ctx.fillRect(-5, -26.5, 10, 2.5);
		// zwarte metalen grille (bol, fijn gaas zoals op de foto)
		const gg = ctx.createRadialGradient(-2.5, -33, 0.5, 0, -31, 7.5);
		gg.addColorStop(0, '#4b5563');
		gg.addColorStop(0.6, '#1a1f28');
		gg.addColorStop(1, '#05070b');
		ctx.fillStyle = gg;
		ctx.beginPath(); ctx.arc(0, -31, 7, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = gg;
		ctx.fillRect(-6.2, -31, 12.4, 4.5);
		ctx.strokeStyle = 'rgba(0,0,0,0.6)'; ctx.lineWidth = 0.5;
		for (let i = -2; i <= 2; i++) {
			ctx.beginPath(); ctx.moveTo(-6, -31 + i * 2); ctx.lineTo(6, -31 + i * 2); ctx.stroke();
			ctx.beginPath(); ctx.moveTo(i * 2.4, -37.5); ctx.lineTo(i * 2.4, -26.5); ctx.stroke();
		}
		ctx.restore();

		// kabel van de mic naar beneden
		ctx.strokeStyle = 'rgba(15, 23, 42, 0.9)';
		ctx.lineWidth = 1.6;
		ctx.beginPath();
		ctx.moveTo(x - 26, topY - 6);
		ctx.quadraticCurveTo(x - 40, baseY - 8, x - 8, baseY - 2);
		ctx.stroke();

		ctx.fillStyle = '#94a3b8'; ctx.font = '10px Arial'; ctx.textAlign = 'center';
		ctx.fillText('Sennheiser EW-DX', x, baseY + 18);
	}

	// ID 2: Verticale rookmachine (DJ Power DF-V6C) - staat naast DJ & is klikbaar
	// ID 2: Verticale rookmachine (DJ Power DF-V6C) - staat naast DJ & is klikbaar
	function drawVerticalSmoke(x, y, dir, machineId) {
		const w = 46, h = 36;
		const topY = y - h;

		clickableMachines.push({ id: machineId, type: 'smoke_vertical', x: x, y: y, w: w, h: h, dir: dir });

		if (machineBursts[machineId] > 0) {
			machineBursts[machineId] = Math.max(0, machineBursts[machineId] - 0.012);
		}
		const burst = machineBursts[machineId] || 0;

		drawFloorShadow(x, y + 2, 28);

		// pootjes
		ctx.fillStyle = '#02040a';
		ctx.fillRect(x - w / 2 + 4, y - 3, 8, 4);
		ctx.fillRect(x + w / 2 - 12, y - 3, 8, 4);

		// behuizing met sheen
		let bodyGrad = ctx.createLinearGradient(x - w / 2, topY, x + w / 2, topY);
		bodyGrad.addColorStop(0, '#07090d');
		bodyGrad.addColorStop(0.5, '#2a303b'); // mat zwart staal zoals op de productfoto
		bodyGrad.addColorStop(1, '#07090d');
		ctx.fillStyle = bodyGrad;
		ctx.beginPath();
		ctx.roundRect(x - w / 2, topY, w, h - 3, [5]);
		ctx.fill();
		ctx.strokeStyle = burst > 0 ? '#3b82f6' : '#475569';
		ctx.lineWidth = burst > 0 ? 1.8 : 1;
		ctx.stroke();

		// witte, doorschijnende vloeistoftank bovenop met zwarte klemband
		// (DJ Power DF-V6C, foto) — staat aan de achterkant, rechts van het mondstuk
		const tankX = x + 8;
		const tankG = ctx.createLinearGradient(tankX, topY - 9, tankX + 14, topY);
		tankG.addColorStop(0, '#f1f5f9');
		tankG.addColorStop(1, '#a8b3c2');
		ctx.fillStyle = tankG;
		ctx.beginPath(); ctx.roundRect(tankX, topY - 9, 14, 10, [3, 3, 0, 0]); ctx.fill();
		ctx.fillStyle = 'rgba(56, 189, 248, 0.25)';
		ctx.fillRect(tankX + 1, topY - 4, 12, 4.5);
		ctx.fillStyle = '#0b0e14';
		ctx.fillRect(tankX + 5, topY - 10, 5, 11);
		ctx.beginPath(); ctx.arc(tankX + 3, topY - 9, 2.4, 0, Math.PI * 2); ctx.fill();

		// ventilatiesleuven (rechterkant)
		ctx.strokeStyle = 'rgba(2, 4, 10, 0.8)';
		ctx.lineWidth = 1.4;
		for (let ry = topY + 9; ry <= topY + h - 10; ry += 4) {
			ctx.beginPath(); ctx.moveTo(x + 8, ry); ctx.lineTo(x + w / 2 - 4, ry); ctx.stroke();
		}

		// frontpaneel: rode 7-segment display "88.8", rode spuitknop en
		// verlichte rode aan/uit-schakelaar
		ctx.fillStyle = '#02040a';
		ctx.fillRect(x - w / 2 + 4, topY + 7, 26, 16);
		ctx.fillStyle = '#ef4444';
		ctx.shadowColor = '#ef4444'; ctx.shadowBlur = 5;
		ctx.font = 'bold 5px monospace';
		ctx.textAlign = 'left';
		ctx.fillText(burst > 0 ? 'ON' : '88.8', x - w / 2 + 6, topY + 13);
		ctx.beginPath(); ctx.arc(x - w / 2 + 8, topY + 18.5, 2.2, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = burst > 0 ? '#fb923c' : '#dc2626';
		ctx.fillRect(x - w / 2 + 22, topY + 15, 5, 6);
		ctx.shadowBlur = 0;
		ctx.fillStyle = 'rgba(226, 232, 240, 0.7)';
		ctx.font = 'bold 3.6px Arial';
		ctx.fillText('DF-V6C', x - w / 2 + 12, topY + 20);

		// rond mondstuk in een zwarte kraag bovenop met gekleurde gloed
		const jetHue = (time * 55 + x) % 360;
		const jetColor = `hsla(${jetHue}, 95%, 60%, 0.95)`;
		ctx.fillStyle = '#11151d';
		ctx.beginPath();
		ctx.moveTo(x - 8, topY + 1); ctx.lineTo(x - 6, topY - 5);
		ctx.lineTo(x + 6, topY - 5); ctx.lineTo(x + 8, topY + 1);
		ctx.closePath(); ctx.fill();
		ctx.strokeStyle = '#2b3240'; ctx.lineWidth = 0.8; ctx.stroke();
		ctx.fillStyle = jetColor;
		ctx.shadowColor = jetColor;
		ctx.shadowBlur = burst > 0 ? 16 : 8;
		ctx.fillRect(x - 6, topY - 6, 12, 2.5);
		ctx.shadowBlur = 0;

		const autoCycle = (time * 0.4 + x * 0.01) % 1;
		const activeIntensity = burst > 0 ? burst : (autoCycle < 0.45 ? (1 - autoCycle / 0.45) * 0.55 : 0);

		if (activeIntensity > 0.02) {
			const plumeH = burst > 0 ? 200 * (0.4 + 0.6 * burst) : 110;
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			let plumeGrad = ctx.createLinearGradient(x, topY - 6, x, topY - 6 - plumeH);
			plumeGrad.addColorStop(0, `hsla(${jetHue}, 95%, 65%, ${activeIntensity})`);
			plumeGrad.addColorStop(0.35, `rgba(241, 245, 249, ${activeIntensity * 0.85})`);
			plumeGrad.addColorStop(1, 'rgba(241, 245, 249, 0)');
			ctx.fillStyle = plumeGrad;

			const spread = burst > 0 ? 44 : 24;
			ctx.beginPath();
			ctx.moveTo(x - 6, topY - 6);
			ctx.lineTo(x + 6, topY - 6);
			ctx.lineTo(x + spread, topY - 6 - plumeH);
			ctx.lineTo(x - spread, topY - 6 - plumeH);
			ctx.closePath();
			ctx.fill();
			ctx.restore();
		}

		ctx.fillStyle = '#94a3b8';
		ctx.font = '9px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('DF-V6C rook (klik)', x, y + 12);
	}

	// ID 3: Hazer (Stairville flightcase) - staat links & geeft dunne nevel
	// ID 3: Hazer (Stairville flightcase) - staat links & geeft dunne nevel
	function drawHazer(x, y, dir, machineId) {
		const w = 56, h = 34;
		const topY = y - h;

		clickableMachines.push({ id: machineId, type: 'hazer', x: x, y: y, w: w, h: h, dir: dir });

		if (machineBursts[machineId] > 0) {
			machineBursts[machineId] = Math.max(0, machineBursts[machineId] - 0.012);
		}
		const burst = machineBursts[machineId] || 0;

		drawFloorShadow(x, y + 2, 32);

		// Stairville HZ-1500 (foto): zwarte flightcase met aluminium randprofielen,
		// verchroomde bolhoeken, open frontpaneel met uitblaasopening, blauw
		// LCD-bedienpaneel en doorschijnende vloeistoftank
		ctx.fillStyle = '#121418';
		ctx.beginPath();
		ctx.roundRect(x - w / 2, topY, w, h, [2]);
		ctx.fill();
		// aluminium randprofielen
		const alu = ctx.createLinearGradient(0, topY, 0, topY + 4);
		alu.addColorStop(0, '#e2e8f0');
		alu.addColorStop(1, '#7c8698');
		ctx.fillStyle = alu;
		ctx.fillRect(x - w / 2, topY, w, 3.5);
		ctx.fillRect(x - w / 2, y - 3.5, w, 3.5);
		ctx.fillRect(x - w / 2, topY, 3, h);
		ctx.fillRect(x + w / 2 - 3, topY, 3, h);
		ctx.strokeStyle = burst > 0 ? '#1D4ED8' : 'rgba(0,0,0,0.6)';
		ctx.lineWidth = burst > 0 ? 1.6 : 0.8;
		ctx.strokeRect(x - w / 2, topY, w, h);
		// verchroomde bolhoeken
		[[x - w / 2, topY], [x + w / 2, topY], [x - w / 2, y], [x + w / 2, y]].forEach(([cx0, cy0]) => {
			const bg = ctx.createRadialGradient(cx0 - 1, cy0 - 1, 0.3, cx0, cy0, 3.4);
			bg.addColorStop(0, '#ffffff');
			bg.addColorStop(1, '#6b7280');
			ctx.fillStyle = bg;
			ctx.beginPath(); ctx.arc(cx0, cy0, 3.2, 0, Math.PI * 2); ctx.fill();
		});

		// zwart frontpaneel
		ctx.fillStyle = '#05070b';
		ctx.fillRect(x - w / 2 + 4, topY + 5, w - 8, h - 10);

		// uitblaasopening (in de richting van de nevel) met wit omrand venster
		const outX = dir > 0 ? x + 12 : x - 24;
		ctx.fillStyle = '#000';
		ctx.fillRect(outX, topY + 8, 12, 15);
		ctx.strokeStyle = '#e5e7eb'; ctx.lineWidth = 0.9;
		ctx.strokeRect(outX, topY + 8, 12, 15);
		ctx.fillStyle = '#1a1d24';
		ctx.beginPath();
		ctx.moveTo(outX + 2, topY + 21); ctx.lineTo(outX + 10, topY + 12); ctx.lineTo(outX + 10, topY + 21);
		ctx.closePath(); ctx.fill();

		// blauw LCD-bedienpaneel met knoppen in het midden
		ctx.fillStyle = '#1e40af';
		ctx.shadowColor = '#3b82f6'; ctx.shadowBlur = burst > 0 ? 8 : 4;
		ctx.fillRect(x - 6, topY + 8, 12, 5);
		ctx.shadowBlur = 0;
		ctx.fillStyle = '#bfdbfe';
		ctx.fillRect(x - 5, topY + 9.5, 7, 0.9);
		ctx.fillStyle = '#d1d5db';
		for (let bi = 0; bi < 3; bi++) {
			ctx.fillRect(x - 5.5 + bi * 4, topY + 15, 3, 2.5);
			ctx.fillRect(x - 5.5 + bi * 4, topY + 18.5, 3, 2.5);
		}

		// doorschijnende vloeistoftank met slangetje (tegenover de uitblaas)
		const tankX = dir > 0 ? x - 22 : x + 12;
		ctx.fillStyle = 'rgba(226, 232, 240, 0.85)';
		ctx.beginPath(); ctx.roundRect(tankX, topY + 8, 10, 15, [2]); ctx.fill();
		ctx.fillStyle = 'rgba(56, 189, 248, 0.35)';
		ctx.fillRect(tankX + 1, topY + 14, 8, 8);
		ctx.strokeStyle = 'rgba(226, 232, 240, 0.7)'; ctx.lineWidth = 0.8;
		ctx.beginPath();
		ctx.moveTo(tankX + 5, topY + 23);
		ctx.quadraticCurveTo(tankX + 5, y - 3, x, y - 5);
		ctx.stroke();

		// status-LED
		ctx.fillStyle = burst > 0 ? '#1D4ED8' : '#22d3ee';
		ctx.beginPath();
		ctx.arc(x + 6, topY + 10.5, 1.2, 0, Math.PI * 2);
		ctx.fill();

		// Fijne, dunne nevelsluier die lang blijft hangen over het podium
		const hazeAlpha = burst > 0 ? 0.28 * burst : 0.09;
		const reach = burst > 0 ? 280 : 180;
		const centerMistX = x + dir * (reach * 0.65);
		const centerMistY = topY + 4;

		ctx.save();
		ctx.globalCompositeOperation = 'screen';
		let mistGrad = ctx.createRadialGradient(
			x + dir * 22, topY + 12, 2,
			centerMistX, centerMistY, reach * 1.35
		);
		mistGrad.addColorStop(0, `rgba(226, 232, 240, ${hazeAlpha})`);
		mistGrad.addColorStop(0.5, `rgba(186, 230, 253, ${hazeAlpha * 0.45})`);
		mistGrad.addColorStop(1, 'rgba(148, 163, 184, 0)');

		ctx.fillStyle = mistGrad;
		ctx.beginPath();
		ctx.ellipse(
			centerMistX,
			centerMistY,
			reach,                  // horizontale breedte van de nevel
			burst > 0 ? 48 : 26,    // verticale dikte (laag = dunne sluier)
			dir * -0.08,            // lichte stijging de zaal in
			0,
			Math.PI * 2
		);
		ctx.fill();
		ctx.restore();

		ctx.fillStyle = '#94a3b8';
		ctx.font = '9px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('HZ-1500 hazer (klik)', x, y + 12);
	}

	// Low fogger: dikke, lage rook die tegen de grond blijft hangen (lang durée)
	function drawLowFogger(x, y, dir, machineId) {
		const w = 58, h = 30;
		const topY = y - h;

		clickableMachines.push({ id: machineId, type: 'low_fogger', x: x, y: y, w: w, h: h, dir: dir });

		if (machineBursts[machineId] > 0) {
			machineBursts[machineId] = Math.max(0, machineBursts[machineId] - 0.008);
		}
		const burst = machineBursts[machineId] || 0;

		drawFloorShadow(x, y + 2, 34);

		// Eurolite WLF-2500 (foto): zwarte flightcase op zwenkwieltjes met
		// honingraatstructuur, vlinderslotjes, handgreep, ventilatierooster en
		// een bedienpaneel + vloeistoftank op het deksel
		const caseBottom = y - 5;
		const caseTop = topY - 2;
		// zwenkwieltjes
		ctx.fillStyle = '#4b5563';
		[x - w / 2 + 7, x + w / 2 - 7].forEach(wx => {
			ctx.fillRect(wx - 1.5, caseBottom, 3, 2);
			ctx.fillStyle = '#111827';
			ctx.beginPath(); ctx.arc(wx, y - 1.5, 3, 0, Math.PI * 2); ctx.fill();
			ctx.fillStyle = '#9ca3af';
			ctx.beginPath(); ctx.arc(wx, y - 1.5, 1, 0, Math.PI * 2); ctx.fill();
			ctx.fillStyle = '#4b5563';
		});
		// kast
		let bodyGrad = ctx.createLinearGradient(x - w / 2, caseTop, x + w / 2, caseBottom);
		bodyGrad.addColorStop(0, '#20242d');
		bodyGrad.addColorStop(1, '#07090d');
		ctx.fillStyle = bodyGrad;
		ctx.beginPath();
		ctx.roundRect(x - w / 2, caseTop, w, caseBottom - caseTop, [2]);
		ctx.fill();
		ctx.strokeStyle = burst > 0 ? '#38bdf8' : '#000';
		ctx.lineWidth = burst > 0 ? 1.8 : 1;
		ctx.stroke();
		// honingraatstructuur (subtiel)
		ctx.strokeStyle = 'rgba(255,255,255,0.035)';
		ctx.lineWidth = 0.6;
		for (let hy = caseTop + 7; hy < caseBottom - 2; hy += 3) {
			for (let hx = x - w / 2 + 3 + (Math.floor((hy - caseTop) / 3) % 2 ? 1.5 : 0); hx < x + w / 2 - 2; hx += 3) {
				hexPath(hx, hy, 1.2); ctx.stroke();
			}
		}
		// deksel met bedienpaneel en tank
		ctx.fillStyle = '#0b0d12';
		ctx.fillRect(x - w / 2, caseTop, w, 5);
		ctx.fillStyle = 'rgba(226, 232, 240, 0.8)';
		ctx.fillRect(x - w / 2 + 5, caseTop - 4, 8, 5);
		ctx.fillStyle = '#1d4ed8';
		ctx.fillRect(x - w / 2 + 15, caseTop - 2.5, 6, 3);
		ctx.fillStyle = '#dc2626';
		ctx.fillRect(x - w / 2 + 23, caseTop - 2.5, 3, 3);
		ctx.fillStyle = '#1a1e26';
		ctx.fillRect(x + 2, caseTop - 3, 18, 4);
		// vlinderslotjes + handgreep + ventilatierooster
		ctx.fillStyle = '#2b3038';
		ctx.fillRect(x - w / 2 + 6, caseTop + 5, 4, 4);
		ctx.fillRect(x + w / 2 - 10, caseTop + 5, 4, 4);
		ctx.strokeStyle = '#3b414c'; ctx.lineWidth = 1.4;
		ctx.strokeRect(x - 5, caseTop + 11, 10, 4);
		ctx.strokeStyle = 'rgba(0,0,0,0.85)'; ctx.lineWidth = 0.8;
		for (let vy = caseTop + 11; vy < caseBottom - 3; vy += 2) {
			ctx.beginPath(); ctx.moveTo(x - w / 2 + 4, vy); ctx.lineTo(x - w / 2 + 11, vy); ctx.stroke();
		}
		ctx.fillStyle = 'rgba(226, 232, 240, 0.75)';
		ctx.font = 'bold 4px Arial';
		ctx.textAlign = 'left';
		ctx.fillText('WLF-2500', x - 8, caseBottom - 4);

		// geribbelde slang naar de wigvormige uitlaat op de vloer
		const hoseStartX = x + dir * (w / 2);
		const wedgeX = x + dir * (w / 2 + 30);
		ctx.strokeStyle = '#0d1016';
		ctx.lineWidth = 6;
		ctx.lineCap = 'round';
		ctx.beginPath();
		ctx.moveTo(hoseStartX, caseTop + 14);
		ctx.bezierCurveTo(hoseStartX + dir * 14, caseTop + 10, wedgeX - dir * 16, y - 2, wedgeX - dir * 6, y - 7);
		ctx.stroke();
		ctx.strokeStyle = 'rgba(255,255,255,0.08)';
		ctx.lineWidth = 6;
		ctx.setLineDash([1, 2]);
		ctx.stroke();
		ctx.setLineDash([]);
		// wig-uitlaat (lage schuine kap met handgreepje)
		ctx.fillStyle = '#0b0d12';
		ctx.beginPath();
		ctx.moveTo(wedgeX - dir * 8, y - 12);
		ctx.lineTo(wedgeX + dir * 2, y - 12);
		ctx.lineTo(wedgeX + dir * 12, y);
		ctx.lineTo(wedgeX - dir * 8, y);
		ctx.closePath(); ctx.fill();
		ctx.strokeStyle = '#2b3038'; ctx.lineWidth = 0.8; ctx.stroke();
		ctx.strokeStyle = '#1f242c'; ctx.lineWidth = 1.2;
		ctx.beginPath(); ctx.moveTo(wedgeX - dir * 5, y - 12); ctx.lineTo(wedgeX - dir * 5, y - 15);
		ctx.lineTo(wedgeX, y - 15); ctx.lineTo(wedgeX, y - 12); ctx.stroke();

		// status-LED
		ctx.fillStyle = burst > 0 ? '#38bdf8' : '#22c55e';
		ctx.shadowColor = ctx.fillStyle; ctx.shadowBlur = 5;
		ctx.fillRect(x + w / 2 - 9, caseTop - 2, 3, 2);
		ctx.shadowBlur = 0;

		// Dikke, lage rooklaag tegen de grond (lang hangend), vanuit de wig
		const fogAlpha = burst > 0 ? 0.30 * burst : 0.14;
		const fogReach = burst > 0 ? 160 : 100;
		ctx.save();
		ctx.globalCompositeOperation = 'screen';
		let fogGrad = ctx.createRadialGradient(
			wedgeX + dir * 10, y - 4, 2,
			wedgeX + dir * (fogReach * 0.5), y - 2, fogReach
		);
		fogGrad.addColorStop(0, `rgba(203, 213, 225, ${fogAlpha})`);
		fogGrad.addColorStop(0.5, `rgba(148, 163, 184, ${fogAlpha * 0.6})`);
		fogGrad.addColorStop(1, 'rgba(100, 116, 139, 0)');
		ctx.fillStyle = fogGrad;
		ctx.beginPath();
		ctx.ellipse(
			wedgeX + dir * (fogReach * 0.5), y - 2,
			fogReach, 18, 0, 0, Math.PI * 2
		);
		ctx.fill();
		ctx.restore();

		ctx.fillStyle = '#94a3b8';
		ctx.font = '9px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('WLF-2500 fogger (klik)', x, y + 12);
	}

	// Horizontale rookmachine: schiet een horizontale rookstraal weg (medium duur)
	function drawSmokeHorizontal(x, y, dir, machineId) {
		const w = 56, h = 34;
		const topY = y - h;

		clickableMachines.push({ id: machineId, type: 'smoke_horizontal', x: x, y: y, w: w, h: h, dir: dir });

		if (machineBursts[machineId] > 0) {
			machineBursts[machineId] = Math.max(0, machineBursts[machineId] - 0.012);
		}
		const burst = machineBursts[machineId] || 0;

		drawFloorShadow(x, y + 2, 28);

		// pootjes
		ctx.fillStyle = '#02040a';
		ctx.fillRect(x - w / 2 + 4, y - 3, 8, 4);
		ctx.fillRect(x + w / 2 - 12, y - 3, 8, 4);

		// behuizing
		let bodyGrad = ctx.createLinearGradient(x - w / 2, topY, x + w / 2, topY);
		bodyGrad.addColorStop(0, '#07090d');
		bodyGrad.addColorStop(0.5, '#2a303b'); // mat zwart staal zoals op de productfoto
		bodyGrad.addColorStop(1, '#07090d');
		ctx.fillStyle = bodyGrad;
		ctx.beginPath();
		ctx.roundRect(x - w / 2, topY, w, h - 3, [5]);
		ctx.fill();
		ctx.strokeStyle = burst > 0 ? '#f59e0b' : '#000';
		ctx.lineWidth = burst > 0 ? 1.8 : 1;
		ctx.stroke();

		// Stairville AF-250 (foto): zilveren aluminium strip onderaan de zijkant,
		// geperforeerde koelsleuven bovenop, witte tank met zwarte handgreep en
		// een brede U-ophangbeugel met kartelknoppen
		const stripG = ctx.createLinearGradient(0, topY + h - 13, 0, topY + h - 4);
		stripG.addColorStop(0, '#d1d5db');
		stripG.addColorStop(1, '#6b7280');
		ctx.fillStyle = stripG;
		ctx.fillRect(x - w / 2 + 2, topY + h - 13, w - 4, 8);
		ctx.fillStyle = '#4b5563';
		ctx.beginPath(); ctx.arc(x - w / 2 + 6, topY + h - 9, 0.9, 0, Math.PI * 2); ctx.fill();
		ctx.beginPath(); ctx.arc(x + w / 2 - 6, topY + h - 9, 0.9, 0, Math.PI * 2); ctx.fill();
		// geperforeerde koelsleuven
		ctx.fillStyle = 'rgba(203, 213, 225, 0.35)';
		for (let si = 0; si < 4; si++) {
			ctx.fillRect(x - w / 2 + 6, topY + 5 + si * 3, 10, 1.5);
			ctx.fillRect(x + w / 2 - 16, topY + 5 + si * 3, 10, 1.5);
		}
		// witte tank + zwarte handgreep
		ctx.fillStyle = 'rgba(241, 245, 249, 0.9)';
		ctx.beginPath(); ctx.roundRect(x - 7, topY - 5, 14, 7, [2, 2, 0, 0]); ctx.fill();
		ctx.fillStyle = '#0b0e14';
		ctx.beginPath(); ctx.arc(x, topY - 6, 2.4, 0, Math.PI * 2); ctx.fill();
		ctx.strokeStyle = '#0b0e14'; ctx.lineWidth = 2.2;
		ctx.beginPath(); ctx.moveTo(x - 9, topY + 1); ctx.lineTo(x - 9, topY - 4); ctx.lineTo(x - 3, topY - 4); ctx.stroke();
		// U-ophangbeugel over de machine
		ctx.strokeStyle = '#11151c'; ctx.lineWidth = 2.6; ctx.lineJoin = 'round';
		ctx.beginPath();
		ctx.moveTo(x - w / 2 + 6, topY + 12); ctx.lineTo(x - w / 2 + 6, topY - 13);
		ctx.lineTo(x + w / 2 - 6, topY - 13); ctx.lineTo(x + w / 2 - 6, topY + 12);
		ctx.stroke();
		ctx.fillStyle = '#1f242c';
		ctx.beginPath(); ctx.arc(x - w / 2 + 6, topY + 12, 2.6, 0, Math.PI * 2); ctx.fill();
		ctx.beginPath(); ctx.arc(x + w / 2 - 6, topY + 12, 2.6, 0, Math.PI * 2); ctx.fill();
		// status-LED
		ctx.fillStyle = burst > 0 ? '#ef4444' : '#f59e0b';
		ctx.shadowColor = ctx.fillStyle; ctx.shadowBlur = 6;
		ctx.fillRect(x - 2, topY + 6, 4, 3);
		ctx.shadowBlur = 0;

		// mondstuk aan de zijkant: rond rooster met kruisvormige opening
		const nozzleX = x + dir * (w / 2);
		const jetHue = (time * 55 + x) % 360;
		const jetColor = `hsla(${jetHue}, 95%, 60%, 0.95)`;
		const ny = topY + h / 2 - 3;
		ctx.fillStyle = '#05070b';
		ctx.beginPath(); ctx.ellipse(nozzleX, ny, 3, 7, 0, 0, Math.PI * 2); ctx.fill();
		ctx.strokeStyle = '#4b5563'; ctx.lineWidth = 0.8; ctx.stroke();
		ctx.fillStyle = jetColor;
		ctx.shadowColor = jetColor;
		ctx.shadowBlur = burst > 0 ? 14 : 7;
		ctx.beginPath(); ctx.ellipse(nozzleX, ny, 1.4, 2, 0, 0, Math.PI * 2); ctx.fill();
		ctx.shadowBlur = 0;
		ctx.strokeStyle = 'rgba(75, 85, 99, 0.9)'; ctx.lineWidth = 0.6;
		ctx.beginPath();
		ctx.moveTo(nozzleX, ny - 6); ctx.lineTo(nozzleX, ny + 6);
		ctx.moveTo(nozzleX - 2.6, ny); ctx.lineTo(nozzleX + 2.6, ny);
		ctx.stroke();

		// Horizontale rookstraal (medium hoogte, medium duur)
		const autoCycle = (time * 0.4 + x * 0.01) % 1;
		const activeIntensity = burst > 0 ? burst : (autoCycle < 0.45 ? (1 - autoCycle / 0.45) * 0.55 : 0);

		if (activeIntensity > 0.02) {
			const plumeLen = burst > 0 ? 200 * (0.4 + 0.6 * burst) : 130;
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			let plumeGrad = ctx.createLinearGradient(x + dir * (w / 2), topY + h / 2, x + dir * (w / 2 + plumeLen), topY + h / 2);
			plumeGrad.addColorStop(0, `hsla(${jetHue}, 95%, 65%, ${activeIntensity})`);
			plumeGrad.addColorStop(0.5, `rgba(241, 245, 249, ${activeIntensity * 0.8})`);
			plumeGrad.addColorStop(1, 'rgba(241, 245, 249, 0)');
			ctx.fillStyle = plumeGrad;
			const spread = burst > 0 ? 30 : 18;
			ctx.beginPath();
			ctx.moveTo(x + dir * (w / 2), topY + h / 2 - 4);
			ctx.lineTo(x + dir * (w / 2 + plumeLen), topY + h / 2 - spread);
			ctx.lineTo(x + dir * (w / 2 + plumeLen), topY + h / 2 + spread);
			ctx.lineTo(x + dir * (w / 2), topY + h / 2 + 4);
			ctx.closePath();
			ctx.fill();
			ctx.restore();
		}

		ctx.fillStyle = '#94a3b8';
		ctx.font = '9px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('AF-250 rook (klik)', x, y + 12);
	}

	// CO² jet: korte, krachtige burst die heel snel verdwijnt
	function drawCO2Jet(x, y, dir, machineId) {
		const w = 40, h = 42;
		const topY = y - h;

		clickableMachines.push({ id: machineId, type: 'co2_jet', x: x, y: y, w: w, h: h, dir: dir });

		if (machineBursts[machineId] > 0) {
			machineBursts[machineId] = Math.max(0, machineBursts[machineId] - 0.02);
		}
		const burst = machineBursts[machineId] || 0;

		drawFloorShadow(x, y + 2, 24);

		// Stairville AF-180 LED Fogger Co2 FX (foto): lage zwarte kast met
		// afgeronde hoeken, witte vloeistoftank met zwarte dop, een vierkante
		// LED-kraag met 9 RGB-LED's rond het mondstuk en een zwarte handgreep
		const boxTop = topY + 14;
		let boxGrad = ctx.createLinearGradient(x - w / 2, boxTop, x + w / 2, y);
		boxGrad.addColorStop(0, '#22262f');
		boxGrad.addColorStop(1, '#07090d');
		ctx.fillStyle = boxGrad;
		ctx.beginPath();
		ctx.roundRect(x - w / 2 - 4, boxTop, w + 8, y - boxTop - 1, [5]);
		ctx.fill();
		ctx.strokeStyle = burst > 0 ? '#e2e8f0' : '#000';
		ctx.lineWidth = burst > 0 ? 2 : 1;
		ctx.stroke();
		// handgreep vooraan + typeplaatje
		ctx.fillStyle = '#05070b';
		ctx.beginPath(); ctx.roundRect(x - 9, y - 12, 18, 7, [2]); ctx.fill();
		ctx.strokeStyle = 'rgba(255,255,255,0.12)'; ctx.lineWidth = 0.6;
		for (let gx = x - 6; gx <= x + 6; gx += 3) {
			ctx.beginPath(); ctx.moveTo(gx, y - 11); ctx.lineTo(gx, y - 6); ctx.stroke();
		}
		ctx.fillStyle = 'rgba(226, 232, 240, 0.8)';
		ctx.font = 'bold 4px Arial';
		ctx.textAlign = 'left';
		ctx.fillText('AF-180', x - w / 2, boxTop + 7);

		// witte tank met zwarte dop (links achteraan)
		ctx.fillStyle = 'rgba(241, 245, 249, 0.92)';
		ctx.beginPath(); ctx.roundRect(x - w / 2 - 1, boxTop - 9, 14, 11, [3, 3, 1, 1]); ctx.fill();
		ctx.fillStyle = '#0b0e14';
		ctx.beginPath(); ctx.arc(x - w / 2 + 6, boxTop - 5, 3, 0, Math.PI * 2); ctx.fill();
		ctx.fillRect(x - w / 2 + 9, boxTop - 11, 5, 13);

		// vierkante LED-kraag met 9 RGB-LED's rond het mondstuk
		const ringX = x + 7, ringY = boxTop - 3;
		ctx.fillStyle = '#05070b';
		ctx.beginPath(); ctx.roundRect(ringX - 9, ringY - 6, 18, 9, [1.5]); ctx.fill();
		ctx.strokeStyle = '#2b3240'; ctx.lineWidth = 0.8; ctx.stroke();
		const ledCols = ['#ef4444', '#22c55e', '#3b82f6'];
		for (let li = 0; li < 8; li++) {
			const a = li / 8 * Math.PI * 2;
			const col = ledCols[(li + Math.floor(time * 3)) % 3];
			ctx.fillStyle = col;
			ctx.shadowColor = col; ctx.shadowBlur = burst > 0 ? 10 : 5;
			ctx.beginPath(); ctx.arc(ringX + Math.cos(a) * 6.2, ringY - 1.5 + Math.sin(a) * 3, 1.2, 0, Math.PI * 2); ctx.fill();
		}
		ctx.shadowBlur = 0;

		// mondstuk in het midden van de LED-kraag
		const jetHue = 200;
		const jetColor = `hsla(${jetHue}, 80%, 75%, 0.95)`;
		ctx.fillStyle = '#c9a26b';
		ctx.beginPath(); ctx.arc(ringX, ringY - 1.5, 1.8, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = jetColor;
		ctx.shadowColor = jetColor;
		ctx.shadowBlur = burst > 0 ? 18 : 8;
		ctx.beginPath(); ctx.arc(ringX, ringY - 1.5, 0.9, 0, Math.PI * 2); ctx.fill();
		ctx.shadowBlur = 0;

		// Korte, krachtige verticale burst (zeer kort, snel verval)
		const autoCycle = (time * 0.6 + x * 0.01) % 1;
		const activeIntensity = burst > 0 ? burst : (autoCycle < 0.3 ? (1 - autoCycle / 0.3) * 0.7 : 0);

		if (activeIntensity > 0.02) {
			const plumeH = burst > 0 ? 180 * (0.3 + 0.7 * burst) : 120;
			ctx.save();
			ctx.globalCompositeOperation = 'screen';
			// straal vertrekt uit het mondstuk in de LED-kraag; de onderkant
			// kleurt mee met de RGB-LED's (zoals de AF-180 de rook aanlicht)
			const px0 = ringX, py0 = ringY - 2;
			const ledHue = [0, 140, 220][Math.floor(time * 3) % 3];
			let plumeGrad = ctx.createLinearGradient(px0, py0, px0, py0 - plumeH);
			plumeGrad.addColorStop(0, `hsla(${ledHue}, 90%, 70%, ${activeIntensity})`);
			plumeGrad.addColorStop(0.18, `rgba(241, 245, 249, ${activeIntensity})`);
			plumeGrad.addColorStop(0.45, `rgba(226, 232, 240, ${activeIntensity * 0.6})`);
			plumeGrad.addColorStop(1, 'rgba(226, 232, 240, 0)');
			ctx.fillStyle = plumeGrad;
			const spread = burst > 0 ? 22 : 12;
			ctx.beginPath();
			ctx.moveTo(px0 - 3, py0);
			ctx.lineTo(px0 + 3, py0);
			ctx.lineTo(px0 + spread, py0 - plumeH);
			ctx.lineTo(px0 - spread, py0 - plumeH);
			ctx.closePath();
			ctx.fill();
			ctx.restore();
		}

		ctx.fillStyle = '#94a3b8';
		ctx.font = '9px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('AF-180 CO² (klik)', x, y + 12);
	}

	// ID 15b: Cold spark (vonkfontein) - staat buiten de subwoofers & is klikbaar
	// ID 15b: Cold spark (vonkfontein) - staat buiten de subwoofers & is klikbaar
	function drawColdSpark(x, y, machineId) {
		const w = 32, h = 36;
		const topY = y - h;

		clickableMachines.push({ id: machineId, type: 'cold_spark', x: x, y: y, w: w, h: h, dir: 0 });

		if (machineBursts[machineId] > 0) {
			machineBursts[machineId] = Math.max(0, machineBursts[machineId] - 0.008);
		}
		const burst = machineBursts[machineId] || 0;

		drawFloorShadow(x, y + 2, 22);

		// pootjes
		ctx.fillStyle = '#02040a';
		ctx.fillRect(x - w / 2 + 3, y - 3, 7, 4);
		ctx.fillRect(x + w / 2 - 10, y - 3, 7, 4);

		// Stairville Prometheus Spark 1 (foto): mat-zwarte, rechtopstaande kubus
		// van geanodiseerd aluminium met ribbels op de hoekprofielen, een
		// zijhandgreep, ventilatiegaatjes en het Stairville-logo onderaan
		let cg = ctx.createLinearGradient(x - w / 2, 0, x + w / 2, 0);
		cg.addColorStop(0, '#1d2129');
		cg.addColorStop(0.7, '#0e1015');
		cg.addColorStop(1, '#050608');
		ctx.fillStyle = cg;
		ctx.beginPath();
		ctx.roundRect(x - w / 2, topY, w, h - 3, [2]);
		ctx.fill();
		ctx.strokeStyle = burst > 0 ? '#e2e8f0' : '#000';
		ctx.lineWidth = burst > 0 ? 1.6 : 1;
		ctx.stroke();
		// bovenvlak (licht) + hoekprofiel met ribbels rechts
		ctx.fillStyle = '#272b34';
		ctx.fillRect(x - w / 2 + 1, topY + 1, w - 2, 3);
		ctx.strokeStyle = 'rgba(255,255,255,0.06)'; ctx.lineWidth = 0.6;
		for (let rx = x + w / 2 - 6; rx < x + w / 2 - 1; rx += 1.4) {
			ctx.beginPath(); ctx.moveTo(rx, topY + 4); ctx.lineTo(rx, y - 4); ctx.stroke();
		}
		// zijhandgreep
		ctx.fillStyle = '#05070b';
		ctx.beginPath(); ctx.roundRect(x + w / 2 - 3, topY + 9, 5, 9, [1.5]); ctx.fill();
		// ventilatiegaatjes rechtsonder
		ctx.fillStyle = '#000';
		for (let vy = topY + 21; vy < y - 6; vy += 2.4) {
			for (let vx = x + w / 2 - 11; vx < x + w / 2 - 6; vx += 2.4) {
				ctx.beginPath(); ctx.arc(vx, vy, 0.7, 0, Math.PI * 2); ctx.fill();
			}
		}
		// Stairville-logo
		ctx.fillStyle = 'rgba(226, 232, 240, 0.85)';
		ctx.beginPath(); ctx.arc(x - w / 2 + 5, y - 9, 1.1, 0, Math.PI * 2); ctx.fill();
		ctx.font = '3.6px Arial';
		ctx.textAlign = 'left';
		ctx.fillText('STAIRVILLE', x - w / 2 + 4, y - 5.5);

		// Status-LED (wit tijdens de vonkfontein, cyaan in rust)
		ctx.fillStyle = burst > 0 ? '#ffffff' : '#22d3ee';
		ctx.beginPath();
		ctx.arc(x - w / 2 + 5, topY + 8, 1.3, 0, Math.PI * 2);
		ctx.fill();

		// bovenop: ingelaten handgreep, oranje waarschuwingssticker en het
		// uitgangsmondstuk met gele ring
		ctx.fillStyle = '#05070b';
		ctx.beginPath(); ctx.ellipse(x - 2, topY + 1, 6, 2, 0, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = '#f97316';
		ctx.fillRect(x - w / 2 + 3, topY + 1, 5, 2);
		ctx.fillStyle = '#f59e0b';
		ctx.beginPath(); ctx.ellipse(x + 7, topY + 1.5, 3.6, 1.6, 0, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = burst > 0 ? '#ffffff' : '#d1d5db';
		if (burst > 0) { ctx.shadowColor = '#ffffff'; ctx.shadowBlur = 10; }
		ctx.beginPath(); ctx.ellipse(x + 7, topY + 1.5, 2, 0.9, 0, 0, Math.PI * 2); ctx.fill();
		ctx.shadowBlur = 0;

		// Vonk-emissie: automatisch een zachte sfeer, bij klik een volle fontein
		const autoCycle = (time * 0.35 + x * 0.013) % 1;
		const intensity = burst > 0 ? 2.4 : (autoCycle < 0.15 ? 0.55 : 0);
		if (intensity > 0) {
			spawnColdSparks(x, y, intensity);
		}

		ctx.fillStyle = '#94a3b8';
		ctx.font = '9px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('Prometheus Spark (klik)', x, y + 12);
	}

	// ID 15: T-statief met maximaal 4 opgehangen lichten
	function drawTStand(x, baseY, height, standIdx) {
		height = height || 350;
		const topY = baseY - height;
		const barW = 190;
		const barH = 10;
		const mountY = topY + barH;

		drawFloorShadow(x, baseY, 52);
		drawTripod(x, baseY, baseY - 55, 48);
		drawPole(x, topY, baseY - 55, 4);
		// klemringen op de paal
		ctx.fillStyle = '#0f172a';
		ctx.fillRect(x - 7, topY + 60, 14, 6);
		ctx.fillRect(x - 7, baseY - 120, 14, 6);

		let barGrad = ctx.createLinearGradient(0, topY, 0, topY + barH);
		barGrad.addColorStop(0, '#4b5b74');
		barGrad.addColorStop(1, '#101828');
		ctx.fillStyle = barGrad;
		ctx.fillRect(x - barW / 2, topY, barW, barH);
		ctx.strokeStyle = '#05070d';
		ctx.lineWidth = 1;
		ctx.strokeRect(x - barW / 2, topY, barW, barH);
		// eindkappen van de dwarsbalk
		ctx.fillStyle = '#0a0f1a';
		ctx.fillRect(x - barW / 2 - 3, topY + 1, 4, barH - 2);
		ctx.fillRect(x + barW / 2 - 1, topY + 1, 4, barH - 2);

		const slotOffsets = [-72, -24, 24, 72];
		const slots = tStandAssignments[standIdx] || [null, null, null, null];

		slots.forEach((role, i) => {
			const sx = x + slotOffsets[i];

			// T-klem met vleugelmoer
			ctx.fillStyle = '#64748b';
			ctx.fillRect(sx - 4, mountY, 8, 5);
			ctx.fillRect(sx - 1.5, mountY - 4, 3, 5);
			ctx.beginPath(); ctx.arc(sx, mountY - 5, 2.6, 0, Math.PI * 2); ctx.fill();

			if (!role) return;

			if (role === 'moving_head') {
				const swing = Math.sin(time * 1.8 + sx) * 0.45;
				const hue = (time * 40 + sx * 10) % 360;

				ctx.save();
				ctx.translate(sx, mountY + 4);
				ctx.rotate(swing);

				// hangende Hero Spot 60: voet aan de klem, U-yoke en ronde kop
				// met concentrische lensringen naar beneden gericht
				ctx.fillStyle = '#0b0e14';
				ctx.fillRect(-13, 0, 26, 8);
				ctx.fillRect(-12, 8, 4.5, 18);
				ctx.fillRect(7.5, 8, 4.5, 18);
				const sHead = ctx.createRadialGradient(-3, 18, 1, 0, 22, 11);
				sHead.addColorStop(0, '#323a48');
				sHead.addColorStop(1, '#07090d');
				ctx.fillStyle = sHead;
				ctx.beginPath(); ctx.roundRect(-8, 12, 16, 20, [7]); ctx.fill();
				ctx.fillStyle = '#0c0f15';
				ctx.beginPath(); ctx.arc(0, 32, 8, 0, Math.PI * 2); ctx.fill();
				ctx.strokeStyle = '#2b3240'; ctx.lineWidth = 1;
				ctx.beginPath(); ctx.arc(0, 32, 7.2, 0, Math.PI * 2); ctx.stroke();

				const beamColor = `hsla(${hue}, 100%, 65%, 0.9)`;
				ctx.fillStyle = beamColor;
				ctx.shadowColor = beamColor;
				ctx.shadowBlur = 14;
				ctx.beginPath();
				ctx.arc(0, 32, 5, 0, Math.PI * 2);
				ctx.fill();
				ctx.shadowBlur = 0;

				ctx.globalCompositeOperation = 'screen';
				const beamLen = 290;
				const coneGrad = ctx.createLinearGradient(0, 32, 0, 32 + beamLen);
				coneGrad.addColorStop(0, `hsla(${hue}, 100%, 60%, 0.32)`);
				coneGrad.addColorStop(1, 'transparent');
				ctx.fillStyle = coneGrad;
				ctx.beginPath();
				ctx.moveTo(-5, 32);
				ctx.lineTo(5, 32);
				ctx.lineTo(75, 32 + beamLen);
				ctx.lineTo(-75, 32 + beamLen);
				ctx.closePath();
				ctx.fill();

				ctx.restore();
			} else if (role === 'wash_moving_head') {
				const swing = Math.sin(time * 1.3 + sx) * 0.4;
				const hue = (time * 30 + sx * 12) % 360;

				ctx.save();
				ctx.translate(sx, mountY + 4);
				ctx.rotate(swing);

				// hangende Hero Wash 1940: voet aan de klem, brede yoke en een
				// ronde trommel met honingraat-lenzen naar beneden gericht
				ctx.fillStyle = '#0b0e14';
				ctx.fillRect(-14, 0, 28, 8);
				ctx.fillRect(-16, 8, 5, 18);
				ctx.fillRect(11, 8, 5, 18);
				const drum = ctx.createRadialGradient(-3, 18, 1, 0, 22, 12);
				drum.addColorStop(0, '#30384a');
				drum.addColorStop(1, '#080a0f');
				ctx.fillStyle = drum;
				ctx.beginPath(); ctx.arc(0, 22, 11, 0, Math.PI * 2); ctx.fill();

				const beamColor = `hsla(${hue}, 100%, 65%, 0.9)`;
				ctx.fillStyle = `hsla(${hue}, 100%, 25%, 0.9)`;
				ctx.beginPath(); ctx.ellipse(0, 30, 10, 4, 0, 0, Math.PI * 2); ctx.fill();
				ctx.fillStyle = beamColor;
				ctx.shadowColor = beamColor; ctx.shadowBlur = 10;
				[[-6, 0], [-3, -1.8], [0, 0], [3, -1.8], [6, 0], [-3, 1.8], [3, 1.8]].forEach(([lx, ly]) => {
					hexPath(lx, 30 + ly, 1.6);
					ctx.fill();
				});
				ctx.shadowBlur = 0;

				ctx.globalCompositeOperation = 'screen';
				const coneGrad = ctx.createLinearGradient(0, 30, 0, 320);
				coneGrad.addColorStop(0, `hsla(${hue}, 95%, 60%, 0.34)`);
				coneGrad.addColorStop(1, 'transparent');
				ctx.fillStyle = coneGrad;
				ctx.beginPath();
				ctx.moveTo(-10, 30);
				ctx.lineTo(10, 30);
				ctx.lineTo(105, 320);
				ctx.lineTo(-105, 320);
				ctx.closePath();
				ctx.fill();

				ctx.restore();
			} else if (role === 'par_light') {
				const hue = (time * 35 + sx) % 360;
				const canY = mountY + 16;
				const lensY = mountY + 28;

				ctx.save();
				ctx.globalCompositeOperation = 'screen';
				const beamGrad = ctx.createLinearGradient(sx, lensY, sx, baseY);
				beamGrad.addColorStop(0, `hsla(${hue}, 100%, 55%, 0.35)`);
				beamGrad.addColorStop(1, 'transparent');
				ctx.fillStyle = beamGrad;
				ctx.beginPath();
				ctx.moveTo(sx - 9, lensY);
				ctx.lineTo(sx + 9, lensY);
				ctx.lineTo(sx + 65, baseY);
				ctx.lineTo(sx - 65, baseY);
				ctx.closePath();
				ctx.fill();
				ctx.restore();

				ctx.fillStyle = '#0a0f1a';
				ctx.beginPath();
				ctx.ellipse(sx, canY, 12, 15, 0, 0, Math.PI * 2);
				ctx.fill();

				ctx.fillStyle = '#1e293b';
				ctx.beginPath();
				ctx.ellipse(sx, lensY, 10, 4, 0, 0, Math.PI * 2);
				ctx.fill();

				const color = `hsla(${hue}, 100%, 55%, 0.95)`;
				ctx.fillStyle = color;
				ctx.shadowColor = color;
				ctx.shadowBlur = 14;
				ctx.beginPath();
				ctx.ellipse(sx, lensY, 8, 3, 0, 0, Math.PI * 2);
				ctx.fill();
				ctx.shadowBlur = 0;
			} else if (role === 'washer') {
				const boxY = mountY + 4;
				const lensY = boxY + 14;

				ctx.save();
				ctx.globalCompositeOperation = 'screen';
				const beamGrad = ctx.createLinearGradient(sx, lensY, sx, baseY);
				beamGrad.addColorStop(0, 'rgba(34, 211, 238, 0.32)');
				beamGrad.addColorStop(1, 'rgba(34, 211, 238, 0)');
				ctx.fillStyle = beamGrad;
				ctx.beginPath();
				ctx.moveTo(sx - 18, lensY);
				ctx.lineTo(sx + 18, lensY);
				ctx.lineTo(sx + 95, baseY);
				ctx.lineTo(sx - 95, baseY);
				ctx.closePath();
				ctx.fill();
				ctx.restore();

				// SonicStrobe hangend: paneel met RGB-matrix boven/onder en witte
				// strobe-strip in het midden (zelfde look als op het statief)
				ctx.fillStyle = '#07090e';
				ctx.fillRect(sx - 19, boxY, 38, 15);
				ctx.strokeStyle = '#000'; ctx.lineWidth = 1;
				ctx.strokeRect(sx - 19, boxY, 38, 15);
				const wHue = (time * 45 + sx) % 360;
				for (let r = 0; r < 4; r++) {
					const ly = boxY + 1.5 + r * 2.4 + (r >= 2 ? 4 : 0);
					for (let c = 0; c < 14; c++) {
						const base = r < 2 ? (wHue + c * 8) : (wHue + 200 + c * 6);
						ctx.fillStyle = `hsl(${base % 360}, 100%, 58%)`;
						ctx.fillRect(sx - 17.5 + c * 2.5, ly, 1.9, 1.9);
					}
				}
				const tStrobe = Math.sin(time * 16 + sx) > 0.75;
				ctx.fillStyle = tStrobe ? '#ffffff' : '#cbd5e1';
				if (tStrobe) { ctx.shadowColor = '#ffffff'; ctx.shadowBlur = 14; }
				ctx.fillRect(sx - 17.5, boxY + 6.4, 35, 2.4);
				ctx.shadowBlur = 0;
			} else if (role === 'pin_pointer') {
				const boxY = mountY + 4;
				const lensY = boxY + 14;

				ctx.save();
				ctx.globalCompositeOperation = 'screen';
				const beamGrad = ctx.createLinearGradient(sx, lensY, sx, baseY);
				beamGrad.addColorStop(0, 'rgba(255, 255, 255, 0.9)');
				beamGrad.addColorStop(1, 'rgba(255, 255, 255, 0)');
				ctx.fillStyle = beamGrad;
				ctx.beginPath();
				ctx.moveTo(sx - 1.5, lensY);
				ctx.lineTo(sx + 1.5, lensY);
				ctx.lineTo(sx + 9, baseY);
				ctx.lineTo(sx - 9, baseY);
				ctx.closePath();
				ctx.fill();
				ctx.restore();

				ctx.fillStyle = '#1e293b';
				ctx.fillRect(sx - 7, boxY, 14, 12);
				ctx.fillStyle = '#02040a';
				ctx.fillRect(sx - 5, boxY + 12, 10, 3);
			} else if (role === 'laser') {
				const boxY = mountY + 4;
				const lensY = boxY + 14;

				// DS-3000RGB hangend aan zijn U-beugel: zwarte kast, gele sticker,
				// witte sierlijn en uitgangsvenster aan de onderkant
				ctx.strokeStyle = '#0b0e14'; ctx.lineWidth = 2.4;
				ctx.beginPath();
				ctx.moveTo(sx - 13, boxY + 6); ctx.lineTo(sx - 13, boxY - 1);
				ctx.lineTo(sx + 13, boxY - 1); ctx.lineTo(sx + 13, boxY + 6);
				ctx.stroke();
				ctx.fillStyle = '#12151b';
				ctx.fillRect(sx - 15, boxY + 1, 30, 13);
				ctx.strokeStyle = '#000'; ctx.lineWidth = 1;
				ctx.strokeRect(sx - 15, boxY + 1, 30, 13);
				ctx.fillStyle = '#f59e0b';
				ctx.fillRect(sx - 13, boxY + 3, 5, 3);
				ctx.fillStyle = 'rgba(226, 232, 240, 0.8)';
				ctx.fillRect(sx - 14, boxY + 8, 28, 0.7);
				ctx.fillStyle = '#02040a';
				ctx.fillRect(sx - 4, lensY - 3, 8, 3);

				ctx.save();
				ctx.globalCompositeOperation = 'screen';
				for (let r = -3; r <= 3; r++) {
					const angle = r * 0.25 + Math.sin(time * 3.5 + r) * 0.18;
					ctx.beginPath();
					ctx.moveTo(sx, lensY);
					ctx.lineTo(sx + Math.sin(angle) * 260, lensY + Math.cos(angle) * 310);
					ctx.strokeStyle = 'hsla(120, 100%, 55%, 0.8)';
					ctx.lineWidth = 1.8;
					ctx.stroke();
				}
				ctx.restore();
			}
		});

		ctx.fillStyle = '#94a3b8';
		ctx.font = '10px Arial';
		ctx.textAlign = 'center';
		ctx.fillText('T-statief', x, baseY + 18);
	}

	if (canvas && ctx) {
		syncVisualizer();
		animateStage();
	}
//
//
//
//
// jaja 
	function showToast(message, type = 'success') {
		const container = document.getElementById('toast-container');
		if (!container) return;

		const toast = document.createElement('div');
		toast.className = `toast ${type}`;
		toast.innerText = message;

		container.appendChild(toast);

		setTimeout(() => {
			toast.classList.add('show');
		}, 10);

		setTimeout(() => {
			toast.classList.remove('show');
			setTimeout(() => {
				toast.remove();
			}, 300);
		}, 3500);
	}

	function toggleReviewOverlay() {
		const overlay = document.getElementById('reviewOverlay');
		overlay.style.display = getComputedStyle(overlay).display === 'none' ? 'flex' : 'none';
	}

	// ============================================================
	// SECTIE-HERSTEL: sectie herstellen uit URL-hash
	// ============================================================
	(function restoreHashSection() {
		const startHash = window.location.hash.replace('#', '');
		if (startHash && document.getElementById(startHash) && document.querySelector('section#' + startHash)) {
			showSection(startHash);
		}
	})();

	// ============================================================
	// SFEERSTANDEN OP HET PODIUM
	// (declaraties staan bovenaan bij STAGE_W/STAGE_H; animateStage()
	// gebruikt MODE_SPEED/stageMode al tijdens de eerste start)
	// ============================================================

	function setStageMode(mode) {
		stageMode = mode;
		updateStageControls();
	}

	function toggleBlackout() {
		blackoutOn = !blackoutOn;
		updateStageControls();
	}

	function toggleSmokeTest() {
		smokeTestOn = !smokeTestOn;
		updateStageControls();
	}

	function updateStageControls() {
		const partyBtn = document.getElementById('modePartyBtn');
		const calmBtn = document.getElementById('modeCalmBtn');
		if (partyBtn) {
			partyBtn.style.background = stageMode === 'party' ? '#f59e0b' : '#1e293b';
			partyBtn.style.color = stageMode === 'party' ? '#0f172a' : '#cbd5e1';
		}
		if (calmBtn) {
			calmBtn.style.background = stageMode === 'calm' ? '#1D4ED8' : '#1e293b';
			calmBtn.style.color = stageMode === 'calm' ? '#0f172a' : '#cbd5e1';
		}
		const bo = document.getElementById('blackoutBtn');
		if (bo) {
			bo.style.background = blackoutOn ? '#ef4444' : '#1e293b';
			bo.style.color = blackoutOn ? '#fff' : '#cbd5e1';
		}
		const st = document.getElementById('smokeTestBtn');
		if (st) {
			st.style.background = smokeTestOn ? '#22d3ee' : '#1e293b';
			st.style.color = smokeTestOn ? '#0f172a' : '#cbd5e1';
		}
	}

	// ============================================================
	// HELE OPSTELLING IN WINKELWAGEN
	// ============================================================
	function addEntireSetupToCart() {
		if (!isLoggedIn) {
			// Bewaar de opstelling zodat die na het inloggen hersteld wordt
			saveSetupToSessionStorage();
			logonFirst();
			return;
		}

		const selected = [];
		document.querySelectorAll('.product-card').forEach(card => {
			const qtyInput = card.querySelector('.qty-hidden');
			const qty = parseInt(qtyInput ? qtyInput.value : 0) || 0;
			const pid = parseInt(card.getAttribute('data-product-id')) || 0;
			if (qty > 0 && pid > 0) {
				selected.push({ productId: pid, aantal: qty });
			}
		});

		if (!selected.length) {
			showToast('Stel eerst een opstelling samen op het podium.', 'error');
			return;
		}

		let chain = Promise.resolve();
		selected.forEach(sel => {
			chain = chain.then(() => cartRequest({ action: 'update', product_id: sel.productId, aantal: sel.aantal }));
		});

		chain.then(data => {
			if (data && data.success) renderCart(data);
			// De visualizer blijft staan: de klant blijft zijn opstelling zien
			showToast('Opstelling toegevoegd aan je winkelwagen!', 'success');
		}).catch(() => showToast('Er ging iets mis bij het toevoegen van je opstelling.', 'error'));
	}

	// ============================================================
	// POPULAIRE SETS
	// De pakketten staan in de database (packages + package_items)
	// en worden beheerd via admin/dashboard.php.
	// ============================================================
	const POPULAR_SETS = BB_CONFIG.popularSets || [];

	function resolveSetProducts(set) {
		const resolved = [];
		const missing = [];

		set.items.forEach(item => {
			const card = document.querySelector('#RentForm .product-card[data-product-id="' + item.product_id + '"]');
			const voorraad = parseInt(item.stock) || 0;
			const label = item.label || (ROLE_CONFIG[item.role] ? ROLE_CONFIG[item.role].label : item.role);

			// Op de pagina verschijnen alleen producten met voorraad; het vraagte
			// aantal wordt bijgeknipt tot wat er leverbaar is
			if (card && card.querySelector('.qty-hidden') && voorraad > 0) {
				resolved.push({
					card: card,
					productId: item.product_id,
					aantal: Math.min(item.aantal, voorraad),
					volledigLeverbaar: voorraad >= item.aantal,
					unitPrice: item.unitPrice,
					label: label,
					role: item.role
				});
			} else {
				missing.push(label);
			}
		});

		return { resolved: resolved, missing: missing };
	}

	function renderSets() {
		const grid = document.getElementById('setsGrid');
		if (!grid) return;

		grid.innerHTML = POPULAR_SETS.map(set => {
			const { resolved, missing } = resolveSetProducts(set);

			// Vaste pakketdagprijs indien ingesteld, anders de som van de leverbare producten
			const vastePrijs = (set.vaste_prijs === null || set.vaste_prijs === undefined) ? null : parseFloat(set.vaste_prijs);
			const dagPrijs = vastePrijs !== null ? vastePrijs : resolved.reduce((som, r) => som + r.unitPrice * r.aantal, 0);

			const inhoud = resolved.map(r => '<li>' + r.aantal + '× ' + escSet(r.label) + '</li>').join('') || '<li>Er zijn nog geen bijhorende producten leverbaar</li>';
			const tekortLabels = resolved.filter(r => !r.volledigLeverbaar).map(r => escSet(r.label));
			// tekortLabels zijn al geëscaped; alleen de ontbrekende namen nog escapen (niet dubbel)
			const waarschuwing = missing.map(escSet).concat(tekortLabels).join(', ');

			return `
				<div class="set-card">
					<h3 class="set-title">${escSet(set.naam)}</h3>
					${set.max_personen ? `<p class="set-personen">Geschikt tot ${parseInt(set.max_personen, 10)} personen</p>` : ''}
					<p class="set-desc">${escSet(set.omschrijving)}</p>
					<ul class="set-items">${inhoud}</ul>
					${waarschuwing ? `<p class="set-warning">Let op: ${waarschuwing} is (deels) niet voorradig.</p>` : ''}
					<p class="set-price">€${bbPrijs(dagPrijs)} / dag</p>
					<button type="button" data-bb-action="applySet" data-key="${set.key}"
						class="set-add-btn">
						Kies deze set
					</button>
				</div>
			`;
		}).join('');
	}

	// Bewaar de huidige opstelling (aantallen per product + T-statief-toewijzingen)
	// in sessionStorage zodat een gast na het inloggen zijn opstelling terugkrijgt
	function saveSetupToSessionStorage() {
		const kwantiteiten = {};
		document.querySelectorAll('.product-card').forEach(card => {
			const qtyInput = card.querySelector('.qty-hidden');
			const pid = parseInt(card.getAttribute('data-product-id')) || 0;
			const qty = qtyInput ? (parseInt(qtyInput.value) || 0) : 0;
			if (pid > 0 && qty > 0) {
				kwantiteiten[pid] = qty;
			}
		});
		if (!Object.keys(kwantiteiten).length) return;

		try {
			sessionStorage.setItem('bb_setup_na_login', JSON.stringify({
				kwantiteiten: kwantiteiten,
				tStandAssignments: tStandAssignments
			}));
		} catch (e) {
			// sessionStorage niet beschikbaar (bv. private modus): opstelling kan niet bewaard worden
		}
	}

	// Herstel een bewaarde opstelling uit sessionStorage (na inloggen) en wis daarna de opslag
	function restoreSetupFromSessionStorage() {
		if (!isLoggedIn) return;

		let saved = null;
		try {
			saved = JSON.parse(sessionStorage.getItem('bb_setup_na_login') || 'null');
		} catch (e) {
			saved = null;
		}
		if (!saved || !saved.kwantiteiten) return;

		Object.keys(saved.kwantiteiten).forEach(pid => {
			const card = document.querySelector('#RentForm .product-card[data-product-id="' + pid + '"]');
			if (!card) return;
			const maxStock = parseInt(card.getAttribute('data-max-stock')) || 0;
			const qty = Math.min(parseInt(saved.kwantiteiten[pid]) || 0, maxStock);
			const slider = card.querySelector('.qty-hidden');
			const display = card.querySelector('.qty-display');
			const minusBtn = card.querySelector('.minus');
			if (slider) slider.value = qty;
			if (display) display.innerText = qty;
			if (minusBtn) minusBtn.classList.toggle('disabled', qty === 0);
		});

		if (Array.isArray(saved.tStandAssignments)) {
			tStandAssignments = saved.tStandAssignments;
		}

		if (typeof syncVisualizer === 'function') syncVisualizer();
		showToast('Je opstelling is hersteld!', 'success');

		try {
			sessionStorage.removeItem('bb_setup_na_login');
		} catch (e) {
			// sessionStorage niet beschikbaar
		}
	}

	// Vul de visualizer-productkaarten met de leverbare setproducten
	function fillVisualizerFromResolved(resolved) {
		resolved.forEach(r => {
			const slider = r.card.querySelector('.qty-hidden');
			const display = r.card.querySelector('.qty-display');
			const minusBtn = r.card.querySelector('.minus');
			if (slider) slider.value = r.aantal;
			if (display) display.innerText = r.aantal;
			if (minusBtn) minusBtn.classList.remove('disabled');
		});
		if (typeof syncVisualizer === 'function') syncVisualizer();
	}

	function applySet(key) {
		const set = POPULAR_SETS.find(s => s.key === key);
		if (!set) return;

		const { resolved } = resolveSetProducts(set);
		if (!resolved.length) {
			showToast('De producten van deze set zijn momenteel niet leverbaar.', 'error');
			return;
		}

		// 1) Visualizer vullen met de set (op basis van data-product-id)
		fillVisualizerFromResolved(resolved);

		// Open de categorieën waarvan producten uit deze set zitten,
		// zodat de klant direct ziet waar de set is terechtgekomen
		const betrokkenCategorieen = new Set();
		resolved.forEach(r => {
			const blok = r.card.closest('.cat-accordion');
			if (blok) betrokkenCategorieen.add(blok);
		});
		betrokkenCategorieen.forEach(blok => setCatOpen(blok, true));

		// Niet ingelogd? Bewaar de opstelling en vraag eerst om in te loggen
		if (!isLoggedIn) {
			saveSetupToSessionStorage();
			logonFirst();
			return;
		}

		// 2) Winkelwagen vullen (aantallen worden absoluut ingesteld)
		let chain = Promise.resolve();
		resolved.forEach(r => {
			chain = chain.then(() => cartRequest({ action: 'update', product_id: r.productId, aantal: r.aantal }));
		});

		chain.then(data => {
			if (data && data.success) renderCart(data);
			showToast('Set "' + set.naam + '" toegevoegd!', 'success');
			bbTrackEvent('Huurproces', 'Populaire set gekozen', set.naam);
			// Nieuw statief? Laat de klant meteen de lichten per statief kiezen
			if (set.items.some(it => it.role === 't_stand') && resolved.some(r => r.role === 't_stand')) {
				if (typeof openTStandModal === 'function') openTStandModal();
			}
		}).catch(() => showToast('Er ging iets mis bij het Toevoegen van de set.', 'error'));
	}

	// ============================================================
	// BESTELGESCHIEDENIS DETAILS IN PROFIEL
	// ============================================================
	function toggleOrderDetail(orderId) {
		// Het detailblok start verborgen via de class bb-hidden (inline style is dan
		// leeg); daarom op de class schakelen, niet op style.display.
		const el = document.getElementById('orderDetail_' + orderId);
		if (!el) return;
		el.style.display = '';
		el.classList.toggle('bb-hidden');
	}

	// ============================================================
	// OPNIEUW BESTELLEN UIT "MIJN RESERVATIES"
	// Voegt alle artikelen van een eerdere bestelling opnieuw toe
	// aan de winkelwagen (met voorraad-controle via cart.php).
	// ============================================================
	function reorderOrder(btn) {
		let items = [];
		try {
			items = JSON.parse(btn.getAttribute('data-items') || '[]');
		} catch (e) {
			items = [];
		}
		items = (items || []).filter(it => it && parseInt(it.product_id) > 0 && parseInt(it.aantal) > 0);

		if (!items.length) {
			showToast('Geen artikelen gevonden bij deze bestelling.', 'error');
			return;
		}

		btn.disabled = true;
		const fouten = [];
		let lastData = null;
		let chain = Promise.resolve();

		items.forEach(it => {
			chain = chain.then(() =>
				cartRequest({ action: 'add', product_id: parseInt(it.product_id), aantal: parseInt(it.aantal) })
			).then(data => {
				lastData = data;
				if (!data || !data.success) {
					fouten.push(data && data.error ? data.error : 'Een artikel kon niet toegevoegd worden.');
				}
			});
		});

		chain.then(() => {
			btn.disabled = false;
			if (lastData && lastData.success) renderCart(lastData);
			if (typeof toggleProfileOverlay === 'function') toggleProfileOverlay();
			if (fouten.length) {
				showToast(fouten[0] + (fouten.length > 1 ? ' (+' + (fouten.length - 1) + ' artikelen niet toegevoegd)' : ''), 'error');
			} else {
				showToast('Alle artikelen opnieuw toegevoegd aan je winkelwagen!', 'success');
			}
			if (typeof toggleCartOverlay === 'function') toggleCartOverlay();
		}).catch(() => {
			btn.disabled = false;
			showToast('Er ging iets mis bij het opnieuw bestellen.', 'error');
		});
	}

	// ============================================================
	// HUURDAGEN-BEREKENING (staffel dagsberekening op 24-uursblokken)
	// Datum + tijd samen: tot en met 24 uur = 1 dag (100%), elk
	// aangebroken extra blok van 24 uur = extra dag (+25%)
	// ============================================================
	function getSelectedRentalDays() {
		if (!calSelectStart) return 1;
		if (!calSelectEnd) return 1;
		const tijdVanEl = document.querySelector('input[name="Tijd_Van"]');
		const tijdTotEl = document.querySelector('input[name="Tijd_Tot"]');
		if (!tijdVanEl || !tijdTotEl || !tijdVanEl.value || !tijdTotEl.value) return 1;
		const mkTijd = (veld) => {
			const [uur, min] = veld.value.split(':').map(Number);
			return [uur || 0, min || 0];
		};
		const start = new Date(calSelectStart.getTime());
		start.setHours(...mkTijd(tijdVanEl), 0, 0);
		const end = new Date(calSelectEnd.getTime());
		end.setHours(...mkTijd(tijdTotEl), 0, 0);
		const verschilMs = end - start;
		// 24-uursblokken, identiek aan rental_days() in config.php
		return Math.max(1, Math.ceil(verschilMs / (24 * 60 * 60 * 1000)));
	}

	// ============================================================
	// LIGHTBOX VOOR EVENEMENTFOTO'S
	// ============================================================
	let lightboxPhotos = [];
	let lightboxIndex = 0;

	function initEventPhotoLightbox() {
		lightboxPhotos = Array.from(document.querySelectorAll('.event-photo'));
		lightboxPhotos.forEach((img, i) => {
			img.style.cursor = 'zoom-in';
			img.addEventListener('click', function () {
				openLightbox(i);
			});
		});
	}

	function openLightbox(index) {
		if (!lightboxPhotos.length) return;
		lightboxIndex = index;
		updateLightboxView();
		document.getElementById('lightbox').style.display = 'flex';
	}

	function closeLightbox() {
		document.getElementById('lightbox').style.display = 'none';
	}

	function lightboxNav(dir) {
		if (!lightboxPhotos.length) return;
		lightboxIndex = (lightboxIndex + dir + lightboxPhotos.length) % lightboxPhotos.length;
		updateLightboxView();
	}

	function updateLightboxView() {
		const img = lightboxPhotos[lightboxIndex];
		const big = document.getElementById('lightboxImg');
		const counter = document.getElementById('lightboxCounter');
		if (img && big) {
			big.src = img.src;
			if (counter) counter.innerText = 'Foto ' + (lightboxIndex + 1) + ' van ' + lightboxPhotos.length;
		}
	}

	document.addEventListener('keydown', function (e) {
		const lb = document.getElementById('lightbox');
		if (!lb || lb.style.display !== 'flex') return;
		if (e.key === 'Escape') closeLightbox();
		if (e.key === 'ArrowLeft') lightboxNav(-1);
		if (e.key === 'ArrowRight') lightboxNav(1);
	});

	// Initialisatie
	initEventPhotoLightbox();
	renderSets();
	updateStageControls();
	// Accordion: tellers + zoekbalk + badges klaarzetten (badges via syncVisualizer)
	initCatCounters();
	initProductSearch();
	initAssortimentSearch();
	// Bewaarde opstelling van een gast herstellen (na inloggen) en de sessionStorage daarna legen
	restoreSetupFromSessionStorage();
	// Podium op mobiel standaard ingeklapt (desktop toont het paneel altijd open)
	if (isMobileLayout()) {
		const stageInit = document.getElementById('visualizer-container');
		if (stageInit) stageInit.classList.add('collapsed');
	}
	updatePodiumToggleUI();
	fitStageCanvas();
	// Zwevende podiumbalk (mobiel) initialiseren
	updateFloatingPodiumBar();
	// Google Fonts pas toepassen ná de eerste paint (niet-render-blocking)
	const gfStylesheet = document.getElementById('googleFontsStylesheet');
	if (gfStylesheet) gfStylesheet.media = 'all';

	// Toast-melding uit PHP (via BB_CONFIG) tonen zodra de DOM klaar is
	if (window.BB_CONFIG && BB_CONFIG.toast && typeof showToast === 'function') {
		showToast(BB_CONFIG.toast.message, BB_CONFIG.toast.type);
	}

	// Wachtlijst-melding (uitverkocht product) tonen als toast
	if (window.BB_CONFIG && BB_CONFIG.waitlistMessage && typeof showToast === 'function') {
		setTimeout(() => showToast(BB_CONFIG.waitlistMessage, 'success'), 400);
	}

	// Nieuwsbrief-melding tonen als toast
	if (window.BB_CONFIG && BB_CONFIG.newsletterMessage && typeof showToast === 'function') {
		setTimeout(() => showToast(BB_CONFIG.newsletterMessage, 'success'), 800);
	}

	// Bestelling succesvol afgerond -> Matomo-event in het huurproces
	if (window.BB_CONFIG && BB_CONFIG.orderSuccess) {
		bbTrackEvent('Huurproces', 'Bestelling afgerond', 'Bestelling #' + BB_CONFIG.orderId);
	}

	// Scrollanimatie: blokken schuiven zacht in beeld zodra ze in het venster komen
	// (CSS: .bb-reveal / .bb-reveal-in onderaan css/stylesheet.css). Ook voor blokken
	// die JS later toevoegt (bv. de sets uit renderSets()). Uit bij "minder beweging".
	(function initScrollReveal() {
		if (!('IntersectionObserver' in window)) return;
		if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

		const SELECTOR = [
			'.hero-content > *',
			'section > h1', 'section > h2', 'section > h3', 'section > p',
			'.sectie-titel', '.sets-title', '.sets-intro',
			'.step-card', '.trust-badge',
			'.event-photo-wrapper', '.news-card', '.set-card', '.review-kaart', '.oproep',
			'#faq .cat-accordion', '.assortiment-card',
			'#contact_vraag > p', '#contact_vraag > button', '.contact-links > *',
			'.footer-kolom'
		].join(',');
		// Nooit in pop-ups, de sticky header of het huurformulier/podium (die moeten meteen bruikbaar zijn)
		const UITGESLOTEN = '.overlay, header, #RentForm, .rent-stage, #visualizer-container';

		const observer = new IntersectionObserver(entries => {
			entries.forEach(entry => {
				if (!entry.isIntersecting) return;
				const el = entry.target;
				observer.unobserve(el);
				el.classList.add('bb-reveal-in');
				// Na afloop opruimen, zodat de eigen transities/hover van het element terugkomen
				el.addEventListener('transitionend', function opruimen(e) {
					if (e.target !== el || e.propertyName !== 'opacity') return;
					el.removeEventListener('transitionend', opruimen);
					el.classList.remove('bb-reveal', 'bb-reveal-in');
					el.style.removeProperty('--bb-reveal-delay');
				});
			});
		}, { threshold: 0, rootMargin: '0px 0px -40px 0px' });

		function voorbereiden(el) {
			if (el.dataset.bbReveal || el.closest(UITGESLOTEN)) return;
			el.dataset.bbReveal = '1';
			// Kleine vertraging per voorganger in dezelfde rij/grid: cascade-effect (max. 4 stappen)
			let i = 0;
			for (let s = el.previousElementSibling; s && i < 4; s = s.previousElementSibling) {
				if (s.matches(SELECTOR)) i++;
			}
			el.style.setProperty('--bb-reveal-delay', (i * 80) + 'ms');
			el.classList.add('bb-reveal');
			observer.observe(el);
		}
		function scannen(root) {
			if (!root || root.nodeType !== 1) return;
			if (root.matches(SELECTOR)) voorbereiden(root);
			root.querySelectorAll(SELECTOR).forEach(voorbereiden);
		}

		scannen(document.body);
		new MutationObserver(mutaties => mutaties.forEach(m => m.addedNodes.forEach(scannen)))
			.observe(document.body, { childList: true, subtree: true });
	})();

	// Hero op de homepagina: scroll-pijltje + achtergrond (video's én foto's) uit dashboard > Foto's.
	// - Lijst staat in data-media op .hero ({type, src, duur}); het eerste item staat al in de HTML.
	// - 1 item: video speelt in een lus, foto "ademt" met een trage zoom (CSS).
	// - meerdere: afwisselen met een overvloeier; video tot ±1 s voor het einde, foto `duur` seconden.
	//   De volgende laag wordt alvast geladen terwijl de huidige speelt.
	// - pauzeert zodra de hero uit beeld is (andere sectie of weggescrold): spaart batterij.
	// - "minder beweging" of databesparing: geen video's, alleen een stilstaande foto.
	(function initHeroMedia() {
		const hero = document.querySelector('.hero');
		if (!hero) return;
		const minderBeweging = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

		// Toontijd van de eerste foto (data-hero-duur i.p.v. een inline style-attribuut,
		// zodat de CSP style-src geen 'unsafe-inline' nodig heeft)
		hero.querySelectorAll('[data-hero-duur]').forEach(el => {
			const duur = parseInt(el.getAttribute('data-hero-duur'), 10);
			if (duur > 0) el.style.setProperty('--hero-duur', duur + 's');
		});

		const pijl = hero.querySelector('.hero-scroll');
		if (pijl) {
			pijl.addEventListener('click', () => {
				const doel = document.getElementById('home-intro');
				if (doel) doel.scrollIntoView({ behavior: minderBeweging ? 'auto' : 'smooth', block: 'start' });
			});
		}

		let lijst = [];
		try { lijst = JSON.parse(hero.dataset.media || '[]'); } catch (e) { lijst = []; }
		if (!Array.isArray(lijst) || !lijst.length) return;

		const overlay = hero.querySelector('.hero-overlay');
		const lagen = new Array(lijst.length).fill(null);
		lagen[0] = hero.querySelector('.hero-laag');
		let huidig = 0;
		let inBeeld = true;
		let wachtOpBeeld = false;
		let bezig = false;
		let fotoTimer = null;

		function speel(v) {
			const p = v.play();
			if (p && typeof p.catch === 'function') p.catch(() => {}); // autoplay geweigerd: foto eronder blijft staan
		}

		// Laag voor item i aanmaken (eenmalig) en bovenop leggen, net onder de overlay
		function maakLaag(i) {
			if (lagen[i]) return lagen[i];
			const item = lijst[i];
			let el;
			if (item.type === 'video') {
				el = document.createElement('video');
				el.muted = true;
				el.defaultMuted = true;
				el.playsInline = true;
				el.setAttribute('muted', '');
				el.setAttribute('playsinline', '');
				el.preload = 'auto';
				el.src = item.src;
				koppelVideo(el, i);
			} else {
				el = document.createElement('img');
				el.alt = '';
				el.decoding = 'async';
				el.src = item.src;
				el.classList.add('hero-laag-foto');
				el.style.setProperty('--hero-duur', ((item.duur || 6) + 2) + 's');
			}
			el.classList.add('hero-laag');
			el.setAttribute('aria-hidden', 'true');
			el.tabIndex = -1;
			hero.insertBefore(el, overlay);
			lagen[i] = el;
			return el;
		}

		function koppelVideo(v, i) {
			// 2,5 s voor het einde al overvloeien (geen bevroren laatste beeld)
			v.addEventListener('timeupdate', () => {
				if (i === huidig && v.duration && v.duration - v.currentTime < 2.5) volgende();
			});
			v.addEventListener('ended', () => { if (i === huidig) volgende(); });
			// Kapot of onleesbaar bestand: gewoon door naar het volgende item
			v.addEventListener('error', () => { if (i === huidig) volgende(); });
		}

		// Geen bewegend beeld gewenst: video vooraan weghalen en de eerste foto stil tonen
		if (minderBeweging || (navigator.connection && navigator.connection.saveData)) {
			if (lagen[0] && lagen[0].tagName === 'VIDEO') {
				lagen[0].pause();
				lagen[0].remove(); // stopt ook het downloaden
				const fi = lijst.findIndex(item => item.type === 'foto');
				if (fi >= 0) maakLaag(fi).classList.add('hero-laag-actief');
			}
			return;
		}
		if (lagen[0] && lagen[0].tagName === 'VIDEO') koppelVideo(lagen[0], 0);

		// Item i is net zichtbaar geworden: afspelen / timer zetten / volgende alvast laden
		function gestart(i) {
			const el = lagen[i];
			clearTimeout(fotoTimer);
			if (el.tagName === 'VIDEO') {
				if (inBeeld) speel(el);
			} else if (lijst.length > 1) {
				fotoTimer = setTimeout(volgende, Math.max(3, lijst[i].duur || 6) * 1000); // langer dan de overvloeier
			}
			if (lijst.length > 1) maakLaag((i + 1) % lijst.length);
		}

		function volgende() {
			if (lijst.length < 2 || bezig) return;
			if (!inBeeld) { wachtOpBeeld = true; return; } // niet wisselen terwijl niemand kijkt
			bezig = true;
			const oud = lagen[huidig];
			const ni = (huidig + 1) % lijst.length;
			const nieuw = maakLaag(ni);
			hero.insertBefore(nieuw, overlay); // bovenop: de oude blijft eronder vol zichtbaar, geen donkere dip
			if (nieuw.tagName === 'VIDEO') nieuw.currentTime = 0;
			void nieuw.offsetWidth; // beginstand vastleggen, anders slaat de browser de fade over
			nieuw.classList.add('hero-laag-actief');
			huidig = ni;
			gestart(ni);
			setTimeout(() => {
				oud.classList.remove('hero-laag-actief');
				if (oud.tagName === 'VIDEO') oud.pause();
				bezig = false;
			}, 2600); // iets langer dan de overvloeier in de CSS (2.5 s)
		}

		if ('IntersectionObserver' in window) {
			new IntersectionObserver(([e]) => {
				inBeeld = e.isIntersecting;
				const el = lagen[huidig];
				if (inBeeld) {
					if (el && el.tagName === 'VIDEO') speel(el);
					if (wachtOpBeeld) { wachtOpBeeld = false; volgende(); }
				} else if (el && el.tagName === 'VIDEO') {
					el.pause();
				}
			}).observe(hero);
		}

		gestart(0);
	})();

// Bedrag in Belgische notatie: 1234.5 -> 1.234,50
function bbPrijs(bedrag) {
	return Number(bedrag).toLocaleString('nl-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
