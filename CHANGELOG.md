# Changelog

Alle wichtigen Änderungen an Travelworker. Format nach [Keep a Changelog](https://keepachangelog.com/de/1.1.0/), Versionen nach [Semantic Versioning](https://semver.org/lang/de/).

Die Versionsnummer steht nur in `VERSION`. Sie wird beim Release erhöht; neue Einträge kommen bis dahin unter „Unveröffentlicht“.

## [Unveröffentlicht]

## [1.3.0] - noch nicht veröffentlicht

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
