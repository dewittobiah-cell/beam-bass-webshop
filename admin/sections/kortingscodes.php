<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<!-- SECTIE KORTINGSCODES (enkel volledige admin) -->
<?php if ($isVolledigeAdmin): ?>
<section id="kortingscodes"<?php echo admin_sectie_klasse('kortingscodes'); ?>>
    <h1>Kortingscodes</h1>
    <?php if ($kortingscodesFout !== ''): ?>
        <p class="st-28"><?php echo htmlspecialchars($kortingscodesFout); ?></p>
    <?php endif; ?>

    <form method="POST" action="dashboard.php?section=kortingscodes#kortingscodes" class="st-29">
        <?php echo csrf_field(); ?>
        <div>
            <label>Code</label><br>
            <input type="text" name="korting_code" maxlength="50" required placeholder="bv. FUIF20" class="st-30">
        </div>
        <div>
            <label>Type korting</label><br>
            <select name="korting_type">
                <option value="percentage">Percentage (%)</option>
                <option value="bedrag">Vast bedrag (€)</option>
            </select>
        </div>
        <div>
            <label>Hoeveelheid korting</label><br>
            <input type="number" name="korting_waarde" step="0.01" min="0.01" required placeholder="bv. 15">
        </div>
        <div>
            <label>Geldig van</label><br>
            <input type="date" name="geldig_van" required>
        </div>
        <div>
            <label>Geldig tot</label><br>
            <input type="date" name="geldig_tot" required>
        </div>
        <div>
            <label>Status</label><br>
            <label class="st-31"><input type="checkbox" name="korting_actief" checked> Direct actief</label>
        </div>
        <div>
            <button type="submit" name="add_discount" class="btn">Code toevoegen</button>
        </div>
    </form>

    <table class="listtable">
        <thead>
            <tr>
                <th>Code</th>
                <th>Korting</th>
                <th>Actieve periode</th>
                <th>Status</th>
                <th>Actie</th>
            </tr>
        </thead>
        <tbody>
            <?php $vandaag = date('Y-m-d'); ?>
            <?php foreach ($kortingscodes as $kc): ?>
                <?php
                if (!$kc['actief']) {
                    $kcStatus = 'Uitgeschakeld';
                    $kcKleur = 'kc-uit';
                } elseif ($kc['geldig_van'] > $vandaag) {
                    $kcStatus = 'Gepland';
                    $kcKleur = 'kc-gepland';
                } elseif ($kc['geldig_tot'] < $vandaag) {
                    $kcStatus = 'Verlopen';
                    $kcKleur = 'kc-verlopen';
                } else {
                    $kcStatus = 'Actief';
                    $kcKleur = 'kc-actief';
                }
                ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($kc['code']); ?></strong></td>
                    <td><?php echo $kc['korting_type'] === 'percentage' ? ((float)$kc['korting_waarde'] + 0) . '%' : '€' . number_format((float)$kc['korting_waarde'], 2, ',', '.'); ?></td>
                    <td><?php echo date('d-m-Y', strtotime($kc['geldig_van'])) . ' t/m ' . date('d-m-Y', strtotime($kc['geldig_tot'])); ?></td>
                    <td><span class="kc-status <?php echo $kcKleur; ?>"><?php echo htmlspecialchars($kcStatus); ?></span></td>
                    <td>
                        <form method="POST" action="dashboard.php?section=kortingscodes" class="st-32">
                            <?php echo csrf_field(); ?>
                            <button type="submit" name="toggle_discount" value="<?php echo (int)$kc['id']; ?>" class="btn"><?php echo $kc['actief'] ? 'Uitschakelen' : 'Activeren'; ?></button>
                        </form>
                        <form method="POST" action="dashboard.php?section=kortingscodes" class="st-32" data-bb-confirm="Kortingscode <?php echo htmlspecialchars($kc['code'], ENT_QUOTES); ?> verwijderen?">
                            <?php echo csrf_field(); ?>
                            <button type="submit" name="delete_discount" value="<?php echo (int)$kc['id']; ?>" class="btn st-33">Verwijderen</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($kortingscodes)): ?>
                <tr><td colspan="5">Nog geen kortingscodes aangemaakt.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>
