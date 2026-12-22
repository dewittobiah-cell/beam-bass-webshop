<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<!-- SECTIE NIEUWSBRIEF (enkel volledige admin) -->
<?php if ($isVolledigeAdmin): ?>
<section id="nieuwsbrief"<?php echo admin_sectie_klasse('nieuwsbrief'); ?>>
    <h1>Nieuwsbrief</h1>
    <p class="st-1">
        Verstuur een nieuwsbrief naar alle actieve inschrijvers (<?php echo $totalActief; ?> actief).
        Abonnees schrijven zichzelf in via de footer van de website.
    </p>

    <?php echo $nieuwsbriefMessage; ?>
    <?php if ($subscribersFout !== ''): ?>
        <p class="st-28"><?php echo htmlspecialchars($subscribersFout); ?></p>
    <?php endif; ?>

    <div class="form-section st-34">
        <h3>Nieuwsbrief opstellen &amp; verzenden</h3>
        <form method="POST" action="dashboard.php?section=nieuwsbrief#nieuwsbrief">
            <?php echo csrf_field(); ?>
            <div class="st-35">
                <label>Onderwerp</label><br>
                <input type="text" name="nl_onderwerp" maxlength="200" required class="st-36" placeholder="bv. Nieuwe apparatuur vanaf deze zomer!">
            </div>
            <div class="st-35">
                <label>Bericht</label><br>
                <textarea name="nl_bericht" required rows="8" class="st-37" placeholder="Schrijf hier je nieuwsbrief..."></textarea>
            </div>
            <button type="submit" name="send_newsletter" class="btn-add" data-bb-action="confirm" data-bb-msg="Nieuwsbrief versturen naar alle actieve inschrijvers?">Verstuur naar alle abonnees</button>
        </form>
    </div>

    <h3>Inschrijvers (<?php echo count($subscribers); ?> totaal, <?php echo $totalActief; ?> actief)</h3>
    <table class="listtable">
        <thead>
            <tr>
                <th>ID</th>
                <th>E-mailadres</th>
                <th>Aangemeld op</th>
                <th>Status</th>
                <th>Acties</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($subscribers)): ?>
                <tr><td colspan="5">Nog geen inschrijvingen.</td></tr>
            <?php endif; ?>
            <?php foreach ($subscribers as $sub): ?>
                <tr>
                    <td>#<?php echo (int)$sub['id']; ?></td>
                    <td><?php echo htmlspecialchars($sub['email']); ?></td>
                    <td><?php echo date('d-m-Y H:i', strtotime($sub['aangemeld_op'])); ?></td>
                    <td>
                        <?php if (isset($sub['bevestigd']) && !(int)$sub['bevestigd']): ?>
                            <span class="st-39">Wacht op bevestiging</span>
                        <?php else: ?>
                            <?php echo $sub['actief']
                                ? '<span class="st-38">Actief</span>'
                                : '<span class="st-39">Uitgeschreven</span>'; ?>
                        <?php endif; ?>
                    </td>
                    <td class="st-40">
                        <form method="POST" action="dashboard.php?section=nieuwsbrief" class="st-4">
                            <?php echo csrf_field(); ?>
                            <button type="submit" name="toggle_subscriber" value="<?php echo (int)$sub['id']; ?>" class="btn"><?php echo $sub['actief'] ? 'Uitschrijven' : 'Activeren'; ?></button>
                        </form>
                        <form method="POST" action="dashboard.php?section=nieuwsbrief" class="st-4" data-bb-confirm="Deze inschrijver verwijderen? Het e-mailadres wordt gewist.">
                            <?php echo csrf_field(); ?>
                            <button type="submit" name="delete_subscriber" value="<?php echo (int)$sub['id']; ?>" class="btn-delete">Verwijder</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>
