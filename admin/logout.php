<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_admin_page();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

try {
    require_csrf_token();
} catch (InvalidArgumentException $error) {
    http_response_code(403);
    exit('Formulaire expiré.');
}

logout_user();
header('Location: login.php');
exit;
