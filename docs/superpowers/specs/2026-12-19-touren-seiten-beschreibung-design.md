# Reisezeit-Seiten, Teil C2: Touren einmal anlegen, je Seite und Sprache zuordnen, Beschreibung

Stand: 19.12.2026, nach Plan-Review (D1–D4, Outside Voice eingearbeitet). Grundlage: [Spec Teil C](2026-12-11-reisezeit-touren-design.md). Diese Spec geht Teil C vor, wo sie etwas anderes sagt.

## Absicht

Heute gehört eine Tour (`place_tours`) zu genau einer Saison-Seite. Soll dieselbe Tour auf mehreren Seiten erscheinen, legt Patrick sie mehrfach an, mit eigener Prüfung, eigenem Status und eigenem Inhalt. Die Sprache ist nicht wählbar: Eine Tour erscheint in jeder Sprache, in der sie aktiv ist.

Künftig gibt es jede Tour pro Ort einmal. Patrick legt fest, auf welchen der zehn Seiten (5 Seiten × DE/EN) sie erscheint, in welcher Reihenfolge je Seite und Sprache, und gibt ihr je Sprache eine Beschreibung mit Fett und Link. Jede Änderung geht wie bisher an beide Sprachen in WordPress.

Die Events (`place_events`) bleiben unverändert.

## Entscheidungen von Patrick (19.12.2026)

- **D84 Eine Tour, viele Seiten:** Jede Tour gibt es pro Ort einmal (eindeutig über Anbieter und Produktcode). Die Zuordnung zu Seiten ist je Sprache einstellbar.
- **D85 Getrennte Reihenfolge je Sprache:** Jede Seite hat in DE und EN eine eigene Reihenfolge.
- **D86 Beschreibung je Sprache:** Felder „Beschreibung DE“ und „Beschreibung EN“ mit Editor nur für Fett und Link. Die Karte zeigt die Beschreibung unter dem Titel.
- **D87 Vorausfüllen aus Viator nur beim Hinzufügen und auf Knopfdruck:** Beim Hinzufügen einer Viator-Tour wird die leere Beschreibung je Sprache aus der Viator-Beschreibung gefüllt. Die tägliche Prüfung überschreibt die Beschreibung nie. Ein Knopf „Beschreibung von Viator laden“ ersetzt sie auf Wunsch (mit Bestätigung).
- Weiter gilt: Pro Seite und Sprache werden die ersten drei verfügbaren Touren gezeigt, die übrigen rücken nach (C4). Meldungen je Seite und Sprache bleiben (M3).

## Datenmodell

### `place_tours` (eine Zeile je Tour und Ort)

- Entfallen: `season`, `position`.
- Neu: `description_de` (TEXT, null), `description_en` (TEXT, null): bereinigtes HTML.
- Eindeutig: `(place_id, provider, product_code)` statt `(place_id, season, provider, product_code)`.
- Status, Prüfzeiten und `content` bleiben je Tour und Sprache. Die Prüfung läuft also einmal je Tour statt einmal je Seite.

### Neu: `place_tour_slots` (Platzierung einer Tour auf einer Seite in einer Sprache)

| Spalte | Typ |
|---|---|
| `id` | |
| `place_tour_id` | FK, cascade delete |
| `season` | string(16), `TravelSeason` |
| `language` | string(2), `de` oder `en` |
| `position` | unsigned int |
| timestamps | |

- Eindeutig: `(place_tour_id, season, language)`.
- Kein zusätzlicher Index: Abfragen laufen immer über `place_tour_id` (Unique-Index beginnt damit) bzw. über den Join von `place_tours` (OV-Low).
- Model `PlaceTourSlot`, `PlaceTour::slots()` (hasMany). Slot-Pflege an einer Stelle: `PlaceTour::placeOn(TravelSeason, string $language)` (firstOrCreate, hinten anhängen) und `PlaceTour::removeFrom(…)`.
- `Place::tours()` sortiert nicht mehr nach `position` (Spalte entfällt), sondern nach `id` (OV-5, Place.php:123).

### Migration der vorhandenen Daten

1. Tabelle `place_tour_slots` anlegen, Beschreibungsspalten anlegen.
2. Je Ort die Zeilen mit gleichem `(provider, product_code)` zusammenführen. Gewinner: größter Wert von `GREATEST(COALESCE(checked_at_de, 0), COALESCE(checked_at_en, 0))`, bei Gleichstand kleinste `id` (OV-9). Bei manuellen GYG-Touren, deren Titel oder Adressen sich zwischen den Zeilen unterscheiden, schreibt die Migration die verworfenen Werte ins Log.
3. Für jede alte Zeile zwei Slots auf die gemeinsame Tour schreiben: `(season, de, position)` und `(season, en, position)`. Das entspricht dem heutigen Verhalten: Eine Tour erschien in jeder Sprache, in der sie aktiv war.
4. Die übrigen Duplikate löschen, **dann den neuen Unique `(place_id, provider, product_code)` anlegen** und erst danach den alten Unique-Index, den Index `(place_id, season, position)` sowie `season` und `position` löschen. MySQL braucht für den Fremdschlüssel `place_id` immer einen Index, der mit `place_id` beginnt (Befund 1).
5. `down()`: eine Zeile je Tour und Saison aus der Vereinigung der DE- und EN-Slots (Position aus DE, sonst EN); Touren ganz ohne Slot bekommen `season = overview`. Beschreibungen gehen verloren (in der Migration dokumentiert) (OV-9).

## Anzeige und Push

- `TourHtmlRenderer::renderableTours($tours, $season, $language)` liest die Slots der Seite und Sprache, sortiert nach `position`, filtert wie bisher auf Status aktiv und verlinkbar. `shownTours` nimmt die ersten drei.
- Karte: nach `<h3 class="et-rz-card__title">` folgt bei nicht leerer Beschreibung `<div class="et-rz-card__description">…</div>` mit dem bereinigten HTML der Sprache.
- `PlacePayloadBuilder` und `TourAlertService` bleiben in der Schnittstelle gleich, ihre Auswahl kommt aus den Slots. Eager Loading: `tours.slots` in PlacePayloadBuilder, `->with('slots')` in TourAlertService::update() (OV-Low) und `place.tours.slots` in der Tabelle, damit die Abfragen nicht pro Tour oder Seite wachsen (bestehender Test „tours are loaded with one query“ wird angepasst).
- Vertragsdatei: `tests/fixtures/tours-contract.html` in Travelworker **und** im Attraction Manager bekommt eine Karte mit `et-rz-card__description` (`p`, `strong`, `br`, `a rel target`). Beide Vertragstests müssen grün sein (OV-7).

## Beschreibung: Eingabe, Bereinigung, Vorausfüllen

