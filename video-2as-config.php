<?php
declare(strict_types=1);

/**
 * Video-Plätze der 2AS-Lektionen (Seite 2as-lektion.php).
 *
 * WIE FÜGE ICH EIN VIDEO HINZU?
 *   Trage hinter dem passenden Platz statt `null` einen der folgenden Werte ein:
 *     - einen YouTube-Link        'https://www.youtube.com/watch?v=XXXXXXXXXXX'  (oder youtu.be/...)
 *     - einen Vimeo-Link          'https://vimeo.com/123456789'
 *     - einen direkten Video-Link 'https://deine-seite.de/video.mp4'
 *     - einen Dateinamen          'lektion-01-einheit-02.mp4'  (Datei liegt im Ordner videos/)
 *   Beispiel:   'L1-E2' => 'lektion-01-einheit-02.mp4',
 *   `null` = es wird ein Platzhalter "Video folgt in Kürze." angezeigt.
 *
 * ZUORDNUNG: 'L3-E2' = Lektion 3, Einheit 2 (so heißt sie auch auf der Seite: "Einheit 2 von 3").
 *   Das Video erscheint direkt NACH der Erklärung dieser Einheit.
 */
return [
    'basisPfad' => 'videos/',

    'einheiten' => [
        // Lektion 1: Persönliches Leben
        'L1-E1' => null, // Meine erste Unterrichtsstunde – Das Alphabet
        'L1-E2' => null, // Sich selbst und andere vorstellen
        'L1-E3' => null, // Sprachen und Nationalitäten nennen; einen Ort lokalisieren
        'L1-E4' => null, // Die Zahlen von 0 bis 20; eine Person erfragen
        'L1-E5' => null, // Etwas kaufen und bezahlen
        // Lektion 2: Haus und Familie
        'L2-E1' => null, // Familienmitglieder benennen
        'L2-E2' => null, // Telefonnummer erfragen; ein Haus beschreiben
        'L2-E3' => null, // Wiederholung: Mein Fotoalbum
        // Lektion 3: Schule und Unterricht
        'L3-E1' => null, // Über Schule sprechen; Schulsachen benennen
        'L3-E2' => null, // Fächer und Stundenplan; Zahlen von 100 bis 1000
        'L3-E3' => null, // Besitzverhältnisse erfragen; um Hilfe bitten
        // Lektion 4: Zeit und Wetter
        'L4-E1' => null, // Jahreszeiten, Monate und Wochentage
        'L4-E2' => null, // Uhrzeit; Zahlen von 100 bis 1000
        'L4-E3' => null, // Was hast du gestern gemacht? – Ein Tagesablauf
        // Lektion 5: Freizeit
        'L5-E1' => null, // Hobbys, Verkehrsmittel und Orientierung
        'L5-E2' => null, // Sich verabreden
        'L5-E3' => null, // Wiederholung: Präteritum von sein und haben
        // Lektion 6: Mensch und Gesundheit
        'L6-E1' => null, // Körperteile benennen; Schmerzen lokalisieren
        'L6-E2' => null, // Erzählen, wie etwas passiert ist
        'L6-E3' => null, // Ein Unfall ist passiert
        // Lektion 7: Essen und Trinken
        'L7-E1' => null, // Lebensmittel und Mahlzeiten benennen
        'L7-E2' => null, // Im Restaurant bestellen und bezahlen
        'L7-E3' => null, // Lebensmittel einkaufen
        // Lektion 8: Aussehen und Charakter
        'L8-E1' => null, // Personen beschreiben und vergleichen
        'L8-E2' => null, // Vom Alltagsleben sprechen
        'L8-E3' => null, // Meine Eltern verstehen mich gut
        'L8-E4' => null, // Allgemeine Wiederholung
    ],
];
