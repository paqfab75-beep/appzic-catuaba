<?php
declare(strict_types=1);

function app_config(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    $file = dirname(__DIR__) . '/config.php';
    $values = is_file($file) ? require $file : [];
    if (!is_array($values)) {
        $values = [];
    }

    $environmentPassword = getenv('DB_PASS');
    $config = [
        'db_host' => getenv('DB_HOST') ?: ($values['db_host'] ?? 'localhost'),
        'db_port' => getenv('DB_PORT') ?: ($values['db_port'] ?? '3306'),
        'db_name' => getenv('DB_NAME') ?: ($values['db_name'] ?? ''),
        'db_user' => getenv('DB_USER') ?: ($values['db_user'] ?? ''),
        'db_pass' => $environmentPassword !== false
            ? $environmentPassword
            : ($values['db_pass'] ?? ''),
    ];

    return $config;
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = app_config();
    if ($config['db_name'] === '' || $config['db_user'] === '') {
        throw new RuntimeException('La configuration de la base de données est incomplète.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $config['db_host'],
        $config['db_port'],
        $config['db_name']
    );

    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function post_value(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function text_value(mixed $value, string $label, int $maxLength): string
{
    $value = trim((string) $value);
    if ($value === '') {
        throw new InvalidArgumentException($label . ' est obligatoire.');
    }

    $length = function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    if ($length > $maxLength) {
        throw new InvalidArgumentException($label . ' est trop long.');
    }

    return $value;
}

function id_value(mixed $value, string $label = 'Identifiant'): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);

    if ($id === false) {
        throw new InvalidArgumentException($label . ' est invalide.');
    }

    return $id;
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
