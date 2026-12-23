<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';

requireAuth('login.php');

$user = currentUser();
$logoutUrl = 'logout.php?csrf_token=' . urlencode(csrf_token());
?>

<!DOCTYPE html>
<html lang="fr">
<head>

<meta charset="UTF-8">
<title>Dashboard — Deutsch Bac</title>
<style>
body{ font-family:system-ui,sans-serif; background:#F4F5F1; color:#1B2430; padding:40px; }
a{ color:#1E3A5F; }
</style>
</head>
<body>
  <h1>Herzlich Willkommen, <?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?> 👋</h1>
  <p>Email : <?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?></p>
  <p><a href="<?= htmlspecialchars($logoutUrl, ENT_QUOTES, 'UTF-8') ?>">Abmelden</a></p>
</body>
</html>
