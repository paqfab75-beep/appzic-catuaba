<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/library.php';

header('Cache-Control: no-store');

try {
    json_response(get_library());
} catch (Throwable $error) {
    error_log($error->getMessage());
    json_response(['error' => 'Bibliothèque indisponible.'], 500);
}
