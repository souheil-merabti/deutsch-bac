<?php
declare(strict_types=1);

/**
 * Unterleiste aller Admin-Seiten. Vor dem include setzen:
 *     $adminTab = 'nutzer' | 'lektionen' | 'pruefungen' | 'termine' | 'kaeufe' | 'texte';
 * Neue Admin-Seite = neue Zeile in $adminTabs.
 */

$adminTab  = isset($adminTab) && is_string($adminTab) ? $adminTab : '';
require_once __DIR__ . '/config/zugang.php';
$offeneAnfragen = offeneKaufAnfragen();
$adminTabs = [
    'nutzer'    => ['admin.php', 'Nutzer'],
    'lektionen' => ['admin-lektionen.php', 'Lektionen'],
    'pruefungen' => ['admin-pruefungen.php', 'Prüfungen'],
    'termine'   => ['admin-termine.php', 'Termine'],
    'kaeufe'    => ['admin-kaeufe.php', 'Käufe'],
    'texte'     => ['admin-texte.php', 'Texte'],
];
?>
<nav class="ad-tabs" aria-label="Admin-Bereiche">
  <?php foreach ($adminTabs as $tabKey => [$tabHref, $tabLabel]): ?>
    <a class="ad-tab" href="<?= htmlspecialchars($tabHref, ENT_QUOTES, 'UTF-8') ?>"<?= $adminTab === $tabKey ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($tabLabel, ENT_QUOTES, 'UTF-8') ?><?php if ($tabKey === 'kaeufe' && $offeneAnfragen > 0): ?> <span class="ad-tab-badge"><?= (int) $offeneAnfragen ?></span><?php endif; ?></a>
  <?php endforeach; ?>
</nav>
