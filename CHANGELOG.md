# Changelog

Alle wichtigen Änderungen an Travelworker. Format nach [Keep a Changelog](https://keepachangelog.com/de/1.1.0/), Versionen nach [Semantic Versioning](https://semver.org/lang/de/).

Die Versionsnummer steht nur in `VERSION`. Sie wird beim Release erhöht; neue Einträge kommen bis dahin unter „Unveröffentlicht“.

## [Unveröffentlicht]

## [1.7.1] - 2027-01-01

### Geändert

- Der Recherche-Prompt gibt eine aus den Klimawerten berechnete Zusammenfassung vor: Spannen je Jahreszeit, nassester, trockenster, wärmster und kältester Monat, Badezeit nach Ampelregel. Spannen, Superlative und Badezeiten darf die KI nur von dort übernehmen.
- Texte müssen zu den Ampeln passen (grün = gut, gelb = bedingt, rot = schlecht). Saisonkarten und Monatskommentare nennen keine Klimazahlen mehr.
- Vor dem Import-JSON verlangt der Prompt eine Prüfliste, die jede Klimazahl der Texte mit Tabelle und Zusammenfassung abgleicht.

### Behoben

- Der Prompt enthielt als Beispiel fürs Runden „rund 195 mm“; die KI hat die Zahl in Texte übernommen. Beispiele nennen keine Klimazahlen mehr.

## [1.7.0] - 2027-01-01

Braucht eniky-travel 1.3.0 für den Import der Seiten (vorher hochladen).

### Neu

- „Recherche importieren“ übernimmt Teil A der KI-Antwort (Monatsbewertungen und Events) aus dem Abschnitt „E. Import“. Nur leere Werte werden gefüllt, vorhandene Events bleiben, ungültige Werte werden gemeldet. Passt der Ort nicht, wird nichts gespeichert.
- Der Recherche-Prompt verlangt am Ende JSON-Blöcke zum Import (Abschnitt E), gibt Ortsschlüssel und Sprache wörtlich vor und enthält Standardregeln für die Ampel mit begründeter Ausnahme.
- Im Prompt-Dialog legt „Teil A (Bewertungen und Events) abfragen“ fest, ob Teil A abgefragt wird; bei Englisch ist es aus.

### Geändert

- Die Gruppe „WordPress“ in der Kopfzeile des Orts heißt jetzt „Recherche & WordPress“.
- Im Bericht der KI stehen je Feld nur Quellen und Hinweise, die Texte nur im JSON.

### Behoben

- Der Button „Kopieren“ im Recherche-Prompt ist jetzt ein Filament-Button mit Symbol und immer sichtbar; vorher hing seine Farbe am Theme-Build.

## [1.6.1] - 2026-12-31

### Behoben

- Abhängigkeiten mit Sicherheitsmeldungen aktualisiert. npm: axios 1.22.0 (GHSA-6746-99mh-37fc, GHSA-26pv-57r2-4g6r) und postcss-selector-parser 6.1.6 (GHSA-67xj-gfww-g738).
- Composer: egulias/email-validator, kirschbaum-development/eloquent-power-joins, league/commonmark, masterminds/html5, nesbot/carbon, nette/utils und openspout/openspout auf Versionen ohne bekannte Lücken; dabei Laravel 12.78.0 und Symfony 7.4.28.

## [1.6.0] - 2026-12-31

Braucht Attraction Manager 1.10.0 (vorher hochladen) und eniky-travel 1.2.0. Nach dem Deploy `php artisan migrate` und `php artisan queue:restart`.

### Neu

- Touren gibt es je Ort nur noch einmal. Im Relation Manager „Touren“ listet der Reiter „Alle Touren“ jede Tour einmal mit ihren Seiten, je Seite und Sprache gibt es einen eigenen Reiter (z. B. „Sommer EN“).
- Im Dialog „Bearbeiten“ wird für jede Tour je Sprache festgelegt, auf welchen Seiten sie erscheint. Neu angehakte Seiten hängen die Tour hinten an und prüfen sie sofort.
- Jede Seite hat in DE und EN eine eigene Reihenfolge (Ziehen und Ablegen im Seiten-Reiter). „Von dieser Seite entfernen“ nimmt die Tour nur von dieser Seite.
- Beschreibung DE und EN je Tour mit Fett und Link (nur https://), auf der Karte unter dem Titel. Neue Viator-Touren bekommen den Viator-Text als Vorlage, „Beschreibung von Viator laden“ ersetzt ihn auf Wunsch.

### Geändert

- „Touren suchen“ und „GYG-Tour hinzufügen“ arbeiten im Reiter einer Seite und hängen die Tour nur an diese Seite in dieser Sprache. Eine schon vorhandene Tour wird wiederverwendet statt doppelt angelegt.
- Die nächtliche Prüfung prüft je Sprache nur Touren, die in dieser Sprache auf mindestens einer Seite angehakt sind. Das gilt auch für die fünf GYG-Prüfungen je Nacht.
- Die Migration führt doppelte Touren eines Orts zusammen (die zuletzt geprüfte bleibt) und übernimmt Seite und Reihenfolge für DE und EN. Abweichende Titel oder Adressen manueller GYG-Touren stehen im Log.

## [1.5.1] - 2026-12-20

### Behoben

- Abhängigkeiten mit Sicherheitsmeldungen aktualisiert (u. a. Laravel 12.77, Filament 3.3.62, Livewire 3.8.15, Guzzle 7.19, Symfony 7.4.27). Laravel Boost (nur Entwicklung) auf 2.x.
- Vite (nur Entwicklung) auf 6.4.6: Der Entwicklungsserver ließ sich bei Freigabe im Netzwerk von außen zum Ausführen von Code missbrauchen (GHSA-p4f5-76q4-ffq7).

## [1.5.0] - 2026-12-15

### Geändert

- Jeder Ort hat alle 12 Monatsbewertungen. Neue Orte bekommen sie beim Anlegen, bestehende per Migration; vorhandene Bewertungen bleiben.
- Wetter, Baden und Andrang werden direkt in der Liste gewählt und sofort gespeichert. Neu, Bearbeiten und Löschen entfallen.
- Ein Monat darf noch unbewertet sein. An WordPress und in den Recherche-Prompt gehen nur Monate mit allen drei Werten.

## [1.4.1] - 2026-12-15

### Geändert

- Unter der Meerkarte steht der Rasterpunkt, den Copernicus für die Wassertemperatur nimmt, mit Link zum Prüfen auf der Karte.

### Behoben

- Liefert der Abruf für das Meer keine Wassertemperatur, weil der Rasterpunkt an Land liegt, nennt die Meldung jetzt den Rasterpunkt und sagt, was zu tun ist. Bisher fehlten die Werte ohne Hinweis.

## [1.4.0] - 2026-12-15

Braucht weiterhin Attraction Manager 1.9.0 und eniky-travel 1.1.0.

### Neu

- Reisezeit-Orte: „Koordinaten suchen“ setzt den Landpunkt über OpenStreetMap (Name EN und Land). Land- und Meerpunkt lassen sich auf je einer Karte wählen, die Kartenmitte ist der Punkt.
- „Referenzwerte ergänzen“: übernimmt fehlende Kennzahlen, etwa die Wassertemperatur nach dem Setzen des Meerpunkts, als Prüfwerte. Vorhandene Werte und Status bleiben.
- Befehl `attractions:prefill-facts-topics [--dry-run]`: belegt einmalig die Themen der Fakten-Leiste bestehender Sehenswürdigkeiten vor.
- Ablauf-Doku für die Reisezeit-Seiten (`docs/REISEZEIT_ABLAUF.md`).

### Geändert

- Karten der Orte und Sehenswürdigkeiten zoomen mit Strg bzw. ⌘ und Mausrad, normales Scrollen bewegt die Seite.
- Reiter „Referenzwerte 1991–2020“ heißt jetzt „Prüfwerte 1991–2020“ und erklärt, wofür die Werte da sind.
- Hilfetext zum Kategorie-Slug: nur der Slug der Ortskategorie, z. B. `korfu`, nicht `griechenland/korfu`.
- Recherche-Prompt: Ohne Meerpunkt sagt er, warum die Wassertemperatur fehlt, und nennt ERA5 (Wasser) nicht mehr als Quelle.

### Behoben

- Karten lagen über der Benachrichtigungsleiste und den Modalen.

## [1.3.0] - 2026-12-14

Braucht Attraction Manager 1.9.0 und eniky-travel 1.1.0.

### Neu

- Reisezeit-Orte in Filament: Orte mit Koordinaten, Meerespunkt, Monatsbewertungen (Wetter, Baden, Andrang) und Events.
- Klimadaten aus Copernicus (ERA5-Land, ERA5): Abruf im Hintergrund, Berechnung der Monatswerte für die letzten fünf Jahre und 1991–2020, Prüfung und Freigabe.
- Push der Orte an die deutsche und die englische Seite, je Sprache mit eigenem Stand.
- Touren für die Jahreszeiten-Seiten: Viator per API, GetYourGuide von Hand mit Linkprüfung, nächtliche Prüfung um 04:30 mit Meldung bei fehlendem Ersatz.
- Recherche-Prompt für die Reisezeit-Seiten eines Orts, mit den vorhandenen Klimawerten und den fehlenden Werten.
- Fakten-Leiste und kompaktes Fakten-Widget je Sehenswürdigkeit, mit Nahverkehr und Parken.
- Preis-Widget mit Übersetzung der Preistexte.
- Sehenswürdigkeiten kopieren, auf Wunsch synchronisieren und alle Widgets erneuern.
- Nur geänderte Sehenswürdigkeiten und Widgets werden synchronisiert.
- Versionsnummer in der Fußzeile von Filament.

### Geändert

- Laravel 12 (vorher Laravel 10), PHP 8.3.
- Formular der Sehenswürdigkeiten in Tabs, Tabs bleiben beim Scrollen sichtbar.
- Neues Design der Widgets, mit Bewertungstext.

### Behoben

- Saisondaten in den strukturierten Daten als volles Datum, Sonderzeichen korrekt kodiert.
- Fehler beim Synchronisieren werden mit Grund gemeldet statt als gelöscht.
- Abhängigkeiten mit Sicherheitsmeldungen aktualisiert.
- Nach der Klimaberechnung wird je Sprache im Hintergrund an WordPress gesendet. Ein langsames WordPress führt nicht mehr zur falschen Meldung „konnten nicht berechnet werden“.
- Ändert die nächtliche Tourprüfung etwas, wird der Push sofort eingeplant. Bricht die Prüfung danach ab, bleibt die Seite nicht veraltet.
- Bricht die Verarbeitung eines Klimadaten-Abrufs ab, wird der Abruf als fehlgeschlagen markiert und gemeldet. Bisher hing er bis zur 48-Stunden-Zeitüberschreitung.
- Touren ohne verlinkbare Adresse oder Titel zählen nicht mehr als gezeigt. Spalte „gezeigt“ und Meldung „weniger als drei Touren“ passen jetzt zu den Karten auf der Seite.
- Wird ein Ort während eines laufenden Pushs geändert, wird der nächste Push sofort eingeplant statt verworfen.
- Die Suchergebnisse im Dialog „Touren suchen“ lassen sich im Browser nicht mehr verändern.

## [1.2.0] - 2026-04-27

Ältere Versionen sind nur als Git-Tags dokumentiert.