- Editor: Filament `RichEditor` mit `toolbarButtons(['bold', 'link'])`.
- Bereinigung beim Speichern (`TourDescription::sanitize()`), erlaubt sind nur:
  - `p`, `br`, `strong` (aus `b` wird `strong`). Trix (Filament-3-Editor) schreibt Absätze als `<div>`: oberste `div` werden zu `p`, leere `<div><br></div>` entfallen (OV-1). Pflicht-Tests: Trix-Rundlauf und Viator-Vorausfüllung → bearbeiten → speichern behalten die Absätze.
  - `a` mit `href` nur `https://`. Ausgabe immer mit `rel="nofollow noopener" target="_blank"`. Ein Link ohne `https://` im Editor lehnt das Speichern mit „Links müssen mit https:// beginnen“ am Feld ab (D7); der Sanitizer bleibt zweite Sicherung.
  - Alles andere wird entfernt, der Text bleibt. Ergebnis ohne sichtbaren Text → `null`.
  - Umsetzung mit PHP `DOMDocument` (keine neue Abhängigkeit).
- Vorausfüllen übernimmt den ganzen Viator-Text mit allen Absätzen (D6).
- Viator: `description` ist laut Testdaten der API reiner Text mit `\n`. `TourOffer` bekommt `description`; jede Prüfung speichert den Rohtext in `content[Sprache].description` (R1/D3). `TourCheckService::visibleState()` lässt `description` beim Vergleich weg: Eine neue oder geänderte Viator-Beschreibung allein löst keinen Push aus, auch nicht beim ersten Lauf nach dem Deploy (OV-4, TourCheckService.php:179). Die Suchergebnisse im Livewire-Zwischenspeicher `tourSearchCache` enthalten keine Beschreibung (OV-Low). Umwandlung für das Feld: escapen, Absätze an Leerzeilen, einzelne `\n` → `<br>`. Beim Hinzufügen je Sprache aus `content` nach der sofortigen Prüfung beider Sprachen (`checkTours()` läuft ohnehin direkt danach), nur wenn die Beschreibung der Sprache leer ist. Eine wiederverwendete Tour behält ihren `content` (der Suchtreffer überschreibt nichts, OV-6).
- Knopf „Beschreibung von Viator laden“ (nur Viator-Touren): kopiert aus `content` beider Sprachen und ersetzt nach Bestätigung. Kein eigener API-Aufruf.
- GYG-Touren: nur von Hand.

## Filament (Relation Manager „Touren“)

- Reiter:
  - **Alle Touren**: jede Tour einmal. Spalten: Anbieter, Titel, Status DE/EN, geprüft, weg seit, „Seiten“ (z. B. „DE: Übersicht, Sommer · EN: Übersicht“). Aktionen: Bearbeiten, Jetzt prüfen, noch da / weg (GYG manuell), Beschreibung von Viator laden, Löschen.
  - **Je Seite und Sprache** (10 Reiter: „Übersicht DE“, „Übersicht EN“, … „Winter EN“): Touren dieser Seite in ihrer Reihenfolge, per Drag and Drop sortierbar, Spalte „gezeigt“. Aktion „Von dieser Seite entfernen“ (löscht nur den Slot).
- Umsetzung (D2, Variante c): **ein** Relation Manager auf `tours`. Reiter-Schlüssel `all` und `{season}-{language}` (z. B. `summer-en`); `activeSeason()` wird zu `activePage(): ?array{TravelSeason, string}` aus dem Schlüssel.
  - Seiten-Reiter: Abfrage `whereHas('slots', season+language)` plus `selectSub` der Slot-Position als `slot_position`; `defaultSort('slot_position')`, `reorderable('slot_position')` (OV-3).
  - „Alle Touren“: `reorderable(…, condition: false)`, Sortierung nach `id`.
  - Eigene `reorderTable(array $order)`: schreibt `place_tour_slots.position` für die aktive Seite und Sprache, nur für Touren aus `getOwnerRecord()->tours()` (IDs anderer Orte werden ignoriert, Test), dann `afterToursChanged()` (OV-3).
- Bearbeiten-Dialog (alle Touren, auch API-Touren):
  - Beschreibung DE, Beschreibung EN.
  - Seiten DE, Seiten EN: je eine CheckboxList mit den fünf Seiten. Neu angehakte Seiten hängen die Tour hinten an, abgehakte löschen den Slot.
  - Bei manuellen GYG-Touren zusätzlich wie bisher Adressen und Titel.
- „Touren suchen“ und „GYG-Tour hinzufügen“ aus einem Seiten-Reiter: Tour anlegen oder vorhandene Tour wiederverwenden, Slot nur für diese Seite in **dieser** Sprache anlegen (firstOrCreate, hinten; D5). „schon gewählt“ meint diese Seite in dieser Sprache. Aus dem Reiter „Alle Touren“: Seiten im Dialog wählen.
- Nach jeder Änderung: Meldungen DE/EN aktualisieren, beide Sprachen verzögert pushen (wie heute `afterToursChanged`).
- Neue Slots lösen eine sofortige Prüfung der Tour in beiden Sprachen aus (R2/D4).

## Nächtliche Prüfung (R2/D4)

- `CheckPlaceTours` prüft je Sprache nur Touren mit mindestens einem Slot in dieser Sprache. Das gilt für Viator und für das GYG-Budget (5 je Lauf).

## WordPress

- **Attraction Manager** (`Travel_Place_Tours::ALLOWED_HTML`): `strong` und `br` ergänzen, Vertragsdatei `tests/fixtures/tours-contract.html` wie in Travelworker erweitern. `a` behält `href`, `rel`, `target`, `class`, nur https (bestehende Prüfung). Test, dass `<strong>` und ein https-Link in der Beschreibung erhalten bleiben und `<em>`/`javascript:` nicht.
- **eniky-travel**: CSS für `.et-rz-card__description` (Abstand, Schriftgröße, Links). `wp_kses_post` in `eniky_rz_render_tours` lässt `div`, `strong`, `br`, `a` durch.
- Kein neues Datenfeld im Push: Die Beschreibung steckt im Touren-HTML.

## Tests (Auswahl)

- Migration: Duplikate über zwei Saisons werden eine Tour mit vier Slots; Status der jüngsten Prüfung bleibt; Einzeltouren bekommen zwei Slots.
- Renderer: Reihenfolge je Sprache getrennt; Tour nur in DE angehakt erscheint nicht auf EN; Beschreibung in der Karte; leere Beschreibung → kein Block.
- Bereinigung: `strong`, `b`→`strong`, https-Link mit `rel`, `javascript:`/`http:` entfernt, `script` entfernt mit Text, leer → null.
- Viator: Vorausfüllen beim Hinzufügen nur bei leerer Beschreibung; tägliche Prüfung ändert die Beschreibung nicht; Knopf ersetzt.
- Filament: Seiten-Zuordnung im Dialog legt Slots an und löscht sie; Sortieren in „Sommer EN“ ändert „Sommer DE“ nicht; Suche hängt vorhandene Tour an, ohne Duplikat; jede Änderung stößt den Push beider Sprachen an.
- Alerts: knappe Ersatztouren je Seite und Sprache aus den Slots.

