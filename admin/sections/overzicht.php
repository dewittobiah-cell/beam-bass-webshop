<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<!-- SECTIE OVERZICHT: kerncijfers + komende verhuringen (startpagina) -->
<section id="overzicht"<?php echo admin_sectie_klasse('overzicht'); ?>>
    <h1>Overzicht</h1>

    <div class="kpi-grid">
        <?php if ($isVolledigeAdmin): ?>
        <div class="kpi">
            <span class="kpi-label">Omzet deze maand</span>
            <span class="kpi-waarde">€<?php echo number_format($overzicht['omzet_maand'], 2, ',', '.'); ?></span>
            <span class="kpi-sub">verhuringen die deze maand starten</span>
        </div>
        <div class="kpi">
            <span class="kpi-label">Omzet <?php echo date('Y'); ?></span>
            <span class="kpi-waarde">€<?php echo number_format($overzicht['omzet_jaar'], 2, ',', '.'); ?></span>
            <span class="kpi-sub">zonder geannuleerde bestellingen</span>
        </div>
        <?php endif; ?>
        <a class="kpi kpi-link" href="dashboard.php?section=bestellingen&amp;f_status=open&amp;f_verwerkt=0#bestellingen">
            <span class="kpi-label">Te verwerken</span>
            <span class="kpi-waarde<?php echo $overzicht['te_verwerken'] > 0 ? ' kpi-aandacht' : ''; ?>"><?php echo $overzicht['te_verwerken']; ?></span>
            <span class="kpi-sub">nog niet bevestigd</span>
        </a>
        <a class="kpi kpi-link" href="dashboard.php?section=bestellingen&amp;f_status=alle&amp;f_betaald=0#bestellingen">
            <span class="kpi-label">Niet betaald</span>
            <span class="kpi-waarde<?php echo $overzicht['onbetaald'] > 0 ? ' kpi-aandacht' : ''; ?>"><?php echo $overzicht['onbetaald']; ?></span>
            <span class="kpi-sub">openstaande betalingen</span>
        </a>
        <a class="kpi kpi-link" href="dashboard.php?section=bestellingen&amp;f_status=open#bestellingen">
            <span class="kpi-label">Te factureren</span>
            <span class="kpi-waarde<?php echo $overzicht['te_factureren'] > 0 ? ' kpi-aandacht' : ''; ?>"><?php echo $overzicht['te_factureren']; ?></span>
            <span class="kpi-sub">huurperiode voorbij, nog geen factuur</span>
        </a>
        <a class="kpi kpi-link" href="dashboard.php?section=wachtlijst#wachtlijst">
            <span class="kpi-label">Wachtlijst</span>
            <span class="kpi-waarde"><?php echo $wachtlijstWachtend; ?></span>
            <span class="kpi-sub">klanten wachten op voorraad</span>
        </a>
    </div>

    <h2>Verhuringen vandaag en de komende 14 dagen</h2>
    <?php if (empty($komendeVerhuringen)): ?>
        <p class="muted">Geen verhuringen gepland in de komende twee weken.</p>
    <?php else: ?>
        <table class="listtable">
            <thead>
                <tr>
                    <th>Huurperiode</th>
                    <th>Bestelling</th>
                    <th>Klant</th>
                    <th>Locatie</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($komendeVerhuringen as $kv): ?>
                    <?php $loopt = $kv['startdatum'] <= date('Y-m-d'); ?>
                    <tr<?php echo $loopt ? ' class="rij-lopend"' : ''; ?>>
                        <td>
                            <strong><?php echo date('d-m', strtotime($kv['startdatum'])); ?></strong> <?php echo htmlspecialchars(substr((string)$kv['tijd_van'], 0, 5)); ?>
                            &rarr; <?php echo date('d-m', strtotime($kv['einddatum'])); ?> <?php echo htmlspecialchars(substr((string)$kv['tijd_tot'], 0, 5)); ?>
                            <?php if ($loopt): ?><br><small class="accent">loopt nu</small><?php endif; ?>
                        </td>
                        <td><a href="dashboard.php?section=bestellingen&amp;f_status=alle&amp;f_huur=<?php echo htmlspecialchars($kv['startdatum']); ?>#order-<?php echo (int)$kv['id']; ?>">#<?php echo (int)$kv['id']; ?></a></td>
                        <td><?php echo htmlspecialchars($kv['klant_naam'] ?? '-'); ?></td>
                        <td><?php echo htmlspecialchars($kv['locatienaam']); ?><br><small class="muted"><?php echo htmlspecialchars($kv['locatieadres']); ?></small></td>
                        <td>
                            <?php echo $kv['verwerkt'] ? '<span class="status-ok">Verwerkt</span>' : '<span class="status-warn">Te verwerken</span>'; ?><br>
                            <?php echo $kv['betaald'] ? '<span class="status-ok">Betaald</span>' : '<span class="status-warn">Niet betaald</span>'; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
