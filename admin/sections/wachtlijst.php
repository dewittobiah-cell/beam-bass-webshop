<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<!-- SECTIE WACHTLIJST: klanten die op een uitverkocht product wachten -->
<section id="wachtlijst"<?php echo admin_sectie_klasse('wachtlijst'); ?>>
    <h1>Wachtlijst</h1>
    <p class="muted">
        Bezoekers die bij een uitverkocht product hun e-mailadres achterlieten. Zodra je in Producten de voorraad
        van 0 naar meer zet, krijgen ze automatisch een mail. Je kan ook hieronder manueel verwittigen.
    </p>
    <?php if ($wachtlijstFout !== ''): ?>
        <?php echo admin_fout($wachtlijstFout); ?>
    <?php elseif (!$heeftWachtlijstGemeld): ?>
        <?php echo admin_let_op('De kolom notified ontbreekt in stock_waitlist: verwittigen is pas mogelijk na sql/waitlist_nieuwsbrief_migratie.sql.'); ?>
    <?php endif; ?>

    <?php if (empty($wachtlijst)): ?>
        <p>Er staat niemand op de wachtlijst.</p>
    <?php else: ?>
        <?php
        // Per product groeperen
        $wachtPerProduct = [];
        foreach ($wachtlijst as $w) {
            $wachtPerProduct[(int)$w['product_id']]['naam'] = $w['product_naam'];
            $wachtPerProduct[(int)$w['product_id']]['voorraad'] = (int)$w['voorraad'];
            $wachtPerProduct[(int)$w['product_id']]['rijen'][] = $w;
        }
        ?>
        <?php foreach ($wachtPerProduct as $pid => $groep): ?>
            <?php $wachtend = count(array_filter($groep['rijen'], fn($r) => empty($r['notified']) && !empty($r['bevestigd']))); ?>
            <div class="kaart">
                <div class="kaart-kop">
                    <strong><?php echo htmlspecialchars($groep['naam']); ?></strong>
                    <span class="muted">voorraad: <?php echo $groep['voorraad']; ?> &middot; <?php echo $wachtend; ?> wachtend</span>
                    <?php if ($wachtend > 0 && $groep['voorraad'] > 0 && $heeftWachtlijstGemeld): ?>
                        <form method="POST" action="dashboard.php?section=wachtlijst" class="inline-form" data-bb-confirm="Alle <?php echo $wachtend; ?> wachtende(n) nu mailen dat dit product beschikbaar is?">
                            <?php echo csrf_field(); ?>
                            <button type="submit" name="waitlist_notify" value="<?php echo (int)$pid; ?>" class="btn-add">Nu verwittigen</button>
                        </form>
                    <?php elseif ($wachtend > 0): ?>
                        <span class="muted">(verwittigen kan zodra er voorraad is)</span>
                    <?php endif; ?>
                </div>
                <table class="listtable">
                    <thead><tr><th>E-mailadres</th><th>Ingeschreven op</th><th>Status</th><th>Actie</th></tr></thead>
                    <tbody>
                        <?php foreach ($groep['rijen'] as $r): ?>
                            <tr>
                                <td><a href="mailto:<?php echo htmlspecialchars($r['email']); ?>"><?php echo htmlspecialchars($r['email']); ?></a></td>
                                <td><?php echo date('d-m-Y H:i', strtotime($r['aangemaakt_op'])); ?></td>
                                <td><?php
                                    if (empty($r['bevestigd'])) {
                                        echo '<span class="muted">Wacht op bevestiging per mail</span>';
                                    } else {
                                        echo empty($r['notified']) ? '<span class="status-warn">Wacht</span>' : '<span class="status-ok">Verwittigd / afgehandeld</span>';
                                    }
                                ?></td>
                                <td>
                                    <?php if (empty($r['notified']) && !empty($r['bevestigd']) && $heeftWachtlijstGemeld): ?>
                                        <form method="POST" action="dashboard.php?section=wachtlijst" class="inline-form">
                                            <?php echo csrf_field(); ?>
                                            <button type="submit" name="waitlist_done" value="<?php echo (int)$r['id']; ?>" class="btn">Afgehandeld</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
