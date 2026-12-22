<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<?php if ($isVolledigeAdmin): ?>
<section id="klanten"<?php echo admin_sectie_klasse('klanten'); ?>>
	<h1>Geregistreerde Klanten</h1>

	<form method="GET" class="st-24">
		<input type="hidden" name="section" value="klanten">
		<div>
			<label>Naam</label><br>
			<input type="text" name="k_naam" value="<?php echo htmlspecialchars($filterKlantNaam); ?>" placeholder="Zoek op naam">
		</div>
		<div>
			<label>Gemeente</label><br>
			<input type="text" name="k_gemeente" value="<?php echo htmlspecialchars($filterKlantGemeente); ?>" placeholder="Zoek op gemeente">
		</div>
		<div>
			<label>Klant sinds</label><br>
			<input type="date" name="k_datum" value="<?php echo htmlspecialchars($filterKlantDatum); ?>">
		</div>
		<div>
			<label>Per pagina</label><br>
			<select name="k_per_page">
				<option value="25" <?php echo $perPageKlant === '25' ? 'selected' : ''; ?>>25</option>
				<option value="50" <?php echo $perPageKlant === '50' ? 'selected' : ''; ?>>50</option>
				<option value="100" <?php echo $perPageKlant === '100' ? 'selected' : ''; ?>>100</option>
				<option value="alle" <?php echo $perPageKlant === 'alle' ? 'selected' : ''; ?>>Alles</option>
			</select>
		</div>
		<div>
			<button type="submit">Filteren</button>
			<a href="dashboard.php?section=klanten#klanten" class="btn">Filters wissen</a>
		</div>
	</form>
	<p class="st-1">
		<?php echo $totalKlanten; ?> klant<?php echo $totalKlanten === 1 ? '' : 'en'; ?> gevonden.
	</p>

	<table class="listtable">
		<thead>
			<tr>
				<th>ID</th>
				<th>Naam</th>
				<th>E-mail</th>
				<th>GSM-nummer</th>
				<th>Straatnaam</th>
				<th>Huisnummer</th>
				<th>Postcode</th>
				<th>Stad/Gemeente</th>
				<th>Klant sinds</th>
				<th>Acties</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($klanten as $klant): ?>
			<tr>
				<td>#<?php echo $klant['id']; ?></td>
				<td><?php echo htmlspecialchars($klant['naam']); ?></td>
				<td><?php echo htmlspecialchars($klant['email']); ?></td>
				<td><?php echo htmlspecialchars($klant['telefoon']); ?></td>
				<td><?php echo htmlspecialchars($klant['straatnaam']); ?></td>
				<td><?php echo htmlspecialchars($klant['straatnummer']); ?></td>
				<td><?php echo htmlspecialchars($klant['postcode']); ?></td>
				<td><?php echo htmlspecialchars($klant['gemeente']); ?></td>					
				<td><?php echo date('d-m-Y', strtotime($klant['created_at'])); ?></td>
				<td>
					<a href="bestellingen_klant.php?id=<?php echo (int)$klant['id']; ?>">Bestellingen bekijken</a>
				</td>
			</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php
	$klantenUrlParams = ['k_naam' => $filterKlantNaam, 'k_gemeente' => $filterKlantGemeente, 'k_datum' => $filterKlantDatum, 'k_per_page' => $perPageKlant];
	?>
	<?php if ($perPageKlant !== 'alle' && $totalPagesKlant > 1): ?>
	<div class="pagination st-25">
		<?php if ($pageKlant > 1): ?>
			<a href="<?php echo admin_page_url('klanten', $klantenUrlParams, $pageKlant - 1, 'k_page'); ?>" class="btn">‹ Vorige</a>
		<?php endif; ?>

		<?php foreach (admin_page_range($pageKlant, $totalPagesKlant) as $p): ?>
			<?php if ($p === '...'): ?>
				<span class="st-26">…</span>
			<?php elseif ($p === $pageKlant): ?>
				<strong class="st-27"><?php echo $p; ?></strong>
			<?php else: ?>
				<a href="<?php echo admin_page_url('klanten', $klantenUrlParams, $p, 'k_page'); ?>" class="btn"><?php echo $p; ?></a>
			<?php endif; ?>
		<?php endforeach; ?>

		<?php if ($pageKlant < $totalPagesKlant): ?>
			<a href="<?php echo admin_page_url('klanten', $klantenUrlParams, $pageKlant + 1, 'k_page'); ?>" class="btn">Volgende ›</a>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</section>
<?php endif; ?>
