<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim(post_value('username'));
    $password = post_value('password');
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : null;

    if (!csrf_is_valid($token)) {
        $error = 'Le formulaire a expiré. Rechargez la page.';
    } else {
        try {
            $statement = db()->prepare('SELECT id, username, password_hash FROM admin_users WHERE username = ?');
            $statement->execute([$username]);
            $user = $statement->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                login_user($user);
                header('Location: index.php');
                exit;
            }

            $error = 'Identifiants incorrects.';
            sleep(1);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $error = 'La connexion est momentanément indisponible.';
        }
    }
}

$csrf = csrf_token();
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Connexion admin — Appzic Catuaba</title>
  <link rel="stylesheet" href="../styles.css">
  <link rel="stylesheet" href="admin.css">
</head>
<body>
  <main class="login-main">
    <section class="login-card">
      <p class="eyebrow">Appzic Catuaba</p>
      <h1>Administration</h1>
      <p>Connectez-vous pour gérer les chansons et les fichiers audio.</p>

      <?php if ($error !== null): ?>
        <p class="flash error" role="alert"><?= e($error) ?></p>
      <?php endif; ?>

      <form method="post" action="login.php" class="login-form">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <label for="username">Identifiant</label>
        <input id="username" name="username" type="text" required autocomplete="username" maxlength="50">
        <label for="password">Mot de passe</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        <button class="button primary" type="submit">Se connecter</button>
      </form>

      <p><a href="../index.html">Retour au lecteur public</a></p>
    </section>
  </main>
</body>
</html>
