# TODOS

## Reisezeit / Klimadaten

### Ersatz-Abruf über das gerasterte ERA5-Dataset

**What:** Zweiten Abrufweg über `reanalysis-era5-single-levels` (gerastert, ein Rasterpunkt je Koordinate) bauen, der dieselben Tageswerte in `climate_days` schreibt.

**Why:** Der genutzte Datensatz `reanalysis-era5-single-levels-timeseries` ist laut ECMWF experimentell; Format oder Verfügbarkeit können sich kurzfristig ändern. Ohne Ersatz stehen die monatlichen Updates still.

**Context:** Spec `docs/superpowers/specs/2026-12-09-reisezeit-design.md` (Datenquelle, Nicht-Ziele, Review T1). Die Berechnung ab den Tageswerten bleibt gleich; nur `CdsClient`-Anfrage und Einlesen (NetCDF/GRIB statt CSV) sind neu. Einstieg: Anfrage mit `area` um die Koordinate, Variablen wie im Zeitreihen-Abruf.

**Effort:** M
**Priority:** P3
**Depends on:** Reisezeit Teil A (A2, A3) fertig

### Quelle für Sonnenstunden finden

**What:** Eine Datenquelle für mittlere Sonnenstunden je Monat und Ort finden und `sunshine_h` im Datenvertrag befüllen.

**Why:** Das Feld ist im Vertrag vorgesehen, bleibt aber `null`; Sonnenstunden gehören zu den meistgesuchten Angaben bei der Reisezeit.

**Context:** Der ERA5-Zeitreihen-Datensatz liefert keine Sonnenscheindauer (Spec `docs/superpowers/specs/2026-12-09-reisezeit-design.md`, Review T2). Kandidaten prüfen (Lizenz, Abdeckung der Testorte, Zeitraum 1991–2020), dann als weitere Kennzahl in `climate_normals`.

**Effort:** M
**Priority:** P3
**Depends on:** Reisezeit Teil A fertig

### Dauerhaft weggefallene Touren aufräumen

**What:** Touren, die länger als 90 Tage in DE und EN nicht mehr angeboten werden, im Relation Manager „Touren“ als „dauerhaft weg“ kennzeichnen und löschbar machen.

**Why:** Teil C behält weggefallene Touren absichtlich, damit sie bei Rückkehr wieder an ihre Position rücken; ohne Aufräumen wachsen die Listen mit toten Einträgen.

**Context:** Spec `docs/superpowers/specs/2026-12-11-reisezeit-touren-design.md` (C2 `unavailable_since_de/_en`, C5, D61). Einstieg: Filter und Kennzeichen über `unavailable_since_*` < heute − 90 Tage in beiden Sprachen.

**Effort:** S
**Priority:** P3
**Depends on:** Reisezeit Teil C umgesetzt

### Tour-Inhalte bei mehreren Queue-Workern atomar ändern

**What:** `TourCheckService::checkApi()` liest das ganze `content`-JSON, ändert eine Sprache und speichert die ganze Spalte. Bei mehr als einem Worker können sich die DE- und EN-Prüfung derselben Tour überschreiben. Lösung: nur den Sprachschlüssel aktualisieren (JSON-Pfad-Update) oder die Zeile sperren.

**Why:** Live läuft genau ein Worker, deshalb heute kein Problem. Wird ein zweiter Worker eingerichtet, kann eine Sprache ihre Tour-Daten verlieren.

**Context:** Review 14.12.2026 (Travelworker, Hinweis 7).

**Effort:** S
**Priority:** P3
**Depends on:** zweiter Queue-Worker

## WordPress

### Kleinere Absicherungen am Reisezeit-Endpunkt (Attraction Manager)

**What:** (1) Ersten Push eines Orts gegen Gleichzeitigkeit absichern (`SELECT … FOR UPDATE` oder `INSERT … ON DUPLICATE KEY UPDATE` in `class-travel-place-store.php`). (2) Fehlt im `tours`-Objekt eine Jahreszeit, die gespeicherte Jahreszeit behalten statt auf `null` zu setzen (`class-travel-place-tours.php`).

