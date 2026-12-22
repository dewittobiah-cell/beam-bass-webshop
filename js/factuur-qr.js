// ============================================================================
// Factuur: betaal-QR-code (EPC / SEPA "scan en betaal") tekenen.
// De inhoud komt uit data-epc op #betaalQr (opgebouwd door bb_epc_qr_payload()
// in config.php). Bibliotheek: js/vendor/qrcode-generator-1.4.4.min.js (MIT).
// Extern script, zodat de CSP geen 'unsafe-inline' nodig heeft.
// ============================================================================
(function () {
    'use strict';
    var vak = document.getElementById('betaalQr');
    if (!vak || typeof qrcode !== 'function') return;

    var inhoud = vak.getAttribute('data-epc') || '';
    if (inhoud === '') return;

    // EPC versie 002 met tekenset 1 = UTF-8
    qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];

    // Foutcorrectie M is wat de EPC-richtlijn voorschrijft; type 0 = automatisch
    var qr = qrcode(0, 'M');
    qr.addData(inhoud, 'Byte');
    qr.make();
    vak.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 4, scalable: true });
})();