## Offene Fragen

- **O1** entschieden: Variante (c), siehe D2 und Abschnitt Filament.
- **O2** Die Seite „Übersicht“ bleibt bei der Suche ohne Saisonfilter (wie heute).

## Release

- Travelworker 1.6.0 (Migration, `queue:restart`).
- Attraction Manager: neue Plugin-Version mit erweiterter Allowlist. Muss **vor** Travelworker live sein, sonst filtert WordPress `<strong>` aus dem ersten Push (der Text bleibt, nur das Fett fehlt).
- eniky-travel: neue Version mit CSS.
- Upload-Liste für Patrick nach dem Merge aller drei Repos.

## Plan-Review (gstack /plan-eng-review, 19.12.2026)

Ziel: diese Spec (Auswahl B). /office-hours übersprungen (D1).

### Scope record

feature answers: keine Kürzung gefragt, Umfang wie von Patrick verlangt (D84–D87); structure: B Smaller arrangement (D2, Antwort 19.12.2026); accepted scope: ein Relation Manager „Touren“ mit Reiter „Alle Touren“ und 10 Seiten-Reitern (Seite × Sprache), Sortieren über eigene `reorderTable()`, die `place_tour_slots.position` schreibt; neue Klassen `PlaceTourSlot`, `TourDescription`; O1 damit entschieden (Variante c); pending remedies: R1.

### Scope Challenge: Befunde

1. [CRITICAL] (confidence: 8/10) database/migrations/2026_12_13_123529_create_place_tours_table.php:31 — `$table->unique(['place_id', 'season', 'provider', 'product_code']);` und `$table->index(['place_id', 'season', 'position']);` sind die einzigen Indizes, die mit `place_id` beginnen. MySQL braucht für den Fremdschlüssel `place_id` einen solchen Index; beide zu löschen, bevor der neue Unique-Index steht, scheitert. Korrektur ohne Verhaltensänderung: Reihenfolge der Migration ist 1) Slots anlegen, 2) Duplikate zusammenführen, 3) neuen Unique `(place_id, provider, product_code)` anlegen, 4) alte Indizes und Spalten löschen. Test: Migration läuft auf MySQL mit vorhandenen Duplikaten durch.
2. [INFORMATIONAL] (confidence: 9/10) app/Services/Tours/TourAlertService.php:49 — `$level = $this->level($tours->where('season', $season), $season, $language);` und app/Models/PlaceTour.php `isShown()` (`->shownTours($this->season, $language)`) hängen an `season`. Von der Spec abgedeckt („Alerts aus den Slots“); `isShown` entfällt bzw. bekommt Seite und Sprache als Parameter. Keine Entscheidung nötig.
3. [INFORMATIONAL] (confidence: 7/10) Prior learning applied: wp-domdocument-placeholder (confidence 7/10, from 2026-12-11). `TourDescription::sanitize()` nutzt DOMDocument nur für die Beschreibung, nicht für die Karte mit `{et_campaign}`. DOMDocument liest ohne Kodierungshinweis als ISO-8859-1: Umlaute brauchen den UTF-8-Hinweis. Pflicht-Test: „Größe – Ölbaum“ bleibt unverändert. Keine Entscheidung nötig.
4. [INFORMATIONAL] (confidence: 8/10) TODOS.md:41 „Tour-Inhalte bei mehreren Queue-Workern atomar ändern“ betrifft nur `content`. Die Beschreibungen liegen in eigenen Spalten, Eloquent speichert nur geänderte Spalten: Prüfung und Redaktion überschreiben sich nicht. Der TODO bleibt unverändert offen.
5. [INFORMATIONAL] (confidence: 8/10) Woher kommt der Viator-Text? Siehe R1.

### Review-Abschnitte

**1. Architektur.** Zwei Formen verglichen: (a) eigene Tabelle `place_tour_slots` (Seite, Sprache, Position), (b) JSON-Spalte `placements` an `place_tours`. Gewählt (a): Seite, Sprache und Position werden einzeln abgefragt, sortiert und geändert, das gehört in Spalten mit Unique-Index. Red Flags: „Zwei Wege für eine Aufgabe“ bei `PlaceTour::isShown()` neben `TourHtmlRenderer::shownTours()`, Fix: Renderer bleibt alleiniger Besitzer der Auswahl, `isShown` bekommt Seite und Sprache und delegiert. „Hand-synced list“: Sprachen der Slots aus `TourCheckService::LANGUAGES`, Seiten aus `TravelSeason::cases()`, Reiter daraus abgeleitet. Produktionsfehler je Pfad: Viator-Ausfall bei Prüfung → `content` und Beschreibung bleiben (bestehende Fehlerbehandlung); Push-Fehler → bestehender Retry. Sicherheit: Editor-HTML wird serverseitig bereinigt (`TourDescription`), WordPress filtert zusätzlich mit kses und nur https. Befund A1 → R2 (D4, approved).

**2. Codequalität.** Befunde:
- [INFORMATIONAL] (confidence: 7/10) app/Filament/Resources/PlaceResource/RelationManagers/ToursRelationManager.php — die Klasse hat heute rund 600 Zeilen und wächst um Reiter-Logik, Slot-Pflege und Sortieren. Die Slot-Pflege (anhängen, entfernen, Position) gehört in `PlaceTourSlot`/`PlaceTour` (z. B. `PlaceTour::placeOn(TravelSeason, string)`), damit Dialog, Suche und GYG-Eingabe denselben Weg nutzen. Gehört zur akzeptierten Struktur (D2), keine eigene Entscheidung.
- [INFORMATIONAL] (confidence: 8/10) ToursRelationManager.php `isDuplicateGygTour()` und `chosenKeys()` prüfen heute je Saison. Künftig: Duplikat je Ort (Unique-Index), „schon gewählt“ je Seite und Sprache. Von der Spec abgedeckt („vorhandene Tour wiederverwenden“).
- Fehlerpfade: `TourDescription::sanitize()` gibt bei leerem oder kaputtem HTML `null` zurück; Test ist Pflicht (Befund 3).

**3. Tests.** Siehe Abdeckungsdiagramm und Testplan unten. Regressionsvertrag aus Patricks Freigabe des Plans (19.12.2026, „Wie bisher werden pro Seite die ersten 3 verfügbaren Touren gezeigt … rückt die nächste nach“; Meldungen je Seite und Sprache; Push beider Sprachen nach jeder Änderung) wird übernommen, keine neue Frage. Bewusste Änderungen: Duplikat je Ort statt je Saison; dieselbe Tour auf mehreren Seiten.

