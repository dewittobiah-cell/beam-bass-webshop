<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<section id="blokkeringen"<?php echo admin_sectie_klasse('blokkeringen'); ?>>
	<h1>Blokkeringen</h1>
	<p class="st-1">
		Een geblokkeerd artikel kan in de gekozen periode niet gehuurd worden (volledige voorraad).
		Bestaande bestellingen in die periode worden niet geannuleerd.
	</p>

	<?php echo $blockMessage; ?>

	<div class="form-section">
		<h3>Nieuwe blokkering</h3>
		<form method="POST" action="dashboard.php?section=blokkeringen" class="st-2">
			<?php echo csrf_field(); ?>
			<div>
				<label>Artikel</label><br>
				<select name="product_id" required>
					<option value="">-- Kies een artikel --</option>
					<?php foreach ($blockProducts as $bp): ?>
					<option value="<?php echo (int)$bp['id']; ?>"><?php echo htmlspecialchars($bp['naam']); ?> (#<?php echo (int)$bp['id']; ?>)</option>
					<?php endforeach; ?>
				</select>
			</div>
			<div>
				<label>Van</label><br>
				<input type="date" name="startdatum" required>
			</div>
			<div>
				<label>Tot en met</label><br>
				<input type="date" name="einddatum" required>
			</div>
			<div>
				<label>Reden (optioneel)</label><br>
				<input type="text" name="reden" maxlength="255" placeholder="bv. in herstelling" class="st-3">
			</div>
			<div>
				<button type="submit" name="add_block" class="btn-add">Blokkeren</button>
			</div>
		</form>
	</div>

	<h3>Lopende en komende blokkeringen</h3>
	<table class="listtable">
		<thead>
			<tr>
				<th>Artikel</th>
				<th>Van</th>
				<th>Tot en met</th>
				<th>Reden</th>
				<th>Acties</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($blocks)): ?>
			<tr><td colspan="5">Geen lopende of komende blokkeringen.</td></tr>
			<?php endif; ?>
			<?php foreach ($blocks as $b): ?>
			<tr>
				<td><?php echo htmlspecialchars($b['naam']); ?></td>
				<td><?php echo date('d-m-Y', strtotime($b['startdatum'])); ?></td>
				<td><?php echo date('d-m-Y', strtotime($b['einddatum'])); ?></td>
				<td><?php echo htmlspecialchars($b['reden'] ?? ''); ?></td>
				<td>
					<form method="POST" action="dashboard.php?section=blokkeringen" class="st-4">
						<?php echo csrf_field(); ?>
						<button type="submit" name="delete_block" value="<?php echo (int)$b['id']; ?>" class="btn-delete" data-bb-action="confirm" data-bb-msg="Blokkering verwijderen?">Verwijder</button>
					</form>
				</td>
			</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</section>
