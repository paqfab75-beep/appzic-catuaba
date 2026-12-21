<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function prompt_line(string $label): string
{
    echo $label;
    $value = fgets(STDIN);
    return $value === false ? '' : trim($value);
}

function prompt_password(): string
{
    $hidden = DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec');
    if ($hidden) {
        @shell_exec('stty -echo');
    }

    $password = prompt_line('Mot de passe : ');

    if ($hidden) {
        @shell_exec('stty echo');
        echo PHP_EOL;
    }

    return $password;
}

$username = $argv[1] ?? prompt_line('Identifiant : ');
$username = trim($username);
$password = $argv[2] ?? prompt_password();

if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
    fwrite(STDERR, "Identifiant invalide : 3 à 50 caractères, lettres, chiffres, point, tiret ou underscore.\n");
    exit(1);
}

if (strlen($password) < 12) {
    fwrite(STDERR, "Le mot de passe doit contenir au moins 12 caractères.\n");
    exit(1);
}

try {
    $statement = db()->prepare('INSERT INTO admin_users (username, password_hash) VALUES (?, ?)');
    $statement->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
    echo "Administrateur créé : $username\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Impossible de créer l’administrateur : ' . $error->getMessage() . "\n");
    exit(1);
}
