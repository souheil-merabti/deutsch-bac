<?php
declare(strict_types=1);

/**
 * 2AS-Lehrplan (Learning Dashboard 2AS).
 *
 * Quelle der Lektionen/Einheiten: offizielle Jahresprogression "Deutsch – 2. Klasse
 * Sekundarstufe – Fremdsprachenzweig" (Plan-Unterrichtet_2am.pdf). Nichts wurde erfunden:
 *   - 'ziele'      = Spalte "Ziele"
 *   - 'stuetzen'   = Spalte "Stützen" (Texte, Dialoge, Redemittel)
 *   - 'ressourcen' = Spalte "Ressourcen" (Grammatik / Wortschatz / Themen)
 *
 * Seitenzahlen verweisen auf die vorhandenen PDFs im Projekt:
 *   - 'pdf'       => Seiten im Grammatik-PDF (grammatik-2as.pdf), in dem jede Einheit einen eigenen Block hat
 *   - 'uebungen'  => Seiten im Übungs-PDF (uebungen-wiederholung-2as.pdf)
 *   - 'loesungen' => Lösungsseiten im Übungs-PDF
 *
 * 'semester' je Einheit (1–3) entspricht der Einteilung:
 *   Semester 01: Das Alphabet … Präpositionen mit Akkusativ (für, ohne, gegen…)
 *   Semester 02: Besitzverhältnisse erfragen … Genitiv
 *   Semester 03: Erzählen, wie etwas passiert ist … Ende
 *
 * Die laufende Nummer einer Einheit (1, 2, 3 …) innerhalb einer Lektion bestimmt
 * ihren Video-Platz in video-2as-config.php (z.B. 'L3-E2').
 */
