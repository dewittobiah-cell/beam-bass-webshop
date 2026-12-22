<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<section id="reviews"<?php echo admin_sectie_klasse('reviews'); ?>>
    <h1>Reviews Beheren</h1>
    <?php if (empty($allReviews)): ?>
        <p>Er zijn nog geen reviews ingezonden.</p>
    <?php else: ?>
        <table class="listtable">
            <thead>
                <tr>
                    <th>Klant</th>
                    <th>Score</th>
                    <th>Bericht</th>
                    <th>Status</th>
                    <th>Acties</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($allReviews as $rev): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($rev['klant_naam']); ?></td>
                        <td class="st-69"><?php echo str_repeat('★', (int)$rev['sterren']); ?></td>
                        <td><?php echo htmlspecialchars($rev['bericht']); ?></td>
                        <td>
                            <?php echo $rev['goedgekeurd'] ? '<span class="st-70">Zichtbaar</span>' : '<span class="st-71">Wacht op goedkeuring</span>'; ?>
                        </td>
                        <td class="st-72">
                            <?php if (!$rev['goedgekeurd']): ?>
                                <form method="POST" class="st-4">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="review_id" value="<?php echo (int)$rev['id']; ?>">
                                    <button type="submit" name="review_action" value="approve" class="btn-add">✓ Goedkeuren</button>
                                </form>
                            <?php endif; ?>
                            <form method="POST" class="st-4" data-bb-confirm="Review verwijderen?">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="review_id" value="<?php echo (int)$rev['id']; ?>">
                                <button type="submit" name="review_action" value="delete" class="btn-delete">✕ Verwijderen</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
