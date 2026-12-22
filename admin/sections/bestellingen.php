<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<!-- SECTIE BESTELLINGEN: open bestellingen + archief (gefactureerd/geannuleerd) -->
<section id="bestellingen"<?php echo admin_sectie_klasse('bestellingen'); ?>>
    <h1>Bestellingen</h1>
    <p><a href="checklist.php" target="_blank" class="btn">Checklists komende bestellingen</a></p>

    <form method="GET" class="filterbalk">
        <input type="hidden" name="section" value="bestellingen">
        <div>
            <label>Weergave</label><br>
            <select name="f_status">
                <option value="open" <?php echo $filterStatus === 'open' ? 'selected' : ''; ?>>Openstaand (nog niet gefactureerd)</option>
                <option value="gefactureerd" <?php echo $filterStatus === 'gefactureerd' ? 'selected' : ''; ?>>Archief: gefactureerd</option>
                <option value="geannuleerd" <?php echo $filterStatus === 'geannuleerd' ? 'selected' : ''; ?>>Archief: geannuleerd</option>
                <option value="alle" <?php echo $filterStatus === 'alle' ? 'selected' : ''; ?>>Alle bestellingen</option>
            </select>
        </div>
        <div>
            <label>Klantnaam</label><br>
            <input type="text" name="f_naam" value="<?php echo htmlspecialchars($filterNaam); ?>" placeholder="Zoek op naam">
        </div>
        <div>
            <label>Huur op datum</label><br>
            <input type="date" name="f_huur" value="<?php echo htmlspecialchars($filterHuur); ?>" title="Bestellingen waarvan de huurperiode deze dag bevat">
        </div>
        <div>
            <label>Besteld op</label><br>
            <input type="date" name="f_datum" value="<?php echo htmlspecialchars($filterDatum); ?>">
        </div>
        <div>
            <label>Verwerkt</label><br>
            <select name="f_verwerkt">
                <option value="" <?php echo $filterVerwerkt === '' ? 'selected' : ''; ?>>Alle</option>
                <option value="1" <?php echo $filterVerwerkt === '1' ? 'selected' : ''; ?>>Ja</option>
                <option value="0" <?php echo $filterVerwerkt === '0' ? 'selected' : ''; ?>>Nee</option>
            </select>
        </div>
        <div>
            <label>Betaald</label><br>
            <select name="f_betaald">
                <option value="" <?php echo $filterBetaald === '' ? 'selected' : ''; ?>>Alle</option>
                <option value="1" <?php echo $filterBetaald === '1' ? 'selected' : ''; ?>>Ja</option>
                <option value="0" <?php echo $filterBetaald === '0' ? 'selected' : ''; ?>>Nee</option>
            </select>
        </div>
        <div>
            <label>Sorteren op</label><br>
            <select name="f_sort">
                <option value="huur" <?php echo $filterSort === 'huur' ? 'selected' : ''; ?>>Huurdatum (eerstvolgende eerst)</option>
                <option value="besteld" <?php echo $filterSort === 'besteld' ? 'selected' : ''; ?>>Besteldatum (nieuwste eerst)</option>
            </select>
        </div>
        <div>
            <label>Per pagina</label><br>
            <select name="per_page">
                <option value="25" <?php echo $perPage === '25' ? 'selected' : ''; ?>>25</option>
                <option value="50" <?php echo $perPage === '50' ? 'selected' : ''; ?>>50</option>
                <option value="100" <?php echo $perPage === '100' ? 'selected' : ''; ?>>100</option>
                <option value="alle" <?php echo $perPage === 'alle' ? 'selected' : ''; ?>>Alles</option>
            </select>
        </div>
        <div>
            <button type="submit">Filteren</button>
            <a href="dashboard.php?section=bestellingen#bestellingen" class="btn">Filters wissen</a>
        </div>
    </form>
    <p class="muted">
        <?php echo $totalOrders; ?> bestelling<?php echo $totalOrders === 1 ? '' : 'en'; ?> gevonden.
        <?php if (!$heeftGeannuleerd): ?>Annuleren kan pas na sql/soft_delete_annulatie_migratie.sql.<?php endif; ?>
    </p>

    <?php
    $ordersUrlParams = ['f_status' => $filterStatus, 'f_naam' => $filterNaam, 'f_huur' => $filterHuur, 'f_datum' => $filterDatum, 'f_verwerkt' => $filterVerwerkt, 'f_betaald' => $filterBetaald, 'f_sort' => $filterSort, 'per_page' => $perPage];
    $statusActie = 'dashboard.php?' . http_build_query(array_merge($ordersUrlParams, ['section' => 'bestellingen', 'page' => $page]));
    ?>
    <table class="listtable">
        <thead>
            <tr>
                <th>ID</th>
                <th>Huurperiode</th>
                <th>Klant</th>
                <th>Locatie</th>
                <th>Totaal</th>
                <th>Verwerkt</th>
                <th>Betaald</th>
                <th>Acties</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($orders)): ?>
                <tr><td colspan="8">Geen bestellingen gevonden.</td></tr>
            <?php endif; ?>
            <?php foreach ($orders as $order): ?>
            <?php
            $oid = (int)$order['id'];
            $geannuleerd = !empty($order['geannuleerd']);
            $huurdagen = rental_days($order['startdatum'], $order['einddatum'], $order['tijd_van'] ?? null, $order['tijd_tot'] ?? null);
            $formId = 'orderStatus_' . $oid;
            ?>
            <tr id="order-<?php echo $oid; ?>"<?php echo $geannuleerd ? ' class="rij-geannuleerd"' : ''; ?>>
                <td>#<?php echo $oid; ?><?php if ($geannuleerd): ?><br><span class="status-warn">Geannuleerd</span><?php elseif (!empty($order['gefactureerd'])): ?><br><span class="status-ok">Gefactureerd</span><?php endif; ?></td>
                <td>
                    <strong><?php echo date('d-m-Y', strtotime($order['startdatum'])); ?></strong> <?php echo htmlspecialchars(substr((string)$order['tijd_van'], 0, 5)); ?><br>
                    tot <?php echo date('d-m-Y', strtotime($order['einddatum'])); ?> <?php echo htmlspecialchars(substr((string)$order['tijd_tot'], 0, 5)); ?><br>
                    <small class="muted"><?php echo $huurdagen; ?> huurdag<?php echo $huurdagen === 1 ? '' : 'en'; ?> &middot; besteld <?php echo date('d-m-Y', strtotime($order['created_at'])); ?></small>
                </td>
                <td><?php echo htmlspecialchars($order['klant_naam'] ?? '-'); ?></td>
                <td><?php echo htmlspecialchars($order['locatienaam']); ?></td>
                <td>
                    €<?php echo number_format((float)$order['totaalprijs'], 2, ',', '.'); ?>
                    <?php if (!empty($order['kortingscode'])): ?><br><small class="muted">🎟️ <?php echo htmlspecialchars($order['kortingscode']); ?> (−€<?php echo number_format((float)($order['korting_bedrag'] ?? 0), 2, ',', '.'); ?>)</small><?php endif; ?>
                </td>
                <td class="center">
                    <input type="checkbox" name="verwerkt" form="<?php echo $formId; ?>" data-bb-change="requestSubmitOrderStatus" <?php echo $order['verwerkt'] ? 'checked' : ''; ?> <?php echo $geannuleerd ? 'disabled' : ''; ?> aria-label="Verwerkt">
                </td>
                <td class="center">
                    <input type="checkbox" name="betaald" form="<?php echo $formId; ?>" data-bb-change="requestSubmitOrderStatus" <?php echo $order['betaald'] ? 'checked' : ''; ?> <?php echo $geannuleerd ? 'disabled' : ''; ?> aria-label="Betaald">
                </td>
                <td>
                    <form id="<?php echo $formId; ?>" method="POST" action="<?php echo htmlspecialchars($statusActie); ?>" class="inline-form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                        <button type="submit" name="update_order_status" value="1" class="bb-verborgen-knop" tabindex="-1" aria-hidden="true">Opslaan</button>
                    </form>
                    <a href="factuur.php?id=<?php echo $oid; ?>" target="_blank" class="btn">Factuur</a>
                    <a href="checklist.php?id=<?php echo $oid; ?>" target="_blank" class="btn">Checklist</a>
                    <?php
                    $artikelTekst = implode(', ', array_map(fn($r) => $r['naam'] . ' ×' . (int)$r['aantal'], $orderItemsAdmin[$oid] ?? []));
                    $gcalUrlAdmin = build_google_calendar_url(
                        'Beam & Bass Verhuur - ' . ($order['klant_naam'] ?? ''),
                        $order['startdatum'],
                        $order['einddatum'],
                        ($order['tijd_van'] ?? '') !== '' ? $order['tijd_van'] : null,
                        ($order['tijd_tot'] ?? '') !== '' ? $order['tijd_tot'] : null,
                        trim(($order['locatienaam'] ?? '') . ', ' . ($order['locatieadres'] ?? '')),
                        "Bestelling #$oid\nKlant: " . ($order['klant_naam'] ?? '') . ' ' . ($order['klant_telefoon'] ?? '') . "\nArtikelen: $artikelTekst"
                    );
                    ?>
                    <?php if ($gcalUrlAdmin !== '' && !$geannuleerd): ?>
                        <a href="<?php echo htmlspecialchars($gcalUrlAdmin); ?>" target="_blank" rel="noopener" class="btn">📅 Agenda</a>
                    <?php endif; ?>
                    <?php if ($heeftGeannuleerd && !$geannuleerd): ?>
                        <form method="POST" action="dashboard.php?section=bestellingen" class="inline-form" data-bb-confirm="Bestelling #<?php echo $oid; ?> annuleren? De producten komen dan weer vrij in deze periode.">
                            <?php echo csrf_field(); ?>
                            <label class="klein"><input type="checkbox" name="mail_klant" value="1" checked> klant mailen</label>
                            <button type="submit" name="cancel_order" value="<?php echo $oid; ?>" class="btn-delete">Annuleren</button>
                        </form>
                    <?php elseif ($heeftGeannuleerd && $geannuleerd): ?>
                        <form method="POST" action="dashboard.php?section=bestellingen" class="inline-form" data-bb-confirm="Annulatie van #<?php echo $oid; ?> ongedaan maken? Controleer eerst of de producten nog beschikbaar zijn.">
                            <?php echo csrf_field(); ?>
                            <button type="submit" name="herstel_order" value="<?php echo $oid; ?>" class="btn">Annulatie ongedaan maken</button>
                        </form>
                    <?php endif; ?>

                    <details class="order-details">
                        <summary>Details</summary>
                        <div class="order-details-body">
                            <p>
                                <strong>Klant:</strong> <?php echo htmlspecialchars($order['klant_naam'] ?? '-'); ?><br>
                                <?php if (!empty($order['klant_email'])): ?><strong>E-mail:</strong> <a href="mailto:<?php echo htmlspecialchars($order['klant_email']); ?>"><?php echo htmlspecialchars($order['klant_email']); ?></a><br><?php endif; ?>
                                <?php if (!empty($order['klant_telefoon'])): ?><strong>GSM:</strong> <a href="tel:<?php echo htmlspecialchars(preg_replace('/[^0-9+]/', '', $order['klant_telefoon'])); ?>"><?php echo htmlspecialchars($order['klant_telefoon']); ?></a><br><?php endif; ?>
                                <strong>Locatie:</strong> <?php echo htmlspecialchars($order['locatienaam']); ?>, <?php echo htmlspecialchars($order['locatieadres']); ?>
                            </p>
                            <table class="mini-tabel">
                                <?php foreach (($orderItemsAdmin[$oid] ?? []) as $regel): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($regel['naam']); ?></td>
                                        <td>× <?php echo (int)$regel['aantal']; ?></td>
                                        <td>€<?php echo number_format((float)$regel['prijs_per_stuk'], 2, ',', '.'); ?> / dag</td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                            <?php if (trim((string)($order['opmerkingen'] ?? '')) !== ''): ?>
                                <p><strong>Opmerkingen:</strong><br><?php echo nl2br(htmlspecialchars($order['opmerkingen'])); ?></p>
                            <?php endif; ?>
                            <?php if (!empty($order['spotify_playlist'])): ?>
                                <p><strong>Spotify-playlist:</strong> <a href="<?php echo htmlspecialchars($order['spotify_playlist']); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($order['spotify_playlist']); ?></a></p>
                            <?php endif; ?>
                        </div>
                    </details>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ($perPage !== 'alle' && $totalPages > 1): ?>
    <div class="pagination">
        <?php if ($page > 1): ?>
            <a href="<?php echo admin_page_url('bestellingen', $ordersUrlParams, $page - 1); ?>" class="btn">‹ Vorige</a>
        <?php endif; ?>
        <?php foreach (admin_page_range($page, $totalPages) as $p): ?>
            <?php if ($p === '...'): ?>
                <span>…</span>
            <?php elseif ($p === $page): ?>
                <strong class="pagina-huidig"><?php echo $p; ?></strong>
            <?php else: ?>
                <a href="<?php echo admin_page_url('bestellingen', $ordersUrlParams, $p); ?>" class="btn"><?php echo $p; ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if ($page < $totalPages): ?>
            <a href="<?php echo admin_page_url('bestellingen', $ordersUrlParams, $page + 1); ?>" class="btn">Volgende ›</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</section>