```
CODE PATHS                                              USER FLOWS
[+] Migration place_tour_slots                          [+] Tour einer Seite zuordnen
  ├── [GAP] Duplikate über 2 Saisons → 1 Tour, 4 Slots    ├── [GAP] Haken DE Sommer + EN Übersicht → 2 Slots, Push
  ├── [GAP] jüngste Prüfung gewinnt                      ├── [GAP] Haken entfernen → Slot weg, Tour bleibt
  ├── [GAP] Einzeltour → 2 Slots (DE, EN)                └── [GAP] neuer Slot → sofortige Prüfung (D4)
  └── [GAP] MySQL: FK-Index bleibt gültig (Befund 1)    [+] Reihenfolge
[+] TourHtmlRenderer                                      ├── [★★ TESTED→anpassen] Sortieren schreibt Positionen + Push (:457)
  ├── [★★★ TESTED→anpassen] max. 3 nach Position (:116)  └── [GAP] Sortieren „Sommer EN“ lässt „Sommer DE“ unverändert
  ├── [GAP] nur in DE angehakt → nicht auf EN           [+] Suche
  └── [GAP] Beschreibung im Kartenblock, leer → keiner    ├── [GAP] vorhandene Tour → nur Slot, kein Duplikat
[+] TourDescription::sanitize()                           └── [★★ TESTED→anpassen] GYG nicht doppelt (:368) → wiederverwenden
  ├── [GAP] strong, b→strong, https-Link + rel          [+] Beschreibung
  ├── [GAP] javascript:/http: entfernt, script raus      ├── [GAP] Hinzufügen füllt nur leere Felder
  └── [GAP] Umlaute bleiben (Befund 3), leer → null       ├── [GAP] Knopf ersetzt nach Bestätigung
[+] Viator content.description (D3)                       └── [GAP] Nachtprüfung lässt Beschreibung unverändert
  └── [GAP] Prüfung speichert Rohtext je Sprache        [+] WordPress (Attraction Manager)
[+] CheckPlaceTours (D4)                                  └── [GAP] strong/br/https-Link bleiben, em/javascript nicht
  ├── [GAP] Tour ohne Slot in Sprache übersprungen
  └── [GAP] GYG-Budget nur für Touren mit Slot
[+] TourAlertService
  └── [★★★ TESTED→anpassen] Stufen je Seite/Sprache (:325)

COVERAGE (geplant): 0/21 neue Pfade heute getestet; 5 bestehende Tests werden angepasst
```

**4. Performance.** Push rendert 10 Kombinationen (5 Seiten × 2 Sprachen) [measured: PlacePayloadBuilder.php:81–89, TravelSeason::cases()]; mit `tours.slots` eager geladen bleibt es bei einer festen Zahl von Abfragen (bestehender Test „tours are loaded with one query“, PlacePayloadBuilderTest.php:156, wird auf `tours.slots` erweitert). Tabelle: `->with('place.tours.slots')` statt `place.tours` (ToursRelationManager.php `modifyQueryUsing`), sonst je Zeile Nachladen für „gezeigt“. Reiter-Zähler: eine gruppierte Abfrage über Slots (`season, language`). Mengen: unbekannt, heute wenige Dutzend Touren je Ort [estimated]. Kein Befund mit Entscheidungsbedarf.

### Tests to Retire / Change
- PlaceTourTest.php:77 `test_the_same_product_may_appear_in_another_season` → ersetzt durch „eine Tour, mehrere Slots“.
- PlaceTourTest.php:63 `test_the_same_product_cannot_be_chosen_twice_for_a_season` → „einmal je Ort“.
- ToursRelationManagerTest.php:368 `test_manual_gyg_tour_must_not_be_chosen_twice_in_a_season` → „vorhandene Tour wird wiederverwendet“.
- Factory `PlaceTourFactory` (`'season' => 'summer'`) → Zustand für Slots.

## Decision ledger

### R1: Quelle des Viator-Texts für Vorausfüllen und Knopf
Finding: 5, INFORMATIONAL, confidence 8/10, app/Services/Tours/TourOffer.php:47 (`toContent()` ohne `description`), app/Services/Tours/ViatorClient.php:176 (`toOffer()` liest `description` nicht), Reviewer Claude
Plan baseline: Spec „Beschreibung“: DE aus Suchtreffer bzw. `fetch()`, EN aus der ersten Prüfung in EN; Knopf „holt beide Sprachen frisch“ (eigene API-Aufrufe). D87 (nur beim Hinzufügen und auf Knopfdruck) ist von Patrick entschieden und bleibt.
Runtime evidence: tests/Fixtures/tours/viator-product-active-de.json und viator-search-korfu-de.json enthalten `description` als Klartext mit `\n`; `TourOffer` und `content` speichern sie heute nicht.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R1 Quelle des Viator-Texts | Spec: eigene Abrufe beim Hinzufügen und Knopf | `content[lang].description` wird bei jeder Prüfung mitgespeichert (Rohtext); Hinzufügen und Knopf kopieren daraus in `description_de/_en` | wie Spec: Knopf ruft Viator je Sprache neu ab; `content` bleibt ohne Beschreibung |
| D87 Zeitpunkt | nur Hinzufügen und Knopf (approved, Patrick 19.12.) | unverändert | unverändert |
| Tägliche Prüfung überschreibt `description_*` | nie (approved) | nie | nie |
Question D3:
D3 — Woher holt Travelworker den Viator-Text zum Vorausfüllen? Project: Travelworker, app/Services/Tours/TourOffer.php:47 und ViatorClient.php:176. ELI10: Viator schickt bei jeder Abfrage die Tourbeschreibung mit, heute werfen wir sie weg. Variante A merkt sich den Originaltext bei jeder Prüfung im Hintergrund; dein Feld „Beschreibung“ bleibt davon unberührt. Beim Hinzufügen und auf Knopfdruck wird dieser gemerkte Text in dein Feld kopiert. Variante B fragt Viator erst auf Knopfdruck neu. Deine Entscheidung „nur beim Hinzufügen und auf Knopfdruck“ gilt in beiden Fällen. Stakes: bei B wartet der Knopf auf Viator und scheitert, wenn Viator nicht antwortet; EN fehlt beim Hinzufügen, bis die EN-Prüfung gelaufen ist. Recommendation: A because der Text dann ohne Wartezeit und auch bei Viator-Ausfall da ist und beide Sprachen gleich behandelt werden. Pros / cons: ✅ A: Knopf sofort, kein Fehlerfall, eine Quelle für DE und EN ❌ A: Originaltext liegt zusätzlich in `content` (einige KB je Tour). ✅ B: nichts gespeichert, was keiner liest ❌ B: Knopf mit Wartezeit und Fehlerfall, mehr Code für den Abruf. Net: A. Completeness: A 10/10, B 8/10.
Header: Viator-Text
Options:
A) Mitspeichern (recommended)
Jede Viator-Prüfung speichert den Originaltext in content[Sprache].description. Hinzufügen und der Knopf „Beschreibung von Viator laden“ kopieren ihn umgewandelt (Absätze, Zeilenumbrüche) in Beschreibung DE/EN; der Knopf ersetzt nach Bestätigung. Die tägliche Prüfung ändert dein Feld nie. Aufwand gering, Tests: Prüfung speichert Rohtext, Knopf kopiert, Feld bleibt bei Prüfung unverändert.
B) Neu abrufen
Wie in der Spec: Beim Hinzufügen kommt DE aus dem Suchtreffer, EN aus der ersten EN-Prüfung; der Knopf ruft Viator je Sprache neu ab und meldet einen Fehler, wenn Viator nicht antwortet. content bleibt ohne Beschreibung. Etwas mehr Code und ein Fehlerpfad mit Test.

