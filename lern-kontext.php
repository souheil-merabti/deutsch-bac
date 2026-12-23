<?php
declare(strict_types=1);

/**
 * Lern-Kontext: merkt sich (in der PHP-Session), welche Lektion der Schüler
 * gerade geöffnet hat. Die Seitenleiste (header.php) nutzt das, damit der
 * Menüpunkt "Übungen" direkt zu den Übungen DIESER Lektion führt.
 *
 *  - Gesetzt wird der Kontext in bac-erklaerung.php (Lektion geöffnet) und
 *    uebung.php (Übungen einer Lektion geöffnet).
 *  - Gelöscht wird er, wenn der Schüler zurück zur Lektionsliste geht.
 *  - Es wird nichts in der Datenbank gespeichert.
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

const LERN_KONTEXT_KEY = 'aktuelle_lektion';

/**
 * Setzt die aktuelle Lektion. Ohne Titel bleibt ein bereits gespeicherter Titel
 * derselben Lektion erhalten.
 */
function setzeLernKontext(string $themaKey, int $lektion, string $titel = ''): void
{
    $bisher = $_SESSION[LERN_KONTEXT_KEY] ?? null;
    if (
        $titel === ''
        && is_array($bisher)
        && ($bisher['thema'] ?? null) === $themaKey
        && (int) ($bisher['lektion'] ?? 0) === $lektion
    ) {
        $titel = (string) ($bisher['titel'] ?? '');
    }
    $_SESSION[LERN_KONTEXT_KEY] = [
        'thema'   => $themaKey,
        'lektion' => $lektion,
        'titel'   => $titel,
    ];
}

function loescheLernKontext(): void
{
    unset($_SESSION[LERN_KONTEXT_KEY]);
}

/**
 * Liefert die aktuelle Lektion samt Anzeige-Infos aus lehrplan-config.php
 * oder null, wenn keine (gültige) Lektion gewählt ist.
 *
 * @return array{thema:string, lektion:int, nummer:int, titel:string, themaTitel:string, themaTitelAr:string}|null
 */
function leseLernKontext(): ?array
{
    $k = $_SESSION[LERN_KONTEXT_KEY] ?? null;
    if (!is_array($k) || !isset($k['thema'], $k['lektion'])) {
        return null;
    }

    $lehrplan = require __DIR__ . '/lehrplan-config.php';
    foreach ($lehrplan['teile'] as $teil) {
        foreach ($teil['themen'] as $thema) {
            if ($thema['key'] !== $k['thema']) {
                continue;
            }
            [$von, $bis] = $thema['lessons'];
            $nr = (int) $k['lektion'];
            if ($nr < $von || $nr > $bis) {
                return null;
            }
            return [
                'thema'        => (string) $thema['key'],
                'lektion'      => $nr,
                'nummer'       => $nr - $von + 1,
                'titel'        => (string) ($k['titel'] ?? ''),
                'themaTitel'   => (string) $thema['title'],
                'themaTitelAr' => (string) ($thema['title_ar'] ?? $thema['title']),
            ];
        }
    }
    return null;
}
