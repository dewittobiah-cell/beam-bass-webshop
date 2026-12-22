// ============================================================================
// admin/beveiliging.php: QR-code voor de authenticator-app (otpauth://-link uit
// data-otpauth op #totpQr). Bibliotheek: js/vendor/qrcode-generator-1.4.4.min.js.
// Extern script, zodat de CSP geen 'unsafe-inline' nodig heeft.
// ============================================================================
(function () {
    'use strict';
    var vak = document.getElementById('totpQr');
    if (!vak || typeof qrcode !== 'function') return;

    var inhoud = vak.getAttribute('data-otpauth') || '';
    if (inhoud === '') return;

    var qr = qrcode(0, 'M');
    qr.addData(inhoud, 'Byte');
    qr.make();
    vak.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
})();
