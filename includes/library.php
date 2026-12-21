<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function default_settings(): array
{
    return [
        'app_name' => 'Appzic Catuaba',
        'page_title' => 'Lecteur multi-pistes',
        'page_slogan' => 'Choisissez une chanson, équilibrez les instruments et coupez ceux que vous ne souhaitez pas entendre.',
    ];
}

function get_settings(): array
{
    $settings = default_settings();

    try {
        $rows = db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        foreach ($rows as $row) {
            if (array_key_exists($row['setting_key'], $settings)) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
        }
    } catch (Throwable $error) {
    }

    return $settings;
}

function update_settings(array $values): void
{
    $definitions = [
        'app_name' => ['Le nom de l’application', 80],
        'page_title' => ['Le titre principal', 120],
        'page_slogan' => ['Le slogan', 255],
    ];
    $validated = [];

    foreach ($definitions as $key => $definition) {
        $validated[$key] = text_value($values[$key] ?? '', $definition[0], $definition[1]);
    }

    $database = db();
    $database->beginTransaction();

    try {
        $statement = $database->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = ?'
        );
        foreach ($validated as $key => $value) {
            $statement->execute([$key, $value, $value]);
        }
        $database->commit();
    } catch (Throwable $error) {
        $database->rollBack();
        throw $error;
    }
}

function get_library(): array
{
    $songs = db()->query('SELECT id, title FROM songs ORDER BY title, id')->fetchAll();

    try {
        $tracks = db()
            ->query(
                'SELECT t.id, t.song_id, t.name, t.audio_path AS src, t.position,
                        t.instrument_id, i.name AS instrument_name, i.image_path AS instrument_image
                 FROM tracks t
                 LEFT JOIN instruments i ON i.id = t.instrument_id
                 ORDER BY t.song_id, t.position, t.id'
            )
            ->fetchAll();
    } catch (PDOException $error) {
        $tracks = db()
            ->query('SELECT id, song_id, name, audio_path AS src, position FROM tracks ORDER BY song_id, position, id')
            ->fetchAll();
    }

    $groupedTracks = [];
    foreach ($tracks as $track) {
        $instrumentName = !empty($track['instrument_name']) ? $track['instrument_name'] : $track['name'];
        $groupedTracks[(int) $track['song_id']][] = [
            'id' => (int) $track['id'],
            'name' => $track['name'],
            'src' => $track['src'] !== null ? $track['src'] : '',
            'position' => (int) $track['position'],
            'instrument_id' => isset($track['instrument_id']) ? (int) $track['instrument_id'] : null,
            'instrument_name' => $instrumentName,
            'instrument_image' => $track['instrument_image'] ?? '',
        ];
    }

    return [
        'songs' => array_map(
            static function (array $song) use ($groupedTracks): array {
                $id = (int) $song['id'];
                return [
                    'id' => $id,
                    'title' => $song['title'],
                    'tracks' => $groupedTracks[$id] ?? [],
                ];
            },
            $songs
        ),
    ];
}

function get_instruments(): array
{
    try {
        $instruments = db()
            ->query('SELECT id, name, image_path FROM instruments ORDER BY name, id')
            ->fetchAll();
    } catch (PDOException $error) {
        return [];
    }

    return array_map(
        static function (array $instrument): array {
            return [
                'id' => (int) $instrument['id'],
                'name' => $instrument['name'],
                'image_path' => $instrument['image_path'],
            ];
        },
        $instruments
    );
}

function find_song(int $songId): array
{
    $statement = db()->prepare('SELECT id, title FROM songs WHERE id = ?');
    $statement->execute([$songId]);
    $song = $statement->fetch();

    if (!$song) {
        throw new InvalidArgumentException('Chanson introuvable.');
    }

    return $song;
}

function find_track(int $trackId): array
{
    $statement = db()->prepare('SELECT id, song_id, name, audio_path FROM tracks WHERE id = ?');
    $statement->execute([$trackId]);
    $track = $statement->fetch();

    if (!$track) {
        throw new InvalidArgumentException('Piste introuvable.');
    }

    return $track;
}

function create_song(string $title): void
{
    $title = text_value($title, 'Le titre', 80);
    $statement = db()->prepare('INSERT INTO songs (title) VALUES (?)');
    $statement->execute([$title]);
}

function update_song(int $songId, string $title): void
{
    find_song($songId);
    $title = text_value($title, 'Le titre', 80);
    $statement = db()->prepare('UPDATE songs SET title = ? WHERE id = ?');
    $statement->execute([$title, $songId]);
}

function delete_song(int $songId): void
{
    find_song($songId);
    $statement = db()->prepare('SELECT audio_path FROM tracks WHERE song_id = ?');
    $statement->execute([$songId]);
    $audioPaths = $statement->fetchAll(PDO::FETCH_COLUMN);

    $statement = db()->prepare('DELETE FROM songs WHERE id = ?');
    $statement->execute([$songId]);

    foreach ($audioPaths as $audioPath) {
        delete_audio_file($audioPath);
    }
}

function create_track(int $songId, int $instrumentId): void
{
    find_song($songId);
    $statement = db()->prepare('SELECT name FROM instruments WHERE id = ?');
    $statement->execute([$instrumentId]);
    $instrument = $statement->fetch();

    if (!$instrument) {
        throw new InvalidArgumentException('Instrument introuvable.');
    }

    $statement = db()->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM tracks WHERE song_id = ?');
    $statement->execute([$songId]);
    $position = (int) $statement->fetchColumn();

    $statement = db()->prepare(
        'INSERT INTO tracks (song_id, instrument_id, name, position) VALUES (?, ?, ?, ?)'
    );
    $statement->execute([$songId, $instrumentId, $instrument['name'], $position]);
}

