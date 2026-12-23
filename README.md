# Deutsch Bac – Lernplattform für algerische Gymnasiasten

Eine komplette Web-Lernplattform, mit der algerische Gymnasiasten Deutsch für das
Abitur (Baccalauréat) lernen. Die Plattform läuft online und wird von echten
Schülern benutzt.

## Was die Plattform kann

- **BAC (3AS):** 53 Lektionen mit Lesetext, Erklärvideos und Übungen
- **2AS:** 8 Themen mit 26 Einheiten, eigenen Übungen und Prüfungen
  (2 Prüfungen pro Semester, mit Timer und Note /20)
- **Offizielle Bac-Prüfungen 2014–2026** als PDFs mit Musterlösungen
  (nur für eingeloggte Schüler)
- **Schüler-Login und Registrierung** (auch Google-Login), Profil mit
  Foto, Wilaya und Schule, Oberfläche auf **Deutsch und Arabisch**
- **Übungen mit Punkten:** Multiple Choice, Richtig/Falsch, Lückentext,
  Zuordnung und Schreibaufgaben mit automatischer Prüfung;
  Rangliste der Schüler, Punkte getrennt für 3AS und 2AS
- **Bezahl- und Freischaltsystem:** Video 1 jeder Lektion ist gratis,
  der Rest wird nach Kauf freigeschaltet (12 Monate Zugang).
  Zahlung per CCP/BaridiMob mit Beleg-Upload und manueller Freischaltung
  im Admin-Bereich, zusätzlich Online-Zahlung per Chargily (CIB/EDAHABIA)
  mit Webhook
- **Admin-Bereich:** Schüler, Käufe und Belege prüfen, Lektionen und Texte
  verwalten, Termine für Live-Stunden anlegen
- **Terminbuchung:** Nur Käufer können Termine buchen (Tag → Uhrzeit)
- **Schutz:** Ein Gerät pro Konto (zweite Anmeldung meldet die erste ab),
  Wasserzeichen mit Schülername auf den Videos

## Technik

- **PHP** (ohne Framework, eigenes Routing und eigene Libs)
- **MySQL / MariaDB** mit Migrationen (`database/`)
- **HTML, CSS, JavaScript** (Vanilla, kein Build-Schritt)
- Konfiguration über `.env` (siehe `.env.example`) – keine Secrets im Code
- Hosting auf Shared Hosting (InfinityFree) bzw. lokal mit XAMPP

## Projektstruktur

```
├── *.php              Seiten (Start, Login, Lektionen, Übungen, Kauf, Admin …)
├── config/            Auth, Datenbank, Zugang/Paywall, Chargily, Sprache DE/AR
├── database/          SQL-Schema und Migrationen
├── tools/             Skripte und Daten für die Übungen
└── .env.example       Beispiel-Konfiguration (ohne echte Werte)
```

## Was ich gelernt habe

- Wie man ein komplettes Produkt baut: von der Idee über Datenbank-Design,
  Login und Bezahlschranke bis zum echten Betrieb mit Schülern
- Sessions sicher verwalten (Ein-Gerät-Schutz, CSRF-Schutz)
- Zahlungsabläufe in Algerien abbilden: CCP-Beleg-Upload mit manueller
  Prüfung und automatische Freischaltung per Chargily-Webhook
- Zweisprachige Oberfläche (Deutsch/Arabisch, auch RTL-Texte) pflegen
- Für echte Nutzer bauen: einfache Bedienung ist wichtiger als Effekte –
  Schüler müssen die Plattform ohne Erklärung verstehen

## Autor

Souheil Merabti, Constantine (Algerien) – Deutschlehrer und
Softwareentwickler bei 3E Consulting.

> Hinweis: Die Lektions- und Übungsinhalte (Content-Konfigurationen) sind aus urheberrechtlichen Gründen nicht Teil dieses Repositorys.
