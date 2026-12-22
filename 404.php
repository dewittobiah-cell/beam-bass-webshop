<?php http_response_code(404); ?>
<!DOCTYPE html>
<html lang="nl-BE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - Pagina niet gevonden - Beam &amp; Bass</title>
    <link rel="icon" type="image/jpeg" href="/webshop/image/website-icon.jpg">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@100..125,600..800&family=Inter:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="/webshop/css/stylesheet.css?v=<?php echo filemtime(__DIR__ . '/css/stylesheet.css'); ?>">
</head>
<body>
    <div class="fixed-background-logo"></div>
    <section class="active pagina-404">
        <h1>404 — Pagina niet gevonden</h1>
        <p>Deze pagina bestaat niet (meer). Ga terug naar de homepagina om ons aanbod te bekijken.</p>
        <p><a href="/webshop/index.php" class="btn-gold btn-404">Terug naar home</a></p>
    </section>
</body>
</html>
