<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<section id="faq"<?php echo admin_sectie_klasse('faq'); ?>>
    <h1>FAQ: vragen van bezoekers</h1>
    <p>Bezoekers stellen hun vraag onderaan de FAQ op de pagina Huren. Typ een antwoord en vink "Op website" aan om de vraag met antwoord in de FAQ te zetten. Een vraag zonder antwoord komt nooit op de website.</p>
    <?php if ($allFaqVragen === null): ?>
        <p class="msg msg-waarschuwing">Voer eerst sql/faq_en_pakketpersonen_migratie.sql uit (tabel faq_vragen ontbreekt).</p>
    <?php elseif (empty($allFaqVragen)): ?>
        <p>Er zijn nog geen vragen binnengekomen.</p>
    <?php else: ?>
        <table class="listtable faq-tabel">
            <thead>
                <tr>
                    <th>Gesteld</th>
                    <th>Vraag</th>
                    <th>Antwoord</th>
                    <th>Op website</th>
                    <th>Acties</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($allFaqVragen as $faq): $faqFormId = 'faq-form-' . (int)$faq['id']; ?>
                    <tr>
                        <td>
                            <?php echo htmlspecialchars($faq['naam'] ?? 'Anoniem'); ?><br>
                            <small><?php echo date('d/m/Y H:i', strtotime($faq['aangemaakt_op'])); ?></small><br>
                            <?php echo (string)$faq['antwoord'] === '' ? '<span class="st-71">Onbeantwoord</span>' : '<span class="st-70">Beantwoord</span>'; ?>
                        </td>
                        <td><textarea name="faq_vraag" form="<?php echo $faqFormId; ?>" maxlength="500" required aria-label="Vraag"><?php echo htmlspecialchars($faq['vraag']); ?></textarea></td>
                        <td><textarea name="faq_antwoord" form="<?php echo $faqFormId; ?>" maxlength="3000" placeholder="Typ hier je antwoord" aria-label="Antwoord"><?php echo htmlspecialchars((string)$faq['antwoord']); ?></textarea></td>
                        <td><input type="checkbox" name="faq_zichtbaar" value="1" form="<?php echo $faqFormId; ?>" aria-label="Op website tonen"<?php echo $faq['zichtbaar'] ? ' checked' : ''; ?>></td>
                        <td class="st-72">
                            <form method="POST" id="<?php echo $faqFormId; ?>" class="st-4">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="faq_id" value="<?php echo (int)$faq['id']; ?>">
                                <button type="submit" name="faq_action" value="opslaan" class="btn-add">Opslaan</button>
                            </form>
                            <form method="POST" class="st-4" data-bb-confirm="Vraag verwijderen?">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="faq_id" value="<?php echo (int)$faq['id']; ?>">
                                <button type="submit" name="faq_action" value="delete" class="btn-delete">✕ Verwijderen</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