function update_track(int $trackId, string $name): void
{
    find_track($trackId);
    $name = text_value($name, 'Le nom de la piste', 60);
    $statement = db()->prepare('UPDATE tracks SET name = ? WHERE id = ?');
    $statement->execute([$name, $trackId]);
}

function delete_track(int $trackId): void
{
    $track = find_track($trackId);
    $statement = db()->prepare('DELETE FROM tracks WHERE id = ?');
    $statement->execute([$trackId]);
    delete_audio_file($track['audio_path']);
}

function delete_track_audio(int $trackId): void
{
    $track = find_track($trackId);
    if (empty($track['audio_path'])) {
        return;
    }

    $statement = db()->prepare('UPDATE tracks SET audio_path = NULL WHERE id = ?');
    $statement->execute([$trackId]);
    delete_audio_file($track['audio_path']);
}

function delete_audio_file(?string $relativePath): void
{
    if ($relativePath === null || $relativePath === '' || !str_starts_with($relativePath, 'audio/')) {
        return;
    }

    $audioDirectory = realpath(dirname(__DIR__) . '/audio');
    $file = realpath(dirname(__DIR__) . '/' . $relativePath);
    if ($audioDirectory === false || $file === false || !is_file($file)) {
        return;
    }

    if (str_starts_with($file, $audioDirectory . DIRECTORY_SEPARATOR)) {
        unlink($file);
    }
}

function upload_track_audio(int $trackId, array $file): void
{
    $track = find_track($trackId);

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Le fichier audio n’a pas pu être téléversé.');
    }
    if (!isset($file['tmp_name'], $file['size']) || (int) $file['size'] <= 0) {
        throw new InvalidArgumentException('Le fichier audio est vide.');
    }
    if ((int) $file['size'] > 50 * 1024 * 1024) {
        throw new InvalidArgumentException('Le fichier audio dépasse 50 Mo.');
    }

    $originalName = isset($file['name']) && is_string($file['name']) ? $file['name'] : '';
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowedExtensions = ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac'];
    if (!in_array($extension, $allowedExtensions, true)) {
        throw new InvalidArgumentException('Format audio non autorisé.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowedMimes = [
        'audio/mpeg',
        'audio/wav',
        'audio/x-wav',
        'audio/wave',
        'audio/ogg',
        'application/ogg',
        'audio/mp4',
        'audio/aac',
        'audio/flac',
        'audio/x-flac',
    ];
    if (!is_string($mime) || !in_array($mime, $allowedMimes, true)) {
        throw new InvalidArgumentException('Le contenu du fichier ne correspond pas à un format audio autorisé.');
    }

    $audioDirectory = dirname(__DIR__) . '/audio';
    if (!is_dir($audioDirectory) && !mkdir($audioDirectory, 0775, true) && !is_dir($audioDirectory)) {
        throw new RuntimeException('Le dossier audio n’a pas pu être créé.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = $audioDirectory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('Le fichier audio n’a pas pu être enregistré.');
    }

    $relativePath = 'audio/' . $filename;
    try {
        $statement = db()->prepare('UPDATE tracks SET audio_path = ? WHERE id = ?');
        $statement->execute([$relativePath, $trackId]);
    } catch (Throwable $error) {
        unlink($destination);
        throw $error;
    }

    if (!empty($track['audio_path'])) {
        delete_audio_file($track['audio_path']);
    }
}

function create_instrument(string $name, array $file): void
{
    $name = text_value($name, 'Le nom de l’instrument', 80);
    $imagePath = upload_instrument_image($file);

    try {
        $statement = db()->prepare('INSERT INTO instruments (name, image_path) VALUES (?, ?)');
        $statement->execute([$name, $imagePath]);
    } catch (Throwable $error) {
        delete_image_file($imagePath);
        throw $error;
    }
}

function upload_instrument_image(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('L’image de l’instrument n’a pas pu être téléversée.');
    }
    if (!isset($file['tmp_name'], $file['size']) || (int) $file['size'] <= 0) {
        throw new InvalidArgumentException('L’image de l’instrument est vide.');
    }
    if ((int) $file['size'] > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('L’image de l’instrument dépasse 5 Mo.');
    }

    $originalName = isset($file['name']) && is_string($file['name']) ? $file['name'] : '';
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($extension, $allowedExtensions, true)) {
        throw new InvalidArgumentException('Format d’image non autorisé.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!is_string($mime) || !in_array($mime, $allowedMimes, true)) {
        throw new InvalidArgumentException('Le contenu du fichier ne correspond pas à une image autorisée.');
    }

    $imageDirectory = dirname(__DIR__) . '/images';
    if (!is_dir($imageDirectory) && !mkdir($imageDirectory, 0775, true) && !is_dir($imageDirectory)) {
        throw new RuntimeException('Le dossier images n’a pas pu être créé.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = $imageDirectory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('L’image de l’instrument n’a pas pu être enregistrée.');
    }

    return 'images/' . $filename;
}

function delete_image_file(?string $relativePath): void
{
    if ($relativePath === null || $relativePath === '' || !str_starts_with($relativePath, 'images/')) {
        return;
    }

    $imageDirectory = realpath(dirname(__DIR__) . '/images');
    $file = realpath(dirname(__DIR__) . '/' . $relativePath);
    if ($imageDirectory === false || $file === false || !is_file($file)) {
        return;
    }

    if (str_starts_with($file, $imageDirectory . DIRECTORY_SEPARATOR)) {
        unlink($file);
    }
}
