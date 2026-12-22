<?php require_once __DIR__ . '/config.php'; ?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voorwaarden & Privacy - Beam & Bass</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@100..125,600..800&family=Inter:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="css/stylesheet.css?v=<?php echo filemtime(__DIR__ . '/css/stylesheet.css'); ?>">
    <link rel="icon" type="image/jpeg" href="image/website-icon.jpg">
</head>
<body>
    <div class="fixed-background-logo"></div>
    <header>
        <nav class="navbar">
            <div class="nav-left">
                <a href="index.php" class="menu-link">&larr; Terug naar de website</a>
            </div>
        </nav>
    </header>

    <section class="active voorwaarden-pagina">
        <h1>Algemene voorwaarden &amp; privacy</h1>
        <p class="voorwaarden-bedrijf">Beam &amp; Bass<?php if (bb_gegeven_ingevuld(BB_ADRES)): ?> &mdash; <?php echo htmlspecialchars(BB_ADRES); ?><?php endif; ?><?php if (bb_gegeven_ingevuld(BB_ONDERNEMINGSNUMMER)): ?> &mdash; Ondernemingsnummer <?php echo htmlspecialchars(BB_ONDERNEMINGSNUMMER); ?> &mdash; Btw-nummer <?php echo htmlspecialchars(BB_BTW_NUMMER); ?><?php endif; ?></p>

        <h2 id="algemeen">1. Algemene Verhuurvoorwaarden</h2>
        <p>Bij het plaatsen van een reservatie via Beam &amp; Bass gaat de huurder akkoord met de afgesproken huurperiode. Annuleren kan kosteloos tot 7 dagen voor aanvang van het evenement. Bij annulatie binnen 7 dagen kunnen administratie- of reserveringskosten in rekening worden gebracht.</p>

        <h2 id="schade">2. Gebruik &amp; Schade</h2>
        <p>De verhuurde licht- en geluidsapparatuur wordt steeds in perfecte staat geleverd en getest. De huurder is gedurende de volledige huurperiode verantwoordelijk voor het materiaal. Bescherm de apparatuur tegen regen, vocht, extreme hitte en diefstal. Eventuele schade door onjuist gebruik of verlies wordt gefactureerd tegen herstel- of vervangingswaarde.</p>

        <h2 id="betaling">3. Betaling &amp; facturatie</h2>
        <p>Alle prijzen op de website zijn dagprijzen <strong>inclusief 21% BTW</strong>. Na je bestelling ontvang je een factuur met het verschuldigde bedrag. Betaling gebeurt via bankoverschrijving, uiterlijk 1 week vóór de start van de huurperiode, tenzij wij schriftelijk anders overeenkomen. Bij laattijdige betaling kunnen wij de levering opschorten.</p>

        <h2 id="privacy">4. Privacybeleid (GDPR)</h2>
        <p>Beam &amp; Bass respecteert jouw privacy. Persoonsgegevens (zoals naam, adres, e-mailadres, telefoonnummer en Wachtwoorden) die je invult bij registratie of bestelling worden uitsluitend gebruikt voor het verwerken van je huurcontract, levering en facturatie. Wij delen jouw gegevens nooit met derden voor commerciële doeleinden.</p>
    </section>
</body>
</html>