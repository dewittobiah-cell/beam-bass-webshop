<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<?php if ($isVolledigeAdmin): ?>
<!-- SECTIE PAKKETTEN (POPULAIRE SETS OP DE WEBSITE) -->
<section id="pakketten"<?php echo admin_sectie_klasse('pakketten'); ?>>
	<div class="st-41">
		<h2>Pakketten / Populaire sets beheren</h2>
		<p class="st-42">
			Pakketten verschijnen meteen in de sectie <strong>Populaire sets</strong> op index.php.<br>
			Laat de afwijkende dagprijs leeg, dan wordt de dagprijs automatisch de som van de gekoppelde producten.
		</p>

		<?php echo $pakketMessage; ?>

		<div class="form-section st-43" id="pakketFormulier">
			<h3><?php echo $editPakket ? 'Pakket aanpassen: ' . htmlspecialchars($editPakket['naam']) : 'Nieuw pakket opstellen'; ?></h3>
			<form method="POST" action="dashboard.php?section=pakketten#pakketten" id="pakketForm">
				<?php echo csrf_field(); ?>
				<input type="hidden" name="pakket_id" value="<?php echo $editPakket ? (int)$editPakket['id'] : ''; ?>">

				<div class="st-44">
					<div>
						<label>Naam</label><br>
						<input type="text" name="pakket_naam" maxlength="150" required class="st-3" value="<?php echo $editPakket ? htmlspecialchars($editPakket['naam']) : ''; ?>">
					</div>
					<div>
						<label>Icoon / Emoji</label><br>
						<input type="text" name="pakket_icoon" maxlength="10" class="st-45" placeholder="🎉" value="<?php echo $editPakket ? htmlspecialchars($editPakket['icoon'] ?? '🎉') : '🎉'; ?>">
					</div>
					<div>
						<label>Weergavevolgorde</label><br>
						<input type="number" name="pakket_volgorde" class="st-46" value="<?php echo $editPakket ? (int)$editPakket['volgorde'] : 0; ?>">
					</div>
					<div>
						<label>Actief</label><br>
						<select name="pakket_actief" class="st-47">
							<option value="1" <?php echo (!$editPakket || !empty($editPakket['actief'])) ? 'selected' : ''; ?>>Ja</option>
							<option value="0" <?php echo ($editPakket && empty($editPakket['actief'])) ? 'selected' : ''; ?>>Nee (verborgen)</option>
						</select>
					</div>
				</div>

				<div class="st-35">
					<label>Omschrijving</label><br>
					<textarea name="pakket_beschrijving" class="st-48"><?php echo $editPakket ? htmlspecialchars($editPakket['beschrijving'] ?? '') : ''; ?></textarea>
				</div>

				<div class="st-35">
					<label>Afwijkende dagprijs (€) <span class="st-49">— leeg = automatische som van de gekozen producten</span></label><br>
					<input type="number" step="0.01" min="0" name="pakket_vaste_prijs" class="st-50" value="<?php echo $editPakket && $editPakket['vaste_prijs'] !== null ? htmlspecialchars((string)$editPakket['vaste_prijs']) : ''; ?>">
				</div>

				<?php if (bb_kolom_bestaat($pdo, 'packages', 'max_personen')): ?>
				<div class="st-35">
					<label>Geschikt tot hoeveel personen? <span class="st-49">— leeg = niet tonen op de website</span></label><br>
					<input type="number" step="1" min="1" max="10000" name="pakket_max_personen" class="st-50" value="<?php echo $editPakket && !empty($editPakket['max_personen']) ? (int)$editPakket['max_personen'] : ''; ?>">
				</div>
				<?php endif; ?>

				<h4 class="st-51">Producten in dit pakket</h4>
				<div id="pakketItemRows" class="st-52"></div>
				<button type="button" data-bb-action="pakketAddRow" class="st-53">+ Regel toevoegen</button>

				<div class="st-54">
					Berekende dagprijs (som producten): &euro;<span id="pakketPrijsSom">0.00</span>
				</div>

				<div class="st-55">
					<?php if ($editPakket): ?>
						<button type="submit" name="update_package" class="btn-add">Wijzigingen opslaan</button>
						<a href="dashboard.php?section=pakketten#pakketten" class="btn">Annuleren</a>
					<?php else: ?>
						<button type="submit" name="add_package" class="btn-add">Pakket opslaan</button>
					<?php endif; ?>
				</div>
			</form>
		</div>

		<h3 class="st-35">Bestaande pakketten</h3>
		<?php if (empty($pakketten)): ?>
			<p class="st-39">Er zijn nog geen pakketten. Stel hierboven je eerste pakket op.</p>
		<?php else: ?>
			<div class="st-56">
				<?php foreach ($pakketten as $pakket): ?>
					<?php
					$pakketRegels = $pakketItemsPerPakket[(int)$pakket['id']] ?? [];
					$pakketAutoPrijs = 0;
					foreach ($pakketRegels as $pakketRegel) {
						$pakketAutoPrijs += (float)$pakketRegel['product_prijs'] * (int)$pakketRegel['aantal'];
					}
					?>
					<div class="st-57">
						<div class="st-58">
							<strong class="st-59"><?php echo htmlspecialchars($pakket['icoon'] ?? '🎉'); ?> <?php echo htmlspecialchars($pakket['naam']); ?></strong>
							<?php echo $pakket['actief']
								? '<span class="st-60">Actief</span>'
								: '<span class="st-61">Verborgen</span>'; ?>
						</div>

						<?php if (!empty($pakket['max_personen'])): ?>
							<p class="st-62">Geschikt tot <?php echo (int)$pakket['max_personen']; ?> personen</p>
						<?php endif; ?>

						<?php if (!empty($pakket['beschrijving'])): ?>
							<p class="st-62"><?php echo htmlspecialchars($pakket['beschrijving']); ?></p>
						<?php endif; ?>

						<?php if (empty($pakketRegels)): ?>
							<p class="st-62">Nog geen producten aan dit pakket gekoppeld.</p>
						<?php else: ?>
							<ul class="st-63">
								<?php foreach ($pakketRegels as $pakketRegel): ?>
									<li><?php echo htmlspecialchars($pakketRegel['product_naam']); ?> &times; <?php echo (int)$pakketRegel['aantal']; ?> <span class="st-64">(&euro;<?php echo number_format((float)$pakketRegel['product_prijs'], 2, ',', '.'); ?> / dag per stuk)</span></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>

						<p class="st-65">
							<?php if ($pakket['vaste_prijs'] !== null): ?>
								Vaste dagprijs: &euro;<?php echo number_format((float)$pakket['vaste_prijs'], 2, ',', '.'); ?>
							<?php else: ?>
								Automatische dagprijs: &euro;<?php echo number_format($pakketAutoPrijs, 2, ',', '.'); ?>
							<?php endif; ?>
						</p>
						<p class="st-66">Weergavevolgorde: <?php echo (int)$pakket['volgorde']; ?></p>

						<div class="st-67">
							<a href="dashboard.php?section=pakketten&amp;edit_package=<?php echo (int)$pakket['id']; ?>#pakketten" class="btn">Bewerken</a>
							<form method="POST" action="dashboard.php?section=pakketten" class="st-4">
								<?php echo csrf_field(); ?>
								<input type="hidden" name="toggle_package" value="<?php echo (int)$pakket['id']; ?>">
								<button type="submit" class="btn st-68"><?php echo $pakket['actief'] ? 'Verbergen' : 'Activeren'; ?></button>
							</form>
							<form method="POST" action="dashboard.php?section=pakketten" class="st-4" data-bb-confirm="Pakket verwijderen? Het verdwijnt van de website; de producten zelf blijven in de catalogus staan.">
								<?php echo csrf_field(); ?>
								<button type="submit" name="delete_package" value="<?php echo (int)$pakket['id']; ?>" class="btn-delete">Verwijder</button>
							</form>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
<?php endif; ?>
