<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/library.php';
$settings = get_settings();
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?= e($settings['page_slogan']) ?>">
  <title><?= e($settings['page_title']) ?> — <?= e($settings['app_name']) ?></title>
  <link rel="stylesheet" href="styles.css">
  <script src="app.js" defer></script>
</head>
<body>
  <header class="site-header">
    <div class="header-content">
      <div class="header-copy">
        <p class="eyebrow"><?= e($settings['app_name']) ?></p>
        <h1><?= e($settings['page_title']) ?></h1>
        <p><?= e($settings['page_slogan']) ?></p>
      </div>
      <div class="header-actions">
        <div class="song-controls" aria-label="Choix de la chanson">
          <label for="songSelect">Chanson</label>
          <select id="songSelect"></select>
        </div>
        <div class="transport-buttons header-transport-buttons">
          <button id="playButton" class="button primary" type="button">Démarrer</button>
          <button id="stopButton" class="button secondary" type="button" disabled>Arrêter</button>
        </div>
      </div>
    </div>
  </header>

  <main>
    <section class="transport" aria-label="État de la lecture">
      <p class="loop-note">Les pistes disponibles sont lues ensemble et en boucle.</p>
      <p id="status" class="status" role="status" aria-live="polite">Chargement de la bibliothèque…</p>
    </section>

    <section class="tracks-section" aria-labelledby="tracksTitle">
      <div class="section-heading">
        <div>
          <p class="eyebrow">Mixeur</p>
          <h2 id="tracksTitle">Pistes de la chanson</h2>
        </div>
      </div>
      <div id="trackList" class="track-list"></div>
    </section>

    <section class="help-section" aria-labelledby="helpTitle">
      <p class="eyebrow">Pour commencer</p>
      <h2 id="helpTitle">Comment ça marche ?</h2>
      <ol>
        <li>Sélectionnez une chanson dans la liste en haut à droite.</li>
        <li>Utilisez Mute pour couper une piste, Solo pour n’entendre que certains instruments et le curseur pour régler le volume.</li>
        <li>Appuyez sur Démarrer pour lancer la lecture synchronisée en boucle.</li>
      </ol>
      <p>Les chansons, les instruments et les fichiers audio sont gérés par les administrateurs depuis l’espace réservé.</p>
    </section>
  </main>

  <footer>
    <p><?= e($settings['app_name']) ?> — lecteur multi-pistes.</p>
    <p><a class="admin-link" href="admin/">admin</a></p>
  </footer>
</body>
</html>