return [
    'semester' => [
        1 => ['label' => 'Semester 01'],
        2 => ['label' => 'Semester 02'],
        3 => ['label' => 'Semester 03'],
    ],

    'lektionen' => [
        1 => [
            'title'     => 'Persönliches Leben',
            'uebungen'  => [3, 4],
            'loesungen' => [19, 20],
            'einheiten' => [
                [
                    'title'      => 'Meine erste Unterrichtsstunde – Das Alphabet',
                    'semester'   => 1,
                    'pdf'        => [4],
                    'ziele'      => ['Meine erste Unterrichtsstunde'],
                    'stuetzen'   => [],
                    'ressourcen' => ['Das Alphabet', 'Begrüßung und Abschiedsformeln', 'Wochentage', 'Monate', 'Farben'],
                ],
                [
                    'title'      => 'Sich selbst und andere vorstellen',
                    'semester'   => 1,
                    'pdf'        => [5],
                    'ziele'      => ['Sich selbst und andere vorstellen', 'Jemanden begrüßen und sich verabschieden'],
                    'stuetzen'   => ['Dialog: „Guten Tag! Ich heiße…“', 'Dialog: „Wie heißt du?“'],
                    'ressourcen' => ['Indikativ-Präsens', 'Personalpronomen im Singular (ich, du, er, sie)', 'Verben: heißen, kommen, wohnen'],
                ],
                [
                    'title'      => 'Sprachen und Nationalitäten nennen; einen Ort lokalisieren',
                    'semester'   => 1,
                    'pdf'        => [6],
                    'ziele'      => ['Sprachen und Nationalitäten nennen', 'Einen Ort lokalisieren'],
                    'stuetzen'   => ['Was sprichst du?', 'Was bist du?', 'Woher kommst du?', 'Woher kommen Sie?', 'Wohin gehst du?'],
                    'ressourcen' => ['W-Fragen (wie? wer? wo?)', 'Präsens von „sprechen“', 'W-Fragen: woher? wohin?', 'Das Personalpronomen du und die Höflichkeitsform'],
                ],
                [
                    'title'      => 'Die Zahlen von 0 bis 20; eine Person erfragen',
                    'semester'   => 1,
                    'pdf'        => [7],
                    'ziele'      => ['Die Zahlen (von 0 bis 20)', 'Eine Person erfragen (Name, Vorname, Alter)'],
                    'stuetzen'   => ['Wie alt bist du?', 'Hast du einen Brieffreund?'],
                    'ressourcen' => ['Präsens von sein', 'Ja, nein und doch: Antworten', 'Präsens von haben'],
                ],
                [
                    'title'      => 'Etwas kaufen und bezahlen',
                    'semester'   => 1,
                    'pdf'        => [8],
                    'ziele'      => ['Etwas kaufen und bezahlen'],
                    'stuetzen'   => ['Was kostet eine Ansichtskarte?'],
                    'ressourcen' => ['Personalpronomen im Plural', 'Präsens von wohnen', 'Substantive im Nominativ (bestimmte und unbestimmte Artikel)', 'Die Groß- und Kleinschreibung'],
                ],
            ],
        ],
        2 => [
            'title'     => 'Haus und Familie',
            'uebungen'  => [5, 6],
            'loesungen' => [20, 21],
            'einheiten' => [
                [
                    'title'      => 'Familienmitglieder benennen',
                    'semester'   => 1,
                    'pdf'        => [9, 10],
                    'ziele'      => ['Familienmitglieder benennen', 'Die Zahlen von 20 bis 100'],
                    'stuetzen'   => ['Text: „Ich und meine Familie“'],
                    'ressourcen' => ['Possessivpronomen im Singular', 'Possessivpronomen im Plural'],
                ],
                [
                    'title'      => 'Telefonnummer erfragen; ein Haus beschreiben',
                    'semester'   => 1,
                    'pdf'        => [11],
                    'ziele'      => ['Telefonnummer erfragen', 'Ein Haus beschreiben', 'Hausmöbel benennen'],
                    'stuetzen'   => ['Wie ist die Telefonnummer von…?', 'Müllers Haus'],
                    'ressourcen' => ['Die Negation mit kein und nicht', 'Plural der Substantive'],
                ],
                [
                    'title'      => 'Wiederholung: Mein Fotoalbum',
                    'semester'   => 1,
                    'pdf'        => [12],
                    'ziele'      => ['Wiederholung'],
                    'stuetzen'   => ['Dialog: „Mein Fotoalbum“'],
                    'ressourcen' => ['Die Demonstrativpronomen', 'Ordnungszahlen'],
                ],
            ],
        ],
        3 => [
            'title'     => 'Schule und Unterricht',
            'uebungen'  => [7, 8],
            'loesungen' => [21, 21],
            'einheiten' => [
                [
                    'title'      => 'Über Schule sprechen; Schulsachen benennen',
                    'semester'   => 1,
                    'pdf'        => [13],
                    'ziele'      => ['Über Schule sprechen', 'Schulsachen benennen'],
                    'stuetzen'   => ['„Meine Schule – deine Schule“', '„Schulsachen“'],
                    'ressourcen' => ['Das Kompositum: Substantiv + Substantiv', 'Der Akkusativ'],
                ],
                [
                    'title'      => 'Fächer und Stundenplan; Zahlen von 100 bis 1000',
                    'semester'   => 1,
                    'pdf'        => [14],
                    'ziele'      => ['An einer Diskussion teilnehmen', 'Über Fächer und Stundenplan sprechen', 'Die Zahlen von 100 bis 1000', 'Das Rechnen'],
                    'stuetzen'   => ['Wie findest du …?', 'Der Stundenplan von Alex', '„Wie viel ist…?“'],
                    'ressourcen' => ['Präpositionen mit Akkusativ (für, ohne, gegen…)'],
                ],
                [
                    'title'      => 'Besitzverhältnisse erfragen; um Hilfe bitten',
                    'semester'   => 2,
                    'pdf'        => [15],
                    'ziele'      => ['Besitzverhältnisse erfragen', 'Um Hilfe bitten', 'Phonetik / Wiederholung'],
                    'stuetzen'   => ['„Wem gehört was?“', '„Was hast du gestern gemacht?“'],
                    'ressourcen' => ['Verben mit Dativ', 'Präpositionen mit Dativ (mit, von, zu…)', 'Perfekt der regelmäßigen Verben'],
                ],
            ],
        ],
        4 => [
            'title'     => 'Zeit und Wetter',
            'uebungen'  => [9, 10],
            'loesungen' => [22, 22],
            'einheiten' => [
                [
                    'title'      => 'Jahreszeiten, Monate und Wochentage',
                    'semester'   => 2,
                    'pdf'        => [16],
                    'ziele'      => ['Jahreszeiten, Monate und Wochentage'],
                    'stuetzen'   => ['Text: Zeit und Wetter', '„Was macht Lisa heute?“'],
                    'ressourcen' => ['Der Komparativ und der Superlativ', 'Stellung des Verbs im Satz'],
                ],
                [
                    'title'      => 'Uhrzeit; Zahlen von 100 bis 1000',
                    'semester'   => 2,
                    'pdf'        => [17],
                    'ziele'      => ['Uhrzeit (privat / offiziell)', 'Die Zahlen (von 100 bis 1000)', 'Phonetik / Wiederholung'],
                    'stuetzen'   => ['„Ich höre immer den Wetterbericht“', '„Wann…?“ – „Geburtstage, Geburtsjahre, Lebenszeit“'],
                    'ressourcen' => ['Kompositum: Substantiv + Substantiv', 'Antworten mit: am / im / um'],
                ],
                [
                    'title'      => 'Was hast du gestern gemacht? – Ein Tagesablauf',
                    'semester'   => 2,
                    'pdf'        => [18],
                    'ziele'      => ['„Was hast du gestern gemacht?“'],
                    'stuetzen'   => ['Text: Ein Tagesablauf', 'Wie spät ist es?', 'Wie viel Uhr ist es?'],
                    'ressourcen' => ['Perfekt ohne „ge-“'],
                ],
            ],
        ],
        5 => [
            'title'     => 'Freizeit',
            'uebungen'  => [11, 12],
            'loesungen' => [22, 23],
            'einheiten' => [
                [
                    'title'      => 'Hobbys, Verkehrsmittel und Orientierung',
                    'semester'   => 2,
                    'pdf'        => [19],
                    'ziele'      => ['Über Hobbys und Freizeitaktivitäten sprechen', 'Verkehrsmittel nennen', 'Nach dem Weg fragen (Orientierung)'],
                    'stuetzen'   => ['Text: „Unsere Hobbys“', 'Wie komme ich zum Brandenburger Tor?', 'Ich mache einen Schwimmkurs, weil…', 'Mit fünfzehn spielte ich gern.'],
                    'ressourcen' => ['Kausalsatz mit „weil“', 'Präteritum der regelmäßigen Verben'],
                ],
                [
                    'title'      => 'Sich verabreden',
                    'semester'   => 2,
                    'pdf'        => [20],
                    'ziele'      => ['Sich verabreden', 'Eine Einladung akzeptieren / ablehnen'],
                    'stuetzen'   => ['Ich interessiere mich für…', 'Bist du schon einmal in Deutschland gewesen?', '„Seit einem Monat habe ich nichts von dir…“'],
                    'ressourcen' => ['Reflexive Verben', 'Perfekt von sein und haben', 'Präpositionen + Dativ'],
                ],
                [
                    'title'      => 'Wiederholung: Präteritum von sein und haben',
                    'semester'   => 2,
                    'pdf'        => [21],
                    'ziele'      => ['Phonetik', 'Wiederholung'],
                    'stuetzen'   => ['„Wo warst du gestern?“'],
                    'ressourcen' => ['Präteritum von sein', 'Präteritum von haben'],
                ],
            ],
        ],
        6 => [
            'title'     => 'Mensch und Gesundheit',
            'uebungen'  => [13, 14],
            'loesungen' => [23, 24],
            'einheiten' => [
                [
                    'title'      => 'Körperteile benennen; Schmerzen lokalisieren',
                    'semester'   => 2,
                    'pdf'        => [22],
                    'ziele'      => ['Körperteile benennen', 'Schmerzen lokalisieren', 'Ratschläge geben / um Ratschläge bitten'],
                    'stuetzen'   => ['„Der Mensch und sein Körper“', 'Text: Der menschliche Körper', '„Wem tut was weh?“', 'Wessen Arbeit ist interessant?'],
                    'ressourcen' => ['Das Kompositum', 'Der Genitiv'],
                ],
                [
                    'title'      => 'Erzählen, wie etwas passiert ist',
                    'semester'   => 3,
                    'pdf'        => [23],
                    'ziele'      => ['Erzählen, wie etwas passiert ist'],
                    'stuetzen'   => ['Dialog: „Beim Arzt“', '„Herr Schneider hat diese Nacht gut geschlafen“'],
                    'ressourcen' => ['Modalverben sollen / müssen (Präsens)', 'Modalverb dürfen', 'Perfekt der unregelmäßigen Verben'],
                ],
                [
                    'title'      => 'Ein Unfall ist passiert',
                    'semester'   => 3,
                    'pdf'        => [24],
                    'ziele'      => ['Ein Unfall ist passiert'],
                    'stuetzen'   => ['„Der Arzt, der mich operiert hat“'],
                    'ressourcen' => ['Präteritum der unregelmäßigen Verben', 'Der Relativsatz im Nominativ und Akkusativ'],
                ],
            ],
        ],
        7 => [
            'title'     => 'Essen und Trinken',
            'uebungen'  => [15, 16],
            'loesungen' => [24, 24],
            'einheiten' => [
                [
                    'title'      => 'Lebensmittel und Mahlzeiten benennen',
                    'semester'   => 3,
                    'pdf'        => [25],
                    'ziele'      => ['Die Lebensmittel und Mahlzeiten benennen'],
                    'stuetzen'   => ['„Wie essen die Deutschen?“', 'Die Mahlzeiten in Deutschland', '„Ich mag keinen Orangensaft“', '„Frau Müller kann heute nicht einkaufen.“'],
                    'ressourcen' => ['Modalverben: mögen / können / wollen'],
                ],
                [
                    'title'      => 'Im Restaurant bestellen und bezahlen',
                    'semester'   => 3,
                    'pdf'        => [26],
                    'ziele'      => ['Im Restaurant bestellen und bezahlen'],
                    'stuetzen'   => ['„Frau Wagner geht mit ihrem Mann ins Restaurant“', '„Wohin gehen die Leute?“'],
                    'ressourcen' => ['Wortbildung', 'Aktionsverben: wohin?'],
                ],
                [
                    'title'      => 'Lebensmittel einkaufen',
                    'semester'   => 3,
                    'pdf'        => [27],
                    'ziele'      => ['Lebensmittel im Supermarkt / auf dem Markt einkaufen'],
                    'stuetzen'   => ['„Lebensmittel und Preise“', 'Kochrezept', 'Wo steht die Flasche?'],
                    'ressourcen' => ['Positionsverben: wo?', 'Gemischte Präpositionen'],
                ],
            ],
        ],
        8 => [
            'title'     => 'Aussehen und Charakter',
            'uebungen'  => [17, 18],
            'loesungen' => [24, 25],
            'einheiten' => [
                [
                    'title'      => 'Personen beschreiben und vergleichen',
                    'semester'   => 3,
                    'pdf'        => [28],
                    'ziele'      => ['Personen beschreiben und vergleichen'],
                    'stuetzen'   => ['Text: „Meine neue Freundin“', '„Wie sehen diese Personen aus?“'],
                    'ressourcen' => ['Die Personalpronomen im Nominativ / Akkusativ'],
                ],
                [
                    'title'      => 'Vom Alltagsleben sprechen',
                    'semester'   => 3,
                    'pdf'        => [29],
                    'ziele'      => ['Vom Alltagsleben sprechen', 'Über Eltern-Kinder-Verhältnisse sprechen'],
                    'stuetzen'   => ['Dialog: „Wie verstehst du dich mit deinen Eltern?“', 'Kleidung'],
                    'ressourcen' => ['Adjektivdeklination mit bestimmten und unbestimmten Artikeln im Nominativ / Akkusativ'],
                ],
                [
                    'title'      => 'Meine Eltern verstehen mich gut',
                    'semester'   => 3,
                    'pdf'        => [30],
                    'ziele'      => ['Meine Eltern verstehen mich gut'],
                    'stuetzen'   => [],
                    'ressourcen' => ['Die Personalpronomen Nominativ / Akkusativ (Wiederholung)', 'Die Personalpronomen im Dativ'],
                ],
                [
                    'title'      => 'Allgemeine Wiederholung',
                    'semester'   => 3,
                    'pdf'        => [31],
                    'ziele'      => ['Wiederholung zum Sprechen / Lesen und Schreiben', 'Allgemeine Wiederholung'],
                    'stuetzen'   => [],
                    'ressourcen' => [],
                ],
            ],
        ],
    ],
];