State: approved
Actual answer: A) Mitspeichern (recommended), Patrick 19.12.2026 (D3)
Accepted scope: `TourOffer` bekommt `description`; `ViatorClient::toOffer()` liest `description`; `toContent()` speichert sie, also bei jeder Prüfung in `content[Sprache].description` (Rohtext). Hinzufügen kopiert sie bei leerem Feld umgewandelt in `description_de/_en`, sobald die Sprache Inhalt hat (DE aus dem Suchtreffer, EN nach der EN-Prüfung im selben Hinzufügen-Ablauf). Knopf „Beschreibung von Viator laden“ ersetzt nach Bestätigung aus `content`. Die tägliche Prüfung ändert `description_*` nie. Tests: Prüfung speichert Rohtext; Knopf kopiert; Feld bleibt bei Prüfung unverändert; Hinzufügen füllt nur leere Felder.
History: —

### R2: Nächtliche Prüfung nur für Touren, die in der Sprache auf einer Seite stehen
Finding: A1, INFORMATIONAL, confidence 8/10, app/Jobs/CheckPlaceTours.php:43 `$tours = $this->place->tours()->get();` und :68–73 `dueManualTours()` mit `->take(self::MANUAL_BUDGET)` (5 je Lauf), Reviewer Claude
Plan baseline: Spec sagt nichts; heute prüft der Job je Sprache jede Tour des Orts. Bisher hatte jede Tour eine Seite. Künftig kann eine Tour ohne Seite in „Alle Touren“ liegen oder nur in DE stehen.
Runtime evidence: Job läuft je Ort und Sprache (app/Console/Commands/CheckTours.php:11); GYG-Handprüfungen sind auf 5 je Lauf begrenzt (D63), älteste zuerst.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R2 Welche Touren prüft der Nacht-Job je Sprache | alle Touren des Orts | nur Touren mit mindestens einer Seite in dieser Sprache; beim Anhängen an eine Seite wird die Tour sofort geprüft (wie beim Hinzufügen) | alle Touren des Orts (unverändert) |
| R1 Viator-Text | approved A (D3) | unverändert | unverändert |
| Struktur | approved Smaller (D2) | unverändert | unverändert |
Question D4:
D4 — Soll die nächtliche Prüfung Touren überspringen, die in der Sprache auf keiner Seite stehen? Project: Travelworker, app/Jobs/CheckPlaceTours.php:43. ELI10: Bisher stand jede Tour auf einer Seite. Künftig kann eine Tour in „Alle Touren“ liegen, ohne angehakt zu sein, oder nur auf deutschen Seiten stehen. Der Nacht-Job prüft heute trotzdem jede Tour in jeder Sprache. Bei GYG-Touren, die von Hand eingetragen sind, darf er pro Nacht nur 5 prüfen. Nicht angehakte Touren würden diese 5 Plätze mitbenutzen, und eine Tour, die wirklich auf der Seite steht, käme später dran. Stakes: veraltete Tour auf der Website, weil das Prüfbudget für ungenutzte Touren draufgeht. Recommendation: A because nur geprüft wird, was eine Seite zeigt, und eine Tour beim Anhaken sofort geprüft wird. Pros / cons: ✅ A: Budget nur für sichtbare Touren, weniger API-Aufrufe ❌ A: Status einer nicht angehakten Tour ist veraltet, bis du sie anhakst (dann sofort frisch). ✅ B: Status überall aktuell ❌ B: ungenutzte Touren verbrauchen das GYG-Budget, mehr Viator-Aufrufe. Net: A. Completeness: A 10/10, B 8/10.
Header: Nachtprüfung
Options:
A) Nur angehakte (recommended)
Der Nacht-Job prüft in DE nur Touren mit mindestens einer DE-Seite, in EN nur solche mit einer EN-Seite; das gilt für Viator und GYG. Wird eine Tour an eine Seite gehängt (Haken im Dialog oder Suche), wird sie sofort in beiden Sprachen geprüft. Tests: Job überspringt Tour ohne Seite in der Sprache; Budget geht an angehakte Touren; Anhaken löst Prüfung aus.
B) Alle prüfen
Der Nacht-Job prüft wie heute jede Tour des Orts in jeder Sprache, auch ohne Seite. Kein zusätzlicher Code; ungenutzte GYG-Touren teilen sich das Budget von 5 je Nacht mit den sichtbaren.

State: approved
Actual answer: A) Nur angehakte (recommended), Patrick 19.12.2026 (D4)
Accepted scope: `CheckPlaceTours` prüft je Sprache nur Touren mit mindestens einem Slot in dieser Sprache (Viator und GYG, auch für das GYG-Budget). Neue Slots (Haken im Dialog, Suche, GYG hinzufügen) lösen eine sofortige Prüfung der Tour in beiden Sprachen aus. Tests: Job überspringt Tour ohne Slot in der Sprache; Budget nur für Touren mit Slot; neuer Slot löst Prüfung aus.
History: —

### Outside Voice (Claude-Subagent, Plan-Agent, 19.12.2026)
Codex nicht installiert (CODEX_MODE: not_installed), Native Fallback innerhalb von 5 Minuten fertig. 9 Befunde plus Low. Eingearbeitet als sachliche Korrekturen ohne Verhaltensänderung (geprüft im Code): OV-1 Trix-`div` (rich-editor.blade.php nutzt Trix), OV-2 Spec-Text auf Variante (c), OV-3 Sortier-Spalte und Orts-Begrenzung in `reorderTable`, OV-4 `description` nicht im Push-Vergleich (TourCheckService.php:179), OV-5 `Place::tours()` ohne `position` (Place.php:123), OV-7 Vertragsdatei in beiden Repos (tests/fixtures/tours-contract.html), OV-9 Gewinnerregel und `down()`, Low: Index, `tourSearchCache`, `with('slots')`. Entscheidungen offen: R3 (OV-6), R4 (OV-8), R5 (OV-Low http-Links). OV-Low `rel="sponsored"` für Links in Beschreibungen: nicht übernommen, Begründung unter „NOT in scope“.

