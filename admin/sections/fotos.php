<?php if (!defined('BB_DASHBOARD')) { exit; } ?>
<!-- SECTIE FOTO'S UPLOADEN -->
<section id="fotos"<?php echo admin_sectie_klasse('fotos'); ?>>
    <div class="st-5">
        <h2>Voeg foto's toe aan 'Voorgaande evenementen'</h2>
        <?php echo $upload_msg; ?>
        
        <form action="?section=fotos#fotos" method="POST" enctype="multipart/form-data" class="st-6">
            <?php echo csrf_field(); ?>
            <label>Kies een foto:</label><br>
            <input type="file" name="event_photo" required class="st-7">
            <button type="submit" class="st-8">Foto uploaden</button>
        </form>

        <h3>Beheer Huidige Foto's</h3>
        <div class="st-9">
            <?php foreach($admin_photos as $img): ?>
                <div class="st-10">
                    <img src="../<?php echo htmlspecialchars(bb_image_src($img['file_path'])); ?>" alt="Evenementfoto" class="st-11">
                    <?php if (bb_kolom_bestaat($pdo, 'events_photos', 'omschrijving')): ?>
                    <form action="?section=fotos#fotos" method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="text" name="foto_omschrijving" maxlength="150" value="<?php echo htmlspecialchars((string)$img['omschrijving']); ?>" placeholder="bv. Trouwfeest in Genk" aria-label="Onderschrift">
                        <button type="submit" name="save_photo_text" value="<?php echo (int)$img['id']; ?>">Opslaan</button>
                    </form>
                    <?php endif; ?>
                    <form action="?section=fotos#fotos" method="POST" class="st-4" data-bb-confirm="Deze foto verwijderen?">
                        <?php echo csrf_field(); ?>
                        <button type="submit" name="delete_photo" value="<?php echo (int)$img['id']; ?>" class="st-12">Verwijder</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- HERO-ACHTERGROND: video's en foto's bovenaan de homepagina -->
    <div class="st-13">
        <h2>Achtergrond bovenaan de homepagina (video's en foto's)</h2>
        <p class="st-14">
            Alles wat hier aan staat, wordt schermvullend achter de titel op de homepagina getoond.
            Video's spelen zonder geluid, foto's krijgen een trage zoom. Staan er meerdere aan, dan wisselen
            ze elkaar af in de volgorde hieronder, met een zachte overgang. Staat er niets aan, dan toont de
            homepagina de standaardfoto.<br>
            <strong>Tips:</strong> video als MP4 (H.264), 1920×1080 of 1280×720, 10 tot 30 seconden, liefst onder 15 MB.
            Foto's liggend (breed), minstens 1920 px breed. Hou het onderwerp in het midden, want op gsm valt
            links en rechts een stuk weg.
        </p>
        <?php echo $video_msg; ?>

        <?php if (!$heroVideoTabel): ?>
            <?php echo admin_let_op('De tabel hero_videos bestaat nog niet. Laat sql/hero_videos_migratie.sql uitvoeren (als root), daarna kun je hier video\'s en foto\'s uploaden.'); ?>
        <?php else: ?>
            <?php if (!$heroFotoKolommen): ?>
                <?php echo admin_let_op('Video\'s uploaden kan al. Voor foto\'s moet sql/hero_videos_migratie.sql nog eens uitgevoerd worden (als root): dat voegt de kolommen soort en duur_sec toe.'); ?>
            <?php endif; ?>
            <form action="?section=fotos#fotos" method="POST" enctype="multipart/form-data" class="st-6">
                <?php echo csrf_field(); ?>
                <label>Kies een video (MP4 of WebM, max. <?php echo (int)round($heroVideoMaxBytes / 1048576); ?> MB)<?php if ($heroFotoKolommen): ?> of een foto (JPG, PNG of WEBP, max. <?php echo (int)round($heroFotoMaxBytes / 1048576); ?> MB)<?php endif; ?>:</label><br>
                <input type="file" name="hero_media" required class="st-7"
                       accept="<?php echo $heroFotoKolommen ? 'video/mp4,video/webm,.mp4,.m4v,.webm,image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp' : 'video/mp4,video/webm,.mp4,.m4v,.webm'; ?>">
                <button type="submit" class="btn-add">Uploaden</button>
            </form>

            <?php if (empty($admin_hero_videos)): ?>
                <p class="st-15">Nog niets geüpload: de homepagina toont de standaardfoto.</p>
            <?php else: ?>
            <div class="tabel-wrap">
                <table class="listtable">
                    <thead>
                        <tr>
                            <th>Voorbeeld</th>
                            <th>Soort</th>
                            <th>Bestand</th>
                            <th>Grootte</th>
                            <th>Geüpload</th>
                            <th>Volgorde</th>
                            <?php if ($heroFotoKolommen): ?><th title="Hoe lang een foto in beeld staat als er meerdere items aan staan">Toontijd (sec)</th><?php endif; ?>
                            <th>Actief</th>
                            <th>Acties</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($admin_hero_videos as $vid): ?>
                        <?php $formId = 'hero-video-' . (int)$vid['id']; $isFoto = $vid['soort'] === 'foto'; ?>
                        <tr<?php echo (int)$vid['actief'] === 1 ? '' : ' class="rij-geannuleerd"'; ?>>
                            <td class="st-16">
                                <?php if ($isFoto): ?>
                                <img src="../<?php echo htmlspecialchars(bb_image_src($vid['file_path'])); ?>" alt="Achtergrondfoto"
                                     class="st-17">
                                <?php else: ?>
                                <video src="../<?php echo htmlspecialchars($vid['file_path']); ?>" muted loop playsinline controls preload="metadata"
                                       class="st-17"></video>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $isFoto ? 'Foto' : 'Video'; ?></td>
                            <td>
                                <?php echo htmlspecialchars($vid['originele_naam'] ?: basename($vid['file_path'])); ?><br>
                                <a href="../<?php echo htmlspecialchars($vid['file_path']); ?>" target="_blank" rel="noopener" class="st-18">Bekijk volledig</a>
                            </td>
                            <td><?php echo $vid['grootte_bytes'] ? number_format($vid['grootte_bytes'] / 1048576, 1, ',', '.') . ' MB' : '–'; ?></td>
                            <td><?php echo htmlspecialchars(date('d/m/Y H:i', strtotime((string)$vid['uploaded_at']))); ?></td>
                            <td class="st-19">
                                <input type="number" name="volgorde" form="<?php echo $formId; ?>" value="<?php echo (int)$vid['volgorde']; ?>" min="0" max="999">
                            </td>
                            <?php if ($heroFotoKolommen): ?>
                            <td class="st-20">
                                <?php if ($isFoto): ?>
                                <input type="number" name="duur_sec" form="<?php echo $formId; ?>" value="<?php echo (int)$vid['duur_sec']; ?>" min="2" max="60">
                                <?php else: ?>
                                <span class="st-15" title="Een video speelt altijd volledig">volledig</span>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>
                            <td class="st-21">
                                <input type="checkbox" name="actief" value="1" form="<?php echo $formId; ?>"<?php echo (int)$vid['actief'] === 1 ? ' checked' : ''; ?> aria-label="Actief">
                            </td>
                            <td class="st-22">
                                <form id="<?php echo $formId; ?>" action="?section=fotos#fotos" method="POST" class="inline-form">
                                    <?php echo csrf_field(); ?>
                                    <button type="submit" name="update_hero_video" value="<?php echo (int)$vid['id']; ?>" class="btn-update">Opslaan</button>
                                </form>
                                <form action="?section=fotos#fotos" method="POST" class="inline-form st-23" data-bb-confirm="<?php echo $isFoto ? 'Deze foto' : 'Deze video'; ?> verwijderen?">
                                    <?php echo csrf_field(); ?>
                                    <button type="submit" name="delete_hero_video" value="<?php echo (int)$vid['id']; ?>" class="btn-delete">Verwijder</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
