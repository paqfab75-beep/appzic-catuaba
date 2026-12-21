<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/library.php';
require_admin_page();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_csrf_token();
        $action = post_value('action');

        switch ($action) {
            case 'create_song':
                create_song(post_value('title'));
                $message = 'Chanson créée.';
                break;
            case 'update_song':
                update_song(id_value(post_value('song_id'), 'Chanson'), post_value('title'));
                $message = 'Titre de la chanson mis à jour.';
                break;
            case 'delete_song':
                delete_song(id_value(post_value('song_id'), 'Chanson'));
                $message = 'Chanson supprimée.';
                break;
            case 'create_track':
                create_track(id_value(post_value('song_id'), 'Chanson'), post_value('name'));
                $message = 'Piste ajoutée.';
                break;
            case 'update_track':
                update_track(id_value(post_value('track_id'), 'Piste'), post_value('name'));
                $message = 'Piste mise à jour.';
                break;
            case 'delete_track':
                delete_track(id_value(post_value('track_id'), 'Piste'));
                $message = 'Piste supprimée.';
                break;
            case 'upload_audio':
                $audioDirectory = dirname(__DIR__) . '/audio';
                $_SESSION['upload_debug'] = [
                    'sapi' => PHP_SAPI,
                    'uid' => function_exists('posix_geteuid') ? posix_geteuid() : null,
                    'gid' => function_exists('posix_getegid') ? posix_getegid() : null,
                    'audio_dir' => $audioDirectory,
                    'audio_realpath' => realpath($audioDirectory) ?: null,
                    'audio_exists' => is_dir($audioDirectory),
                    'audio_writable' => is_writable($audioDirectory),
                    'files' => $_FILES,
                    'step' => 'reception',
                ];

                try {
                    $trackId = id_value(post_value('track_id'), 'Piste');
                    $file = $_FILES['audio'] ?? null;
                    if (!is_array($file)) {
                        throw new InvalidArgumentException('Choisissez un fichier audio.');
                    }

                    $_SESSION['upload_debug']['step'] = 'validation';
                    upload_track_audio($trackId, $file);
                    $track = find_track($trackId);
                    $_SESSION['upload_debug']['step'] = 'enregistre';
                    $_SESSION['upload_debug']['audio_path'] = $track['audio_path'];
                    $message = 'Fichier audio enregistré.';
                } catch (Throwable $error) {
                    $_SESSION['upload_debug']['step'] = 'erreur';
                    $_SESSION['upload_debug']['error'] = $error->getMessage();
                    $_SESSION['upload_debug']['last_php_error'] = error_get_last();
                    error_log(
                        'Appzic upload debug: ' . json_encode(
                            $_SESSION['upload_debug'],
                            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                        )
                    );
                    throw $error;
                }
                break;
            case 'delete_audio':
                delete_track_audio(id_value(post_value('track_id'), 'Piste'));
                $message = 'Fichier audio retiré.';
                break;
            default:
                throw new InvalidArgumentException('Action invalide.');
        }

        $_SESSION['flash'] = ['type' => 'success', 'message' => $message];
    } catch (InvalidArgumentException $error) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => $error->getMessage()];
    } catch (Throwable $error) {
        error_log($error->getMessage());
        $_SESSION['flash'] = [
            'type' => 'error',
            'message' => 'Une erreur est survenue. Vérifiez la configuration et réessayez.',
        ];
    }

    header('Location: index.php');
    exit;
}