### R3: Hinzufügen aus einem Seiten-Reiter – welche Sprache bekommt den Slot?
Finding: OV-6, Medium, confidence 8/10, Spec Abschnitt Filament („Slot für diese Seite in beiden Sprachen“), Reviewer Outside Voice (Claude-Subagent)
Plan baseline: Spec vor D2: Suche aus einem Seiten-Reiter legt Slots in beiden Sprachen an. D2 (approved) machte daraus Reiter je Seite und Sprache.
Runtime evidence: heute gibt es keine Sprachzuordnung; neue Reiter sind sprachspezifisch.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R3 Slots beim Hinzufügen aus Reiter „Sommer EN“ | beide Sprachen (Spec) | nur „Sommer EN“ | „Sommer EN“ und „Sommer DE“ |
| Duplikat-Schutz | Unique-Index | firstOrCreate | firstOrCreate |
| D85, D2, D3, D4 | approved | unverändert | unverändert |
Question D5:
D5 — Wenn du im Reiter „Sommer EN“ eine Tour hinzufügst: Soll sie nur dort erscheinen oder auch auf „Sommer DE“? Project: Travelworker, ToursRelationManager (Suche und „GYG-Tour hinzufügen“). ELI10: Die Reiter sind jetzt pro Seite und Sprache. Wer in „Sommer EN“ etwas hinzufügt, erwartet vermutlich, dass sich nur „Sommer EN“ ändert. Bisher war geplant, die andere Sprache gleich mit anzuhängen, weil die meisten Touren in beiden Sprachen laufen. Stakes: ungewollte Tour auf der anderen Sprachseite oder doppelte Arbeit. Recommendation: A because ein Reiter nur sich selbst ändern sollte; die andere Sprache hakst du im Bearbeiten-Dialog mit einem Klick an. Pros / cons: ✅ A: vorhersehbar, passt zu getrennter Reihenfolge (D85) ❌ A: für beide Sprachen zweimal hinzufügen oder einmal anhaken. ✅ B: ein Schritt für beide Sprachen ❌ B: der EN-Reiter verändert die DE-Seite. Net: A. Completeness: A 10/10, B 9/10.
Header: Hinzufügen
Options:
A) Nur diese Seite (recommended)
Hinzufügen aus einem Seiten-Reiter legt nur den Slot dieser Seite in dieser Sprache an (firstOrCreate, hinten). Andere Sprache per Haken im Bearbeiten-Dialog. Test: Hinzufügen in „Sommer EN“ ändert „Sommer DE“ nicht.
B) Beide Sprachen
Hinzufügen aus einem Seiten-Reiter legt die Seite in DE und EN an (firstOrCreate, je hinten). Test: beide Slots vorhanden, vorhandener Slot bleibt an seiner Position.

State: approved
Actual answer: A) Nur diese Seite (recommended), Patrick 19.12.2026 (D5)
Accepted scope: Hinzufügen aus einem Seiten-Reiter (Suche, GYG-Tour hinzufügen) legt nur den Slot dieser Seite in dieser Sprache an (firstOrCreate, hinten). Andere Sprache per Haken im Bearbeiten-Dialog. „schon gewählt“ in der Suche bezieht sich auf diese Seite in dieser Sprache. Test: Hinzufügen in „Sommer EN“ ändert „Sommer DE“ nicht.
History: —

### R4: Länge der Vorausfüllung aus Viator
Finding: OV-8, Medium, confidence 6/10 (Medium confidence, verify: Fixtures sind gekürzt, echte Länge unbekannt, lokaler Viator-Key liefert 401), Spec Abschnitt Beschreibung, Reviewer Outside Voice (Claude-Subagent)
Plan baseline: D87 (approved): Vorausfüllen beim Hinzufügen und per Knopf. Länge nicht festgelegt, also ganzer Text.
Runtime evidence: tests/Fixtures/tours/viator-product-active-de.json `description` auf 160 Zeichen gekürzt; echte Längen unbekannt.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R4 Umfang der Vorausfüllung | ganzer Viator-Text | nur erster Absatz (bis zur ersten Leerzeile), höchstens 400 Zeichen an Wortgrenze mit „…“ | ganzer Viator-Text |
| D87 Zeitpunkt, Knopf | approved | unverändert | unverändert |
| Feld frei editierbar | ja | ja | ja |
Question D6:
D6 — Wie viel vom Viator-Text soll beim Vorausfüllen in die Beschreibung? Project: Travelworker, Beschreibung (TourDescription, Vorausfüllen). ELI10: Viator-Beschreibungen sind oft lange Werbetexte mit mehreren Absätzen. Auf einer Karte unter dem Titel, drei Karten nebeneinander, wird das sehr lang. Außerdem steht derselbe Text auf vielen anderen Seiten (doppelter Inhalt für Google). Du kannst den Text danach immer frei kürzen oder ergänzen. Stakes: sehr lange Karten und kopierter Text, wenn du nicht nachbearbeitest. Recommendation: A because ein kurzer Anfang als Vorlage für deinen eigenen Text reicht und die Karten lesbar bleiben. Pros / cons: ✅ A: kurze Karten, weniger kopierter Text, guter Startpunkt ❌ A: wer mehr will, muss es von Hand ergänzen. ✅ B: alles da ❌ B: lange Karten, viel Fremdtext auf der Seite. Net: A. Completeness: A 9/10, B 9/10.
Header: Textlänge
Options:
A) Erster Absatz (recommended)
Vorausfüllen und Knopf übernehmen nur den ersten Absatz des Viator-Texts, höchstens 400 Zeichen, an einer Wortgrenze mit „…“ gekürzt. content behält den ganzen Rohtext. Tests: langer Text wird gekürzt, kurzer bleibt ganz, Wortgrenze.
B) Ganzer Text
Vorausfüllen und Knopf übernehmen den ganzen Viator-Text mit allen Absätzen. Kürzen machst du bei Bedarf selbst.

State: approved
Actual answer: B) Ganzer Text, Patrick 19.12.2026 (D6)
Accepted scope: keine Änderung. Vorausfüllen und Knopf übernehmen den ganzen Viator-Text mit allen Absätzen; Kürzen macht Patrick bei Bedarf selbst. Test: mehrere Absätze bleiben als `p` erhalten.
History: —

### R5: Links mit `http://` in der Beschreibung
Finding: OV-Low, Low, confidence 7/10, Spec Abschnitt Beschreibung („`a` mit `href` nur `https://`“, „Alles andere wird entfernt“), Reviewer Outside Voice (Claude-Subagent)
Plan baseline: Spec: unsichere Links werden beim Speichern still entfernt, der Text bleibt.
Runtime evidence: Trix erlaubt jede URL im Link-Dialog; WordPress entfernt `href` ohne https ebenfalls still (class-travel-place-tours.php `remove_unsafe_links`).
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R5 Link ohne https in Beschreibung | still entfernt, Text bleibt | Speichern wird mit Fehlermeldung am Feld abgelehnt („Links müssen mit https:// beginnen“) | still entfernt (unverändert) |
| Sanitizer als zweite Sicherung | ja | ja | ja |
Question D7:
D7 — Was soll passieren, wenn du in einer Beschreibung einen Link ohne https:// setzt? Project: Travelworker, Bearbeiten-Dialog der Tour (TourDescription). ELI10: Aus Sicherheitsgründen erlauben wir nur Links, die mit https:// beginnen. Bisher war geplant, andere Links beim Speichern einfach zu entfernen; das Wort bleibt, ist aber kein Link mehr, und du merkst es erst auf der Website. Alternativ lehnt der Dialog das Speichern ab und sagt dir, welcher Link nicht passt. Stakes: Link fehlt unbemerkt auf der Website. Recommendation: A because du den Fehler sofort siehst und korrigieren kannst. Pros / cons: ✅ A: kein stiller Verlust, klare Meldung ❌ A: ein Validierungs-Schritt mehr (wenig Code, 1 Test). ✅ B: nie blockiert ❌ B: Link verschwindet unbemerkt. Net: A. Completeness: A 10/10, B 7/10.
Header: http-Links
Options:
A) Fehlermeldung (recommended)
Beim Speichern prüft das Feld alle Links; einer ohne https:// lehnt das Speichern mit „Links müssen mit https:// beginnen“ am Feld ab. Der Sanitizer entfernt weiterhin alles Unsichere als zweite Sicherung. Test: http-Link → Validierungsfehler, nichts gespeichert.
B) Still entfernen
Wie bisher geplant: Der Link wird beim Speichern entfernt, das Wort bleibt. Keine Meldung.