**Why:** (1) Zwei gleichzeitige erste Pushes eines neuen Orts: der zweite scheitert am Unique-Key mit 500; heilt sich über den Retry von Travelworker, erzeugt aber einen Logeintrag. (2) Heute sendet Travelworker immer alle fünf Schlüssel; ein künftiger Absender mit Teilobjekt würde Touren löschen.

**Context:** Review 14.12.2026 (Attraction Manager, Hinweise 2 und 4), kein Fehler im heutigen Ablauf.

**Effort:** S
**Priority:** P3
**Depends on:** keine

### Partnerseite im Cache leeren, wenn eine Übersetzung veröffentlicht wird

**What:** Beim Veröffentlichen einer Seite mit MultilingualPress-Verknüpfung auch den WP-Rocket-Cache der verknüpften Seite auf der anderen Site leeren.

**Why:** Sonst fehlt auf der schon veröffentlichten Seite das hreflang zur neuen Übersetzung, bis Rocket den Cache von selbst erneuert (bis zu 10 h). Gefunden bei der Abnahme B8 (14.12.2026): DE-Herbstseite ohne `en-GB`, weil sie gecacht wurde, als die EN-Seite noch Entwurf war.

**Context:** Betrifft alle Beitragstypen, nicht nur `reisezeit`; vorhandenes Verhalten von MultilingualPress zusammen mit WP Rocket. Einstieg: `transition_post_status` → verknüpfte Seiten über `ContentRelations::relations()` → `switch_to_blog()` + `rocket_clean_post()`.

**Effort:** S
**Priority:** P3
**Depends on:** keine

### Weiterleitung alter Reisezeit-URLs nach Kategorie-Wechsel

**What:** Wenn eniky-travel beim Push die Kategorie einer Reisezeit-Seite nachzieht (D36), den alten Pfad an der Seite merken und per 301 auf die neue URL weiterleiten.

**Why:** Ortswechsel sind selten, aber dann liefert die alte Adresse 404, Rankings und Links gehen verloren.

**Context:** Spec `docs/superpowers/specs/2026-12-10-reisezeit-plugin-design.md` (R13/D36, D48). Alte Pfade als Post-Meta-Liste an der Seite; das Routing prüft sie, bevor es 404 liefert.

**Effort:** S
**Priority:** P3
**Depends on:** Reisezeit Teil B

### URL-Abgleich vor dem Entfernen von Permalink Manager Pro

**What:** Vor dem Entfernen von Permalink Manager Pro alle von ihm verwalteten URIs mit den Standard-Permalinks vergleichen, für jede Abweichung eine Weiterleitung oder eigene Regel anlegen und `overview` ohne das Plugin routen.

**Why:** Permalink Manager Pro verwaltet 1 408 Adressen auf vonortzuort.reisen (und die EN-Site); ohne Abgleich brechen Adressen beim Entfernen still weg, Rankings und Backlinks gehen verloren.

**Context:** Entscheidung Patrick 11.12.2026: PMP wird von den Seiten entfernt. Spec `docs/superpowers/specs/2026-12-10-reisezeit-plugin-design.md` (Bestand, R1, D47). `overview` nutzt heute die PMP-Permastruktur `%category%/%overview%` (`eniky-travel/inc/cpt-overview.php`). Das URL-Skript aus Teil B (D33) vergleicht Status und Canonical vorher/nachher und lässt sich auf alle URIs erweitern.

**Effort:** M
**Priority:** P2
**Depends on:** URL-Skript aus Reisezeit Teil B (D33)

### Monatsbewertungen für Orte ohne Meer senden

**What:** Bei Orten ohne Meerpunkt gilt ein Monat als vollständig, wenn Wetter und Andrang gesetzt sind; WordPress blendet die Baden-Spalte aus.

**Why:** `PlacePayloadBuilder` sendet nur Monate mit allen drei Werten (`isRated()`); Baden bleibt ohne Meer immer leer, deshalb erscheint bei Städten, Ski- und Binnenorten nie eine Monatsampel.

**Context:** Befund 3 des Plan-Reviews zum Recherche-Import (`docs/superpowers/specs/2026-12-15-recherche-import-design.md`, R5, 19.12.2026). Einstieg: `PlaceMonth::isRated()`, `PlacePayloadBuilder.php:57`, Monatstabelle in eniky-travel `render.php`.

**Depends on:** nichts; unabhängig vom Recherche-Import.