$loadError = null;
try {
    $library = get_library();
} catch (Throwable $error) {
    error_log($error->getMessage());
    $library = ['songs' => []];
    $loadError = 'La bibliothèque est momentanément indisponible.';
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$uploadDebug = $_SESSION['upload_debug'] ?? null;
unset($_SESSION['upload_debug']);
$csrf = csrf_token();
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Administration — Appzic Catuaba</title>
  <link rel="stylesheet" href="../styles.css">
  <link rel="stylesheet" href="admin.css">
  <script src="admin.js" defer></script>
</head>
<body>
  <header class="admin-topbar">
    <div>
      <p class="eyebrow">Appzic Catuaba</p>
      <h1>Administration</h1>
    </div>
    <div class="admin-actions">
      <a class="button secondary" href="../index.html">Voir le site</a>
      <form method="post" action="logout.php">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <button class="button danger-ghost" type="submit">Déconnexion</button>
      </form>
    </div>
  </header>

  <main class="admin-main">
    <?php if ($flash !== null): ?>
      <p class="flash <?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></p>
    <?php endif; ?>

    <?php if ($loadError !== null): ?>
      <p class="flash error" role="alert"><?= e($loadError) ?></p>
    <?php endif; ?>

    <?php if ($uploadDebug !== null): ?>
      <details class="admin-panel debug-panel" open>
        <summary>Debug upload</summary>
        <pre><?= e(json_encode($uploadDebug, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}') ?></pre>
      </details>
    <?php endif; ?>

    <section class="admin-panel">
      <h2>Nouvelle chanson</h2>
      <form method="post" class="form-row">
        <input type="hidden" name="action" value="create_song">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <label>
          Titre
          <input type="text" name="title" required maxlength="80" placeholder="Titre de la chanson">
        </label>
        <button class="button primary" type="submit">Créer la chanson</button>
      </form>
    </section>

    <?php if ($library['songs'] === []): ?>
      <section class="admin-panel">
        <p class="muted-text">Aucune chanson pour le moment. Créez-en une pour commencer.</p>
      </section>
    <?php endif; ?>

    <?php foreach ($library['songs'] as $song): ?>
      <section class="admin-panel admin-song">
        <div class="admin-song-header">
          <h2><?= e($song['title']) ?></h2>
          <form method="post" data-confirm="Supprimer cette chanson et toutes ses pistes ?">
            <input type="hidden" name="action" value="delete_song">
            <input type="hidden" name="song_id" value="<?= e((string) $song['id']) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <button class="button danger-ghost" type="submit">Supprimer la chanson</button>
          </form>
        </div>

        <form method="post" class="form-row">
          <input type="hidden" name="action" value="update_song">
          <input type="hidden" name="song_id" value="<?= e((string) $song['id']) ?>">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <label>
            Titre
            <input type="text" name="title" value="<?= e($song['title']) ?>" required maxlength="80">
          </label>
          <button class="button secondary" type="submit">Enregistrer le titre</button>
        </form>

        <div class="tracks-heading">
          <h3>Pistes</h3>
          <form method="post" class="form-row add-track-form">
            <input type="hidden" name="action" value="create_track">
            <input type="hidden" name="song_id" value="<?= e((string) $song['id']) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <label>
              Nouvelle piste
              <input type="text" name="name" required maxlength="60" placeholder="Ex. Batterie">
            </label>
            <button class="button primary" type="submit">+ Ajouter une piste</button>
          </form>
        </div>

        <?php if ($song['tracks'] === []): ?>
          <p class="muted-text">Cette chanson ne contient encore aucune piste.</p>
        <?php else: ?>
          <div class="admin-track-grid">
            <?php foreach ($song['tracks'] as $track): ?>
              <article class="admin-track">
                <form method="post" class="track-form">
                  <input type="hidden" name="action" value="update_track">
                  <input type="hidden" name="track_id" value="<?= e((string) $track['id']) ?>">
                  <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                  <label>
                    Nom de la piste
                    <input type="text" name="name" value="<?= e($track['name']) ?>" required maxlength="60">
                  </label>
                  <button class="button secondary" type="submit">Enregistrer</button>
                </form>

                <p><?= $track['src'] !== '' ? 'Audio : ' . e($track['src']) : 'Aucun fichier audio.' ?></p>

                <form method="post" enctype="multipart/form-data" class="track-form">
                  <input type="hidden" name="action" value="upload_audio">
                  <input type="hidden" name="track_id" value="<?= e((string) $track['id']) ?>">
                  <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                  <label>
                    Audio (50 Mo maximum)
                    <input type="file" name="audio" accept="audio/*,.mp3,.wav,.ogg,.m4a,.aac,.flac" required>
                  </label>
                  <button class="button secondary" type="submit">
                    <?= $track['src'] !== '' ? 'Remplacer l’audio' : 'Envoyer l’audio' ?>
                  </button>
                </form>

                <div class="form-actions">
                  <?php if ($track['src'] !== ''): ?>
                    <form method="post" data-confirm="Retirer le fichier audio de cette piste ?">
                      <input type="hidden" name="action" value="delete_audio">
                      <input type="hidden" name="track_id" value="<?= e((string) $track['id']) ?>">
                      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                      <button class="button danger-ghost" type="submit">Retirer l’audio</button>
                    </form>
                  <?php endif; ?>

                  <form method="post" data-confirm="Supprimer cette piste ?">
                    <input type="hidden" name="action" value="delete_track">
                    <input type="hidden" name="track_id" value="<?= e((string) $track['id']) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <button class="button danger-ghost" type="submit">Supprimer la piste</button>
                  </form>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </main>
</body>
</html>