State: approved
Actual answer: A) Fehlermeldung (recommended), Patrick 19.12.2026 (D7)
Accepted scope: Die Beschreibungsfelder prüfen beim Speichern alle Links; ein Link ohne https:// lehnt das Speichern mit „Links müssen mit https:// beginnen“ am Feld ab. Der Sanitizer entfernt weiterhin alles Unsichere als zweite Sicherung. Test: http-Link → Validierungsfehler, nichts gespeichert.
History: —

Approval readiness: PASS — R1 (D3 A), R2 (D4 A), R3 (D5 A), R4 (D6 B, keine Änderung), R5 (D7 A); Struktur D2 B; Regressionsvertrag aus Patricks Planfreigabe vom 19.12.2026 übernommen.

## Review-Ergebnis

### NOT in scope
- `rel="sponsored"` und `{et_campaign}` für Links in Beschreibungen: Beschreibungslinks sind redaktionell; Partnerlinks laufen über den Karten-Knopf mit Kampagne (OV-Low, nicht übernommen).
- Aufräumen dauerhaft weggefallener Touren: bleibt TODO (TODOS.md:29).
- Atomare `content`-Updates bei mehreren Workern: bleibt TODO (TODOS.md:41); Beschreibungen sind davon nicht betroffen.
- Events (`place_events`): unverändert.

### What already exists
- Prüfung, Status, Ersatztouren und Meldungen je Sprache: `TourCheckService`, `TourAlertService`, `CheckPlaceTours` werden weiterverwendet, nur die Auswahl kommt aus Slots.
- Karten-HTML und Push: `TourHtmlRenderer`, `PlacePayloadBuilder`, `PushPlaceToWordPress::dispatchDelayedForAllLanguages()` unverändert in der Schnittstelle.
- Suche, GYG-Handeingabe, Bearbeiten: bestehende Aktionen im `ToursRelationManager`, erweitert statt neu gebaut.
- WordPress-Bereinigung: `Travel_Place_Tours::sanitize_html()` und Vertragsdatei, nur Allowlist erweitert.

### Ablauf (Diagramm)
```
Patrick (Filament)                     Travelworker                               WordPress
 Reiter "Sommer EN" ─ Suche/GYG ─▶ PlaceTour firstOrCreate ─▶ placeOn(summer,en) ─▶ checkTours(de,en)
 Bearbeiten-Dialog ─ Haken/Text ─▶ Slots anlegen/löschen, TourDescription::sanitize (https-Pflicht D7)
 Drag&Drop ─────────────────────▶ reorderTable → place_tour_slots.position (nur eigener Ort)
                                        │
                                        ▼ afterToursChanged()
                          TourAlertService (je Seite+Sprache aus Slots)
                          PushPlaceToWordPress (de, en) ─▶ PlacePayloadBuilder ─▶ TourHtmlRenderer
                                                         (Slots der Seite+Sprache, Position, max 3,
                                                          Karte + et-rz-card__description) ─────▶ Travel_Place_Tours
 Nacht: CheckPlaceTours(lang) ─ nur Touren mit Slot in lang (D4) ─▶ content[lang] inkl. description (D3,
        nicht im Push-Vergleich) ─▶ Push nur bei sichtbarer Änderung
```

### Failure modes
| Pfad | Realistischer Fehler | Abdeckung | Sichtbar? |
|---|---|---|---|
| Migration | FK-Index fehlt beim Index-Tausch | Reihenfolge festgelegt, Migrationstest auf MySQL | Deploy bricht laut ab |
| Migration | Duplikate mit unterschiedlichen GYG-Titeln | Gewinnerregel, Log der verworfenen Werte, Test | Log |
| Editor | Trix-`div` verschluckt Absätze | Sanitizer div→p, Rundlauftest | würde still passieren → Test Pflicht |
| Editor | http-Link | Validierungsfehler (D7), Test | klare Meldung |
| Nachtprüfung | Viator ändert nur den Text | nicht im Push-Vergleich, Test | kein unnötiger Push |
| Sortieren | fremde IDs im Request | auf eigenen Ort begrenzt, Test | wird ignoriert |
| WordPress | Plugin noch alt, `<strong>` gefiltert | Release-Reihenfolge, Vertragstest | Text bleibt, nur Fett fehlt |
Kritische Lücken: 0.

### Parallelisierung
| Step | Modules touched | Depends on |
|---|---|---|
| A Datenmodell + Migration | database/, app/Models/ | — |
| B Renderer, Alerts, Job, Payload | app/Services/Tours/, app/Jobs/, app/Services/ | A |
| C Beschreibung (Sanitizer, Viator) | app/Services/Tours/ | A |
| D Filament | app/Filament/ | A, B, C |
| E Attraction Manager | ../ENIKY__travelworker_wp_plugin | Vertragsdatei aus B |
| F eniky-travel CSS | eniky-travel | — |
Lane 1: A → B → C → D (geteilte Module, sequenziell). Lane 2: E nach B (Vertragsdatei). Lane 3: F unabhängig. Ausführung: Lane 1 sequenziell; F jederzeit; E nach B.

## Implementation Tasks
Synthesized from this review's findings. Annahme Aufwand: Features ~30x, Migration/Architektur ~5x, Tests ~50x.

