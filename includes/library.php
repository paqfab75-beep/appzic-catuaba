<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function get_library(): array
{
    $songs = db()->query('SELECT id, title FROM songs ORDER BY title, id')->fetchAll();
    $tracks = db()
        ->query('SELECT id, song_id, name, audio_path AS src, position FROM tracks ORDER BY song_id, position, id')
        ->fetchAll();

    $groupedTracks = [];
    foreach ($tracks as $track) {
        $groupedTracks[(int) $track['song_id']][] = [
            'id' => (int) $track['id'],
            'name' => $track['name'],
            'src' => $track['src'] !== null ? $track['src'] : '',
            'position' => (int) $track['position'],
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

function create_track(int $songId, string $name): void
{
    find_song($songId);
    $name = text_value($name, 'Le nom de la piste', 60);
    $statement = db()->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM tracks WHERE song_id = ?');
    $statement->execute([$songId]);
    $position = (int) $statement->fetchColumn();

    $statement = db()->prepare('INSERT INTO tracks (song_id, name, position) VALUES (?, ?, ?)');
    $statement->execute([$songId, $name, $position]);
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
