<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<?php if ($isVolledigeAdmin): ?>
<!-- SECTIE PRODUCTEN (enkel admin) -->
<section id="products"<?php echo admin_sectie_klasse('products'); ?>>
	<div class="container">
		<h1>Productbeheer</h1>
		<hr>

		<div class="form-section">
			<h3>Nieuw product toevoegen</h3>
			<form method="POST" action="dashboard.php?section=products" enctype="multipart/form-data" class="filterbalk">
				<?php echo csrf_field(); ?>
				<input type="text" name="naam" placeholder="Naam product" maxlength="150" class="breed" required>
				<textarea name="beschrijving" placeholder="Beschrijving" class="breed"></textarea>
				<input type="number" step="0.01" min="0" name="prijs" placeholder="Dagprijs (€)" required>
				<input type="number" min="0" step="1" name="stock" placeholder="Voorraad" required>
				<input type="file" name="product_foto" accept="image/jpeg,image/png,image/gif,image/webp" title="Productfoto (optioneel, wordt automatisch verkleind)">
				<select name="type_id" aria-label="Categorie" required>
					<?php echo admin_type_opties($productTypes); ?>
				</select>
				<select name="visual_role">
					<?php echo admin_rol_opties(''); ?>
				</select>
				<label class="klein">
					<input type="checkbox" name="weergeven" value="1"> Weergeven bij uitverkocht
				</label>
				<button type="submit" name="add_product" class="btn-add">Toevoegen</button>
			</form>
		</div>

		<form method="GET" class="filterbalk">
			<input type="hidden" name="section" value="products">
			<div>
				<label>Naam</label><br>
				<input type="text" name="p_naam" value="<?php echo htmlspecialchars($filterProdNaam); ?>" placeholder="Zoek op naam">
			</div>
			<div>
				<label>Voorraad</label><br>
				<select name="p_voorraad">
					<option value="" <?php echo $filterProdVoorraad === '' ? 'selected' : ''; ?>>Alle</option>
					<option value="op_voorraad" <?php echo $filterProdVoorraad === 'op_voorraad' ? 'selected' : ''; ?>>Op voorraad</option>
					<option value="uitverkocht" <?php echo $filterProdVoorraad === 'uitverkocht' ? 'selected' : ''; ?>>Uitverkocht</option>
				</select>
			</div>
			<?php if ($heeftProductVerwijderd): ?>
			<div>
				<label>Toon</label><br>
				<select name="p_toon">
					<option value="" <?php echo !$filterProdVerwijderd ? 'selected' : ''; ?>>Actieve producten</option>
					<option value="verwijderd" <?php echo $filterProdVerwijderd ? 'selected' : ''; ?>>Verwijderde producten</option>
				</select>
			</div>
			<?php endif; ?>
			<div>
				<label>Per pagina</label><br>
				<select name="p_per_page">
					<option value="25" <?php echo $perPageProd === '25' ? 'selected' : ''; ?>>25</option>
					<option value="50" <?php echo $perPageProd === '50' ? 'selected' : ''; ?>>50</option>
					<option value="100" <?php echo $perPageProd === '100' ? 'selected' : ''; ?>>100</option>
					<option value="alle" <?php echo $perPageProd === 'alle' ? 'selected' : ''; ?>>Alles</option>
				</select>
			</div>
			<div>
				<button type="submit">Filteren</button>
				<a href="dashboard.php?section=products#products" class="btn">Filters wissen</a>
			</div>
		</form>
		<p class="muted">
			<?php echo $totalProducts; ?> product<?php echo $totalProducts === 1 ? '' : 'en'; ?> gevonden.
			<?php if (!$heeftProductVerwijderd): ?>Producten verwijderen kan pas na sql/soft_delete_annulatie_migratie.sql.<?php endif; ?>
		</p>

		<div class="tabel-wrap">
		<table class="producttable">
			<thead>
				<tr>
					<th>ID</th>
					<th>Naam</th>
					<th>Categorie</th>
					<th>Beschrijving</th>
					<th>Prijs (€)</th>
					<th>Voorraad</th>
					<th>Visualisatierol</th>
					<th>Weergeven<br><small>(bij uitverkocht)</small></th>
					<th>Foto</th>
					<th>Acties</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($products as $p): ?>
				<?php $pid = (int)$p['id']; $fid = 'prodForm_' . $pid; ?>
				<tr>
					<td><?php echo $pid; ?></td>
					<td><input type="text" name="naam" form="<?php echo $fid; ?>" value="<?php echo htmlspecialchars($p['naam']); ?>" maxlength="150" class="w-150" required></td>
					<td>
						<select name="type_id" form="<?php echo $fid; ?>" aria-label="Categorie" required>
							<?php echo admin_type_opties($productTypes, (int)$p['type_id']); ?>
						</select>
					</td>
					<td><textarea name="beschrijving" form="<?php echo $fid; ?>" class="w-200"><?php echo htmlspecialchars($p['beschrijving'] ?? ''); ?></textarea></td>
					<td><input type="number" step="0.01" min="0" name="prijs" form="<?php echo $fid; ?>" value="<?php echo htmlspecialchars((string)$p['prijs']); ?>" class="w-80" required></td>
					<td><input type="number" min="0" step="1" name="stock" form="<?php echo $fid; ?>" value="<?php echo max(0, (int)$p['aantal_in_stock']); ?>" class="w-80" required></td>
					<td>
						<select name="visual_role" form="<?php echo $fid; ?>">
							<?php echo admin_rol_opties((string)($p['visual_role'] ?? ''), 'Geen'); ?>
						</select>
					</td>
					<td class="center">
						<input type="checkbox" name="weergeven" value="1" form="<?php echo $fid; ?>" <?php echo !empty($p['weergeven']) ? 'checked' : ''; ?> title="Toon dit product op de huurpagina, ook als het uitverkocht is (met wachtlijst)">
					</td>
					<td>
						<?php if (!empty($p['foto'])): ?>
							<img src="../<?php echo htmlspecialchars(bb_image_src('image/products/' . basename($p['foto']))); ?>" alt="foto" class="thumb">
						<?php endif; ?>
						<input type="file" name="product_foto" form="<?php echo $fid; ?>" accept="image/jpeg,image/png,image/gif,image/webp" class="file-klein" title="Nieuwe productfoto uploaden">
					</td>
					<td>
						<form id="<?php echo $fid; ?>" method="POST" action="dashboard.php?<?php echo htmlspecialchars(http_build_query(['section' => 'products', 'p_naam' => $filterProdNaam, 'p_voorraad' => $filterProdVoorraad, 'p_per_page' => $perPageProd, 'p_page' => $pageProd])); ?>" enctype="multipart/form-data" class="inline-form">
							<?php echo csrf_field(); ?>
							<input type="hidden" name="id" value="<?php echo $pid; ?>">
							<?php if (!$filterProdVerwijderd): ?>
								<button type="submit" name="update_product" class="btn-update">Opslaan</button>
							<?php endif; ?>
						</form>
						<?php if ($filterProdVerwijderd): ?>
							<form method="POST" action="dashboard.php?section=products" class="inline-form">
								<?php echo csrf_field(); ?>
								<button type="submit" name="restore_product" value="<?php echo $pid; ?>" class="btn-add">Terugzetten</button>
							</form>
						<?php elseif ($heeftProductVerwijderd): ?>
							<form method="POST" action="dashboard.php?section=products" class="inline-form" data-bb-confirm="Product &quot;<?php echo htmlspecialchars($p['naam'], ENT_QUOTES); ?>&quot; uit de shop verwijderen? Oude bestellingen en facturen blijven intact.">
								<?php echo csrf_field(); ?>
								<button type="submit" name="delete_product" value="<?php echo $pid; ?>" class="btn-delete">Verwijder</button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		</div>

		<?php
		$productsUrlParams = ['p_naam' => $filterProdNaam, 'p_voorraad' => $filterProdVoorraad, 'p_per_page' => $perPageProd, 'p_toon' => $filterProdVerwijderd ? 'verwijderd' : ''];
		?>
		<?php if ($perPageProd !== 'alle' && $totalPagesProd > 1): ?>
		<div class="pagination">
			<?php if ($pageProd > 1): ?>
				<a href="<?php echo admin_page_url('products', $productsUrlParams, $pageProd - 1, 'p_page'); ?>" class="btn">‹ Vorige</a>
			<?php endif; ?>
			<?php foreach (admin_page_range($pageProd, $totalPagesProd) as $p): ?>
				<?php if ($p === '...'): ?>
					<span>…</span>
				<?php elseif ($p === $pageProd): ?>
					<strong class="pagina-huidig"><?php echo $p; ?></strong>
				<?php else: ?>
					<a href="<?php echo admin_page_url('products', $productsUrlParams, $p, 'p_page'); ?>" class="btn"><?php echo $p; ?></a>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php if ($pageProd < $totalPagesProd): ?>
				<a href="<?php echo admin_page_url('products', $productsUrlParams, $pageProd + 1, 'p_page'); ?>" class="btn">Volgende ›</a>
			<?php endif; ?>
		</div>
		<?php endif; ?>
	</div>
</section>
<?php endif; ?>