- [ ] **T1 (P1, human: ~4h / CC: ~40min)** — Datenmodell — Slots-Tabelle, Beschreibungsspalten, Migration mit Zusammenführung
  - Surfaced by: Scope Challenge Befund 1; OV-9; OV-5
  - Files: database/migrations/*, app/Models/PlaceTour.php, app/Models/PlaceTourSlot.php, app/Models/Place.php, database/factories/PlaceTour*Factory.php
  - Verify: php artisan test --compact tests/Feature/PlaceTourTest.php (+ Migrationstest)
- [ ] **T2 (P1, human: ~3h / CC: ~30min)** — Anzeige — Renderer, Alerts, Payload aus Slots, Beschreibung in der Karte, Vertragsdatei
  - Surfaced by: Befund 2; OV-7; Performance (`with('slots')`)
  - Files: app/Services/Tours/TourHtmlRenderer.php, TourAlertService.php, app/Services/PlacePayloadBuilder.php, tests/fixtures/tours-contract.html
  - Verify: php artisan test --compact tests/Feature/TourHtmlRendererTest.php tests/Feature/PlacePayloadBuilderTest.php
- [ ] **T3 (P1, human: ~3h / CC: ~25min)** — Beschreibung — TourDescription (Trix div→p, https-Pflicht), Viator-description in content ohne Push-Vergleich
  - Surfaced by: OV-1, OV-4, R1/D3, R4/D6, R5/D7, Befund 3
  - Files: app/Services/Tours/TourDescription.php, TourOffer.php, ViatorClient.php, TourCheckService.php
  - Verify: php artisan test --compact --filter=TourDescription; tests/Feature/TourCheckServiceTest.php
- [ ] **T4 (P1, human: ~1h / CC: ~10min)** — Nachtprüfung — nur Touren mit Slot in der Sprache
  - Surfaced by: R2/D4
  - Files: app/Jobs/CheckPlaceTours.php
  - Verify: php artisan test --compact tests/Feature/CheckPlaceToursTest.php
- [ ] **T5 (P1, human: ~6h / CC: ~60min)** — Filament — Reiter all + 10 Seiten, slot_position, eigene reorderTable (Orts-Begrenzung), Dialog mit Beschreibung und Seiten-Haken, Hinzufügen nur für diese Seite, Knopf Viator laden
  - Surfaced by: D2, OV-3, R3/D5, Code-Quality-Befunde
  - Files: app/Filament/Resources/PlaceResource/RelationManagers/ToursRelationManager.php
  - Verify: php artisan test --compact tests/Feature/ToursRelationManagerTest.php
- [ ] **T6 (P1, human: ~1h / CC: ~10min)** — Attraction Manager — strong/br in Allowlist, Vertragsdatei
  - Surfaced by: OV-7, Spec WordPress
  - Files: ../ENIKY__travelworker_wp_plugin/src/attraction-manager/includes/class-travel-place-tours.php, src/tests/fixtures/tours-contract.html
  - Verify: Plugin-PHPUnit TravelPlaceToursTest, TravelPlaceStoreTest
- [ ] **T7 (P2, human: ~30min / CC: ~5min)** — eniky-travel — CSS für .et-rz-card__description
  - Surfaced by: Spec WordPress
  - Files: eniky-travel Stylesheet der Reisezeit-Karten
  - Verify: Sichtprüfung lokal
- [ ] **T8 (P2, human: ~30min / CC: ~5min)** — Release — VERSION/CHANGELOG 1.6.0, Plugin-Versionen, Upload-Liste (Attraction Manager zuerst)
  - Surfaced by: Spec Release
  - Files: VERSION, CHANGELOG.md, Plugin-Header
  - Verify: AppVersionTest

### Unresolved decisions
Keine.

### Completion summary
- Step 0: Scope Challenge — scope accepted as-is (Struktur: Smaller arrangement, D2)
- Reality rows: 7/7 applicable rows emitted, 0 unverified premises (Viator-Beschreibung aus Fixtures belegt; echte Länge unbekannt, durch D6 irrelevant)
- Architecture Review: 3 issues found
- Code Quality Review: 2 issues found
- Test Review: diagram produced, 21 gaps identified
- Performance Review: 0 issues found
- NOT in scope: written
- What already exists: written
- TODOS.md updates: 0 items proposed to user
- Failure modes: 0 critical gaps flagged
- Unresolved decisions: 0 in this review
- Outside voice: Claude-Subagent (Native Fallback, Codex nicht installiert), completed, 9 Befunde + Low, OUTSIDE_STATUS unavailable (kein externer Anbieter)
- Parallelization: 3 lanes, 2 parallel / 1 sequential
- Lake Score: 4/5

REALITY: premise-table pass Viator description Klartext belegt tests/Fixtures/tours/viator-product-active-de.json:1; FK-Index belegt create_place_tours_table.php:31 (unverified=0)
REALITY: already-done pass keine Änderungen an Tour-Dateien auf origin/main seit 18.12. app/Models/PlaceTour.php:1
REALITY: surface-check pass reorderTable/Trix/visibleState im Code geprüft vendor/filament/tables/src/Concerns/CanReorderRecords.php:15
REALITY: binding-decisions pass D84–D87, D2–D7 im Ledger, keine überstimmten Defaults docs/superpowers/specs/2026-12-19-touren-seiten-beschreibung-design.md:13
REALITY: numbers pass SHOWN_TOURS=3 [measured: app/Services/Tours/TourHtmlRenderer.php:20], MANUAL_BUDGET=5 [measured: app/Jobs/CheckPlaceTours.php:27], 10 Seiten [measured: app/Services/PlacePayloadBuilder.php:86], Aufwände [estimated] app/Services/Tours/TourHtmlRenderer.php:20
REALITY: deferred-asks pass kein verknüpftes Issue; Patricks Wünsche (Beschreibung, Fett/Link, Viator-Vorbefüllung, Zuordnung je Seite/Sprache, Änderungen verteilt) alle enthalten docs/superpowers/specs/2026-12-19-touren-seiten-beschreibung-design.md:9
REALITY: pr-count pass 1 PR je Repo (3 Repos, getrennte Commits laut CLAUDE.md) CLAUDE.md:10

## GSTACK REVIEW REPORT

| Review | Trigger | Why | Runs | Status | Findings |
|--------|---------|-----|------|--------|----------|
| CEO Review | `/plan-ceo-review` | Scope & strategy | 0 | — | — |
| Outside Review | Claude-Subagent (Native Fallback in /plan-eng-review; Codex nicht installiert) | Independent 2nd opinion | 1 | unavailable (native completed) | 9 Befunde + Low, alle eingearbeitet oder entschieden |
| Eng Review | `/plan-eng-review` | Architecture & tests (required) | 1 | ISSUES OPEN (gemappt auf T1–T8) | 26 issues, 0 critical gaps |
| Design Review | `/plan-design-review` | UI/UX gaps | 0 | — | — |
| DX Review | `/plan-devex-review` | Developer experience gaps | 0 | — | — |

- **OUTSIDE COVERAGE:** Codex not_installed; Native Fallback (Plan-Subagent) completed innerhalb 5 Minuten, phase plan-review, 9 Befunde (1 High, 8 Medium) + 5 Low. Keine externe Abdeckung.
- **VERDICT:** keine Review CLEAR; Eng Review mit offenen, aber vollständig in Aufgaben überführten Befunden — eng review required (Status issues_open bedeutet gemappte Arbeit, keine offenen Entscheidungen).

NO UNRESOLVED DECISIONS
