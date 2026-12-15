# Fakten-Leiste unter „Kurz gesagt“ — Plan

**Stand:** 03.12.2026, nach `/plan-eng-review` (Entscheidungen D1–D18)
**Repos:** travelworker (Laravel), attraction-manager (WP-Plugin, Worktree `ENIKY__travelworker_wp_plugin-facts`), eniky-travel (WP-Plugin, `wp-content/plugins/eniky-travel`)
**Vorlage:** Screenshot vom 03.12.2026 (Adresse · Öffnungszeiten · Eintritt · Anfahrt), Beispiel-Beitrag lokal: „Brauerei Budweiser Budvar“ (ID 52771, `[attraction_contact id="12"]`, Feld `kurz_gesagt`)

## Ziel

In Beiträgen über **eine** Attraktion erscheint direkt unter der Box „Kurz gesagt“ eine Leiste mit den wichtigsten Daten. Welche Attraktion gemeint ist, steht in einem Feld am Beitrag (D16, für bestehende Beiträge einmalig vorbelegt). Die Leiste erscheint automatisch, sobald die Attraktion genug Daten hat (D5).

## Entscheidungen des Users (03.12.2026)

1. „Kurz gesagt“ ist das ACF-Feld `kurz_gesagt` aus eniky-travel. Die Box sitzt unter der H1, oberhalb des Artikeltexts (`genesis_entry_header`, Priorität 13).
2. Die Anfahrt kommt dazu, Parken ebenfalls. Bahnhof bleibt offen.
3. Beim Eintritt sind die Einzelpreise am wichtigsten.
4. Bei mehreren Saisons wird die aktuelle gezeigt.
5. Die Fußzeile „Offizielle Webseite“ darf bleiben.
6. Die Leiste ist das Fakten-Widget. Es erweitert den Screenshot bereits.

## Ausgangslage (Code)

- `Attraction::generateFactsHtml()` erzeugt die Zellen Adresse, Öffnungszeiten und Eintritt plus die Fußzeile Webseite (`app/Models/Attraction.php:507`). Die Saison wählt das Script im Browser (`am-facts-inactive`).
- Der Eintritt zeigt die erste nutzbare Zeile je Preisabschnitt als „49 PLN (Kombiticket)“ (`Attraction.php:617`).
- Die Öffnungszeiten stehen als Zeilen „Mo–Di geschlossen“ mit `<br>` untereinander (`compactDayLines`, `Attraction.php:700`).
- Für Anfahrt und Parken gibt es keine Felder.
- Das Plugin speichert `widget_facts` und gibt es per `[attraction_facts id label]` aus (`class-shortcodes.php:154`).
- Der Post-Refresher findet Beiträge nur über einen Shortcode-Tag samt ID im Inhalt oder in Metafeldern (`class-post-refresher.php:63`, `class-shortcode-matcher.php:31`).
- Die Box „Kurz gesagt“ kennt keine Attraktion (`eniky-travel/inc/kurz-gesagt.php:85`).

## Genehmigter Plan (Stand nach Eng-Review, 03.12.2026)

### Reihenfolge (D9)
1. Fakten-Widget abschließen: lokale Prüfung (Plan 2026-11-14, Schritt 8), pushen, PRs (Laravel → `develop`, Plugin → `main`), mergen.
2. Danach `feature/facts-bar` in allen 3 Repos von der aktualisierten Basis, je ein PR.

### Laravel
1. Migration: `transit_lines`, `en_transit_lines`, `transit_stop`, `en_transit_stop`, `parking`, `en_parking` (Text, nullable). Kein Rückfall zwischen den Sprachen; das Formular verlangt das Gegenstück, sobald eine Sprache gefüllt ist (D17).
2. Filament: Abschnitt „Anreise“ mit den sechs Feldern; Hinweis im Preis-Formular „Die erste Zeile erscheint in der Fakten-Leiste, Einzelpreis zuerst.“ (D8).
3. `generateFactsHtml()`:
   - neue Zelle `am-facts-transit` „Anfahrt“: Linien als Hauptzeile, „Haltestelle …“ und „Parken: …“ als Hinweise; erscheint auch nur mit Parken (D7)
   - Öffnungszeiten zweispaltig (Tage grau, Zeiten daneben); `compactDayLines()` liefert Paare
   - Eintritt: `<strong>Betrag</strong> Bezeichnung` ohne Klammern; Einzelpreis = erste nutzbare Zeile je Abschnitt (D8)
   - Regel „ausreichend“ (D5): Adresse + mindestens zwei von Öffnungszeiten, Eintritt, Anfahrt (Linien oder Haltestelle; Parken zählt nicht), je Sprache nur eigene Werte, abgeleitet aus den erzeugten Zellen; erfüllt → `data-am-bar="1"` an `<section class="am-widget am-facts">` (D2)
   - Regressionsvertrag D11 einhalten
4. Admin-Vorschau mit neuer Plugin-CSS-Kopie; `docs/ARTIKELDATUM_UND_CACHE.md`: Shortcode `[attraction_facts]` streichen, Leiste und neuen Rollout beschreiben (D10, D13, OV6).

### attraction-manager (Plugin, 1.7.0)
1. Shortcode `attraction_facts`, `Facts_Label` und `FactsLabelTest` entfernen; Admin-Liste, README, README-LARAVEL, CLAUDE.md bereinigen (D13).
2. Meta-Feld `am_facts_bar_attraction` mit Auswahlbox „Attraktion für die Fakten-Leiste“ (Attraktionen der Site nach Name und Stadt) an Beiträgen vom Typ `post`; leer = keine Leiste (D16).
3. `attraction_manager_facts_bar( $post )`: liest das Feld, lädt die Attraktion, gibt `widget_facts` nur mit `data-am-bar="1"` aus (`wp_kses_post`), setzt das JSON-LD-Flag; sonst `''`.
4. Refresher (D4, D16, OV9): Bei `widget_facts_changed_at` bekommen Beiträge vom Typ `post` mit `am_facts_bar_attraction` = ID neues Datum und frischen Cache (Meta-Abfrage); `widget_facts` hat keinen Shortcode-Tag mehr; `attraction_facts` raus aus `JSON_LD_TAGS`. Damit JSON-LD-Änderungen auch Beiträge mit Leiste leeren, zählen diese Beiträge bei `json_ld_changed_at` mit.
5. WP-CLI-Befehl zur einmaligen Vorbelegung: Beiträge mit genau einer Attraktions-ID in `[attraction_* id=…]` im Inhalt bekommen das Feld; `--dry-run` zeigt nur die Liste (D16).
6. CSS: Leisten-Stile auf den Wrapper aus eniky-travel begrenzt (OV10), Reset im `entry-header` (OV8), zweispaltige Zeiten, fetter Betrag.

### eniky-travel (Plugin)
1. `eniky_kurz_gesagt()` gibt nach der Box die Leiste aus, unter derselben Bedingung `eniky_kurz_gesagt_should_display()`, auch wenn das Feld „Kurz gesagt“ leer ist (D6); `function_exists`-Guard.
2. CSS für Leiste mit und ohne Box.

### Rollout (D10, OV6)
Plugin 1.7.0 und eniky-travel live (Patrick), Laravel deployen (`migrate` läuft im Deploy, danach `queue:restart`), dann „Renew all widgets“, dann WP-CLI-Vorbelegung (erst `--dry-run`) auf beiden Sites; die Vorbelegung leert den Cache der Beiträge, bei denen sie das Feld setzt. (Änderung 03.12.2026: Laravel liefert die komplette Leiste in `widget_facts`, WordPress prüft nichts mehr; deshalb muss das neue HTML vor der Vorbelegung in WordPress liegen.) `locations:regenerate-widgets` nie ohne anschließendes `sync --force`.

## Tests
- Laravel: `AttractionFactsWidgetTest` (Anfahrt-Zelle, Regel D5 als Tabelle je Sprache, Markierungswechsel, neues Markup, Vertrag D11), `AttractionResourceTest` (Felder, Gegenstück-Pflicht D17, Vorschau).
- Plugin: `FactsBarTest` (Feld → Ausgabe, ohne Markierung keine Ausgabe), `PostRefresherTest` (Beitrag mit Feld = ID wird datiert, Seite nicht, anderer Wert nicht), Test für den Vorbelegungs-Extraktor (eine ID, zwei IDs, Quote-Varianten).
- Browser (lokal, /browse): Budvar-Beitrag mit und ohne Box, Desktop und 375 px, EN-Site.

---

# Eng-Review (plan-eng-review, 03.12.2026)

**Ziel des Reviews:** dieser Plan (`docs/superpowers/plans/2026-12-03-fakten-leiste.md`, Abschnitte oberhalb der Linie). Report-Datei = diese Datei.

## Scope record

feature answers: keine Kürzung vorgeschlagen (Parken und Anfahrt vom User gewünscht, Antwort 03.12.2026); structure: B Smaller arrangement (D2); accepted scope: Leiste = Fakten-Widget, Laravel entscheidet „ausreichend“ und setzt `data-am-bar="1"` an `<section class="am-widget am-facts">`, Plugin wertet die Markierung aus, keine Änderung an REST-API und Plugin-DB; pending remedies: O1–O7

## Reality rows

| Prämisse | Beleg | Urteil |
|---|---|---|
| Box „Kurz gesagt“ kennt keine Attraktion | `eniky-travel/inc/kurz-gesagt.php:85-106` | wahr |
| Box hängt an `genesis_entry_header` Prio 13 | `eniky-travel/inc/kurz-gesagt-placement.php:20` | wahr |
| Fakten-Widget hat Adresse, Zeiten, Eintritt, Webseite | `app/Models/Attraction.php:507-540` | wahr |
| Keine Felder für Anfahrt/Parken | `$fillable` in `app/Models/Attraction.php` (keine transit/parking) | wahr |
| Refresher datiert nur Beiträge mit passendem Tag samt ID | `class-post-refresher.php:70-78`, `class-shortcode-matcher.php:50` | wahr |
| `wp_kses_post` lässt `data-*` am Fakten-HTML stehen | Fakten-Widget nutzt schon `data-season-start` und wird über `render_widget()` (`class-shortcodes.php:197`) ausgegeben | wahr (indirekt) |
| Beispielbeitrag hat genau eine Attraktion | lokal Post 52771: `[attraction_contact id="12"]` | wahr |
| Fakten-Branches sind nicht gepusht | `git branch -r` ohne `feature/facts-widget` (beide Repos) | wahr |

unverified=0

REALITY: premise-table pass 8 Prämissen mit Beleg, unverified=0 eniky-travel/inc/kurz-gesagt.php:85
REALITY: already-done pass origin/develop und origin/main ohne Fakten- oder Leisten-Commits seit 14.11. app/Models/Attraction.php:507
REALITY: surface-check pass Shortcodes und Hooks gegen Code geprüft (`add_shortcode`, `genesis_entry_header`) class-shortcodes.php:53
REALITY: binding-decisions pass keine gespeicherten Branch-Entscheidungen; User-Entscheidungen 1–6 oben übernommen docs/superpowers/plans/2026-12-03-fakten-leiste.md:9
REALITY: numbers finding Datenlage nur lokal gemessen (12 Attraktionen, 3 mit Adresse + Zeiten oder Preis) [measured: lokale DB]; live [re-measure before gate] docs/superpowers/plans/2026-12-03-fakten-leiste.md:56
REALITY: deferred-asks pass kein verlinktes Issue; Bahnhof bewusst offen (User 03.12.) docs/superpowers/plans/2026-12-03-fakten-leiste.md:13
REALITY: pr-count finding 3 PRs (ein Repo je PR laut CLAUDE.md) plus 2 offene Fakten-PRs davor; Reihenfolge siehe O7 CLAUDE.md:10

## Decision ledger

### D1 / D2 (Startfragen)
D1: /office-hours übersprungen (Antwort B). D2: Struktur B Smaller arrangement. Beide genehmigen keine Abhilfen.

### R-O2: Zuordnung Beitrag → Attraktion
Finding: 2, INFORMATIONAL, confidence 9/10, eniky-travel/inc/kurz-gesagt.php:85, Reviewer: Claude (Scope Challenge)
Plan baseline: Vorschlag im Plan — genau eine Attraktions-ID in allen `[attraction_* id=…]` des Inhalts; mehrere IDs = keine Leiste
Runtime evidence: Keine Zuordnung vorhanden. Beispielbeitrag 52771 enthält genau `[attraction_contact id="12"]` (lokale DB).
Comparison grid:
| Wahl | Aktuell | A | B |
|---|---|---|---|
| R-O2 Zuordnung | keine | automatisch aus Shortcodes, genau eine ID | ACF-Feld „Attraktion“ je Beitrag |
| R-REF Refresher | pending | pending | pending |
| O1, O4, O5, O6, O7 | pending | pending | pending |
Question D3:
D3 — Projekt: Fakten-Leiste. Woher weiß ein Beitrag, zu welcher Attraktion die Leiste gehört?

Heute kennt die Box „Kurz gesagt“ keine Attraktion (eniky-travel/inc/kurz-gesagt.php:85). Der Beispielbeitrag Budweiser Budvar enthält genau einen Attraktions-Shortcode: `[attraction_contact id="12"]`.

ELI10: Entweder schaut WordPress selbst nach, welche Attraktion im Beitrag steckt, oder jemand trägt sie in ein Feld ein.

Recommendation: A, weil du die Leiste automatisch willst und Beiträge über eine Attraktion schon deren Shortcodes enthalten.

Pros / cons:
✅ A: keine Pflege, gilt sofort für alle bestehenden Beiträge
❌ A: Ein Beitrag mit zwei Attraktionen (z. B. Hauptort und Café daneben) bekommt keine Leiste
✅ B: eindeutig, auch bei mehreren Attraktionen
❌ B: Jeder Beitrag muss von Hand gepflegt werden, bestehende zeigen erst nach Pflege etwas

Completeness: A 8/10, B 7/10
Net: A erfüllt „automatisch“ ohne Pflegeaufwand.
Header: Zuordnung
Options:
A) Automatisch (recommended)
Plugin sammelt alle `[attraction_* id=…]` im Beitragsinhalt. Genau eine ID = Leiste dieser Attraktion, keine oder mehrere IDs = keine Leiste. Kein neues Feld. CC ~10 Min, geringe Wartung.
B) Eigenes Feld
ACF-Feld „Attraktion für die Leiste“ (WordPress-ID) in eniky-travel. Leiste nur, wenn ausgefüllt. Pflege je Beitrag nötig. CC ~15 Min.

State: approved
Actual answer: A) Automatisch (D3, 03.12.2026)
Accepted scope: ersetzt durch D16 A (siehe „R-O2 (neu geöffnet)“)
History: D3 A „Plugin ermittelt die Attraktion aus allen `[attraction_* id=…]` im Beitragsinhalt; genau eine ID = Leiste“ — ersetzt am 03.12.2026 durch D16 A

### R-REF: Refresher für Beiträge mit Leiste
Finding: 1, CRITICAL, confidence 9/10, attraction-manager/includes/class-post-refresher.php:70-71 (`if ( ! Shortcode_Matcher::contains( $row['text'], array( $tag ), $attraction_id ) ) { continue; }`), Reviewer: Claude (Scope Challenge)
Plan baseline: Plan-Vorschlag „Post-Refresher: Ändert sich `widget_facts` …, bekommen auch Beiträge, die die Leiste zeigen, ein neues Datum und einen frischen Cache“ (Mechanismus offen)
Runtime evidence: Refresher datiert nur Beiträge mit passendem Tag samt ID. Ein Beitrag mit nur `[attraction_contact id="12"]` wird bei `widget_facts_changed_at` weder neu datiert noch geleert.
Comparison grid:
| Wahl | Aktuell | A | B |
|---|---|---|---|
| R-O2 Zuordnung | approved A (D3) | unverändert | unverändert |
| R-REF Refresher | nur Tag-genau | Beiträge mit Leiste wie `[attraction_facts]` behandeln: neues Datum + Cache | nur Cache leeren, kein neues Datum |
| O1, O4, O5, O6, O7 | pending | pending | pending |
Question D4:
D4 — Projekt: Fakten-Leiste. Was passiert mit Beiträgen, die die Leiste zeigen, wenn sich die Fakten ändern?

Der Refresher datiert heute nur Beiträge neu, die genau den passenden Shortcode enthalten (class-post-refresher.php:70). Ein Beitrag mit nur `[attraction_contact id="12"]` zeigt künftig die Leiste, würde bei geänderten Öffnungszeiten aber weder ein neues Datum noch einen frischen Cache bekommen.

ELI10: Wenn sich die Öffnungszeiten ändern, muss WordPress wissen, welche Seiten neu gebaut werden müssen. Die Leiste versteckt sich bisher vor dieser Suche.

Recommendation: A, weil die Leiste die sichtbarsten Fakten zeigt und docs/ARTIKELDATUM_UND_CACHE.md für jede Widget-Änderung Datum und Cache vorsieht.

Pros / cons:
✅ A: gleiche Regel wie bei allen Widgets, „Aktualisiert“ stimmt
❌ A: etwas mehr Refresher-Logik, nutzt dieselbe Zuordnungsfunktion wie die Leiste
✅ B: kleiner
❌ B: Datum bleibt alt, obwohl sich sichtbare Fakten geändert haben

Completeness: A 10/10, B 6/10
Net: A hält Datum und Cache konsistent mit den anderen Widgets.
Header: Refresher
Options:
A) Datum + Cache (recommended)
Bei `widget_facts_changed_at` prüft der Refresher zusätzlich alle Beiträge mit einem `[attraction_*]`-Shortcode dieser ID. Ergibt die Zuordnung aus D3 genau diese Attraktion, bekommt der Beitrag neues Datum und frischen Cache. Eine gemeinsame Zuordnungsfunktion, PHPUnit-Tests. CC ~20 Min.
B) Nur Cache
Gleiche Suche, aber nur Cache leeren, kein neues Datum. CC ~15 Min.

State: approved
Actual answer: A) Datum + Cache (D4, 03.12.2026)
Accepted scope: Bei `widget_facts_changed_at` prüft der Refresher zusätzlich Beiträge mit einem `[attraction_*]`-Shortcode dieser ID; liefert die Zuordnung aus D3 genau diese Attraktion, bekommt der Beitrag neues Datum und frischen Cache; eine gemeinsame Zuordnungsfunktion für Leiste und Refresher; PHPUnit-Tests
History: —

### R-O1: Regel „ausreichend“
Finding: 4 (Produktentscheidung O1), Reviewer: Claude (Scope Challenge); Plan-Vorschlag aus dem Gespräch: Adresse Pflicht + mindestens 2 von Öffnungszeiten, Eintritt, Anfahrt
Plan baseline: Original proposal „Adresse Pflicht, mindestens zwei von Öffnungszeiten, Eintritt, Anfahrt“ (nicht genehmigt)
Runtime evidence: Öffnungszeiten der Leiste kommen nur aus manuell gepflegten Saisons (`app/Models/Attraction.php:136-139`). Lokal 12 Attraktionen: 12 mit Adresse, 2 mit Zeiten, 1 mit Preisen [measured: lokale DB]; live unbekannt.
Comparison grid:
| Wahl | Aktuell | A | B | C |
|---|---|---|---|---|
| R-O1 Regel | keine | Adresse + ≥2 von {Zeiten, Eintritt, Anfahrt} | Adresse + Zeiten + Eintritt | Adresse + ≥1 von {Zeiten, Eintritt, Anfahrt} |
| Parken zählt mit | — | nein (nur Zusatz) | nein | nein |
| R-O2, R-REF | approved | unverändert | unverändert | unverändert |
| O4, O5, O6, O7 | pending | pending | pending | pending |
Question D5:
D5 — Projekt: Fakten-Leiste. Ab wann gilt eine Attraktion als „ausreichend“ für die Leiste?

Die Leiste hat die Zellen Adresse, Öffnungszeiten, Eintritt und Anfahrt (Parken als Zusatz). Öffnungszeiten zählen nur, wenn sie von Hand gepflegt sind (app/Models/Attraction.php:136). Eintritt zählt auch bei „gratis“. Lokal haben 3 von 12 Attraktionen Adresse plus Zeiten oder Preis; die Live-Zahlen kenne ich noch nicht.

ELI10: Eine Leiste mit nur einer Adresse sieht leer aus. Wir legen fest, wie viele Kästchen mindestens gefüllt sein müssen.

Recommendation: A, weil die Leiste dann immer mindestens 3 von 4 Zellen zeigt und Orte ohne Eintritt (z. B. Plätze) trotzdem eine bekommen.

Pros / cons:
✅ A: Leiste wirkt immer voll, Orte ohne Eintritt oder ohne Öffnungszeiten fallen nicht raus
❌ A: Leiste kann ohne Öffnungszeiten erscheinen
✅ B: Kern-Infos immer da
❌ B: freie Orte ohne Preis (Parks, Plätze) bekommen nie eine Leiste
✅ C: die meisten Leisten
❌ C: 2-Zellen-Leisten wirken dünn

Completeness: A 9/10, B 7/10, C 6/10
Net: A ist der beste Kompromiss aus Vollständigkeit und Abdeckung.
Header: Regel
Options:
A) Adresse + 2 von 3 (recommended)
Adresse Pflicht und mindestens zwei von Öffnungszeiten, Eintritt, Anfahrt. Parken zählt nicht. Regel nur in Laravel, mit Tests je Kombination. CC ~10 Min.
B) Adresse + Zeiten + Preis
Adresse, Öffnungszeiten und Eintritt Pflicht, Anfahrt optional. Parken zählt nicht. CC ~10 Min.
C) Adresse + 1 von 3
Adresse Pflicht und mindestens eine von Öffnungszeiten, Eintritt, Anfahrt. Parken zählt nicht. CC ~10 Min.

State: approved
Actual answer: A) Adresse + 2 von 3 (D5, 03.12.2026)
Accepted scope: Adresse Pflicht und mindestens zwei von Öffnungszeiten, Eintritt, Anfahrt; Parken zählt nicht; Regel nur in Laravel, Tests je Kombination
History: —

### R-O4: Leiste ohne Box „Kurz gesagt“
Finding: 4 (Produktentscheidung O4), Reviewer: Claude (Scope Challenge)
Plan baseline: offen im Plan (O4)
Runtime evidence: `eniky_get_kurz_gesagt()` gibt bei leerem Feld `''` zurück (`eniky-travel/inc/kurz-gesagt.php:96-98`). Lokal ist `kurz_gesagt` nur in 2 veröffentlichten Beiträgen gesetzt, einer davon leer (Budvar, 52771) [measured: lokale DB].
Comparison grid:
| Wahl | Aktuell | A | B |
|---|---|---|---|
| R-O4 ohne Box | — | Leiste erscheint auch ohne Box an derselben Stelle (unter der Meta-Zeile) | Leiste nur, wenn die Box gefüllt ist |
| R-O1, R-O2, R-REF | approved | unverändert | unverändert |
| O5, O6, O7 | pending | pending | pending |
Question D6:
D6 — Projekt: Fakten-Leiste. Soll die Leiste auch erscheinen, wenn das Feld „Kurz gesagt“ leer ist?

Die Box erscheint nur bei gefülltem Feld (eniky-travel/inc/kurz-gesagt.php:96). Lokal ist das Feld kaum gepflegt; selbst der Budvar-Beitrag hat es leer.

ELI10: Wenn es keine Zusammenfassung gibt, könnte die Leiste trotzdem oben stehen, oder sie wartet, bis jemand eine schreibt.

Recommendation: A, weil die Leiste sonst bei den meisten Beiträgen fehlt, obwohl die Daten da sind.

Pros / cons:
✅ A: jeder passende Beitrag bekommt sofort die Fakten oben
❌ A: Ohne Box steht die Leiste direkt unter der Meta-Zeile, das Layout muss dafür passen
✅ B: Leiste und Zusammenfassung erscheinen immer gemeinsam
❌ B: Ohne gepflegte Box keine Leiste, also wenige Leisten

Completeness: A 9/10, B 7/10
Net: A deckt mehr Beiträge ab, B bleibt näher am Entwurf.
Header: Ohne Box
Options:
A) Auch ohne Box (recommended)
Die Leiste erscheint an derselben Stelle (genesis_entry_header, Prio 13) auch bei leerem Feld. CSS für beide Fälle. CC ~10 Min.
B) Nur mit Box
Die Leiste erscheint nur, wenn das Feld „Kurz gesagt“ gefüllt ist. CC ~5 Min.

State: approved
Actual answer: A) Auch ohne Box (D6, 03.12.2026)
Accepted scope: Leiste erscheint an derselben Stelle (genesis_entry_header, Prio 13) auch bei leerem Feld „Kurz gesagt“; CSS für beide Fälle
History: —

### R-O5: Parken als Zelle oder Hinweis
Finding: 4 (Produktentscheidung O5), Reviewer: Claude (Scope Challenge)
Plan baseline: offen im Plan (O5)
Runtime evidence: Raster `repeat(auto-fit, minmax(min(100%, 200px), 1fr))` (Plugin `widgets.scss`, Kopie in `AttractionResource.php:51`). Bei ca. 900 px Breite passen 4 Spalten, eine 5. Zelle bricht allein in eine neue Zeile um [estimated].
Comparison grid:
| Wahl | Aktuell | A | B |
|---|---|---|---|
| R-O5 Parken | kein Feld | Hinweis in der Zelle Anfahrt („Parken: …“) | eigene Zelle „Parken“ |
| Anfahrt-Zelle erscheint auch nur mit Parken | — | ja, Label „Anfahrt“ | nein, eigene Zelle |
| R-O1 (Parken zählt nicht) | approved | unverändert | unverändert |
| R-O2, R-O4, R-REF | approved | unverändert | unverändert |
| O6, O7 | pending | pending | pending |
Question D7:
D7 — Projekt: Fakten-Leiste. Wo steht Parken: als Zeile in der Zelle Anfahrt oder als eigene fünfte Zelle?

Das Raster der Leiste legt so viele Spalten an, wie mindestens 200 px breit passen (widgets.scss). Im Artikel sind das 4; eine 5. Zelle stünde allein in einer zweiten Zeile über die ganze Breite.

ELI10: Vier Kästchen passen nebeneinander. Ein fünftes rutscht allein in die nächste Reihe und sieht verloren aus.

Recommendation: A, weil die Leiste dann wie im Entwurf vier Spalten behält und Parken thematisch zur Anfahrt gehört.

Pros / cons:
✅ A: Layout wie im Entwurf, Anfahrt und Parken an einer Stelle
❌ A: Zelle Anfahrt wird höher
✅ B: Parken auf einen Blick
❌ B: 5. Zelle bricht allein um

Completeness: A 9/10, B 7/10
Net: A hält das Layout des Entwurfs.
Header: Parken
Options:
A) In der Zelle Anfahrt (recommended)
Parken als eigene Zeile „Parken: …“ unter Linien und Haltestelle in der Zelle „Anfahrt“. Gibt es nur Parken, erscheint die Zelle mit nur dieser Zeile. Parken zählt weiter nicht für die Regel. CC ~5 Min.
B) Eigene Zelle
Fünfte Zelle „Parken“. Parken zählt weiter nicht für die Regel. CC ~5 Min.

State: approved
Actual answer: A) In der Zelle Anfahrt (D7, 03.12.2026)
Accepted scope: Parken als Zeile „Parken: …“ unter Linien und Haltestelle in der Zelle „Anfahrt“; Zelle erscheint auch nur mit Parken; für die Regel (D5) zählt Anfahrt nur mit Linien oder Haltestelle, Parken zählt nicht
History: —

### R-O6: Welcher Preis ist der „Einzelpreis“
Finding: 4 (Produktentscheidung O6), Reviewer: Claude (Scope Challenge)
Plan baseline: heute erste nutzbare Zeile je Preisabschnitt (`app/Models/Attraction.php:623-624`: `$row = collect($section['rows'] ?? [])->first(fn (mixed $candidate): bool => is_array($candidate) && $this->hasUsablePrice($candidate));`)
Runtime evidence: Preiszeilen haben nur Bezeichnung DE/EN, Betrag und „gratis“ (Repeater `prices`, `AttractionResource.php:631`); es gibt keine Markierung für einen Leitpreis.
Comparison grid:
| Wahl | Aktuell | A | B |
|---|---|---|---|
| R-O6 Einzelpreis | erste nutzbare Zeile je Abschnitt | unverändert, Regel „Einzelpreis zuerst“ im Formular-Hinweis | neues Häkchen „In der Leiste zeigen“ je Zeile, Fallback erste Zeile |
| R-O1, R-O2, R-O4, R-O5, R-REF | approved | unverändert | unverändert |
| O7 | pending | pending | pending |
Question D8:
D8 — Projekt: Fakten-Leiste. Wie bestimmt die Leiste den Einzelpreis?

Heute zeigt sie je Preisabschnitt die erste Zeile mit Betrag oder „gratis“ (app/Models/Attraction.php:623). Eine Markierung für den wichtigsten Preis gibt es nicht.

ELI10: Die Leiste nimmt den obersten Preis der Liste. Entweder sorgst du dafür, dass der Einzelpreis oben steht, oder du kreuzt ihn extra an.

Recommendation: A, weil Einzelpreise (Erwachsene) in Preislisten fast immer zuerst stehen und kein neues Feld gepflegt werden muss.

Pros / cons:
✅ A: kein neues Feld, bestehende Daten funktionieren
❌ A: Die Reihenfolge im Formular entscheidet
✅ B: gezielte Wahl auch bei ungewöhnlicher Reihenfolge
❌ B: neues Feld in JSON, Formular und Tests, Pflege nötig

Completeness: A 8/10, B 9/10
Net: A reicht, solange Einzelpreise oben stehen.
Header: Einzelpreis
Options:
A) Erste Zeile (recommended)
Unverändert die erste Zeile mit Betrag oder „gratis“ je Abschnitt. Hinweistext im Formular: „Die erste Zeile erscheint in der Fakten-Leiste, Einzelpreis zuerst.“ CC ~2 Min.
B) Häkchen je Zeile
Neues Häkchen „In der Leiste zeigen“ je Preiszeile; ohne Häkchen gilt die erste Zeile. Formular, Generator und Tests. CC ~15 Min.

State: approved
Actual answer: A) Erste Zeile (D8, 03.12.2026)
Accepted scope: Einzelpreis = erste Zeile mit Betrag oder „gratis“ je Abschnitt (unverändert); Hinweistext im Preis-Formular: „Die erste Zeile erscheint in der Fakten-Leiste, Einzelpreis zuerst.“
History: —

### R-O7: Reihenfolge der Branches und PRs
Finding: 3, INFORMATIONAL, confidence 9/10, `git branch -r` beider Repos ohne `feature/facts-widget`, Reviewer: Claude (Scope Challenge)
Plan baseline: offen im Plan (O7)
Runtime evidence: Laravel `feature/facts-widget` (4 Commits auf `develop`) und Plugin `feature/facts-widget` (5 Commits auf `main`) sind lokal fertig, nicht gepusht; Schritt 8 (lokale Prüfung über beide Repos) ist offen. eniky-travel `main` ist sauber und gleich `origin/main`.
Comparison grid:
| Wahl | Aktuell | A | B | C |
|---|---|---|---|---|
| R-O7 Reihenfolge | ungeplant | erst Fakten-Widget prüfen, PRs, mergen; dann neue Branches von `develop`/`main` | neue Branches auf den Fakten-Branches stapeln (gestapelte PRs) | auf den Fakten-Branches weiterbauen, ein PR je Repo |
| PRs gesamt | — | 2 (Fakten) + 3 (Leiste) = 5 | 5, davon 2 gestapelt | 3 |
| Live-Rollout (Plugin, regenerate, sync --force) | — | 2-mal (je Welle) oder gebündelt | 1-mal möglich | 1-mal |
| übrige Rows | approved | unverändert | unverändert | unverändert |
Question D9:
D9 — Projekt: Fakten-Leiste. In welcher Reihenfolge laufen Fakten-Widget und Leiste in die Repos?

Das Fakten-Widget ist in Laravel und im Plugin fertig, aber nicht gepusht; die lokale Prüfung (Schritt 8) ist offen. Die Leiste baut darauf auf. Jedes Repo bekommt eigene PRs (CLAUDE.md).

ELI10: Erst das Fundament abnehmen und einziehen, dann das nächste Stockwerk bauen. Oder beides gleichzeitig hochziehen.

Recommendation: A, weil die Fakten-PRs fertig sind und kleine, getrennte Reviews einfacher sind; den Live-Rollout kannst du trotzdem gebündelt machen.

Pros / cons:
✅ A: kleine PRs, kein Umbasieren, Fakten-Widget sauber abgeschlossen
❌ A: Leiste startet erst nach dem Merge
✅ B: parallel
❌ B: gestapelte PRs, Umbasieren bei Änderungen am Fakten-Widget
✅ C: wenige PRs, ein Rollout
❌ C: große gemischte PRs, schwerer zu prüfen

Completeness: A 9/10, B 8/10, C 7/10
Net: A ist am übersichtlichsten.
Header: Reihenfolge
Options:
A) Erst Fakten mergen (recommended)
Fakten-Widget lokal prüfen (Schritt 8), pushen, PRs (Laravel → develop, Plugin → main), mergen. Danach neue Branches `feature/facts-bar` von den aktualisierten Basen in allen 3 Repos, je ein PR. Live-Rollout auf Wunsch gebündelt.
B) Gestapelt
Neue Branches `feature/facts-bar` auf den Fakten-Branches; Fakten-PRs und Leisten-PRs parallel offen, Leisten-PRs zielen zuerst auf die Fakten-Branches.
C) Weiterbauen
Leiste auf den bestehenden Fakten-Branches; ein PR je Repo für beides (eniky-travel eigener PR).

State: approved
Actual answer: A) Erst Fakten mergen (D9, 03.12.2026)
Accepted scope: Fakten-Widget lokal prüfen (Schritt 8), pushen, PRs (Laravel → develop, Plugin → main), mergen; danach Branches `feature/facts-bar` von den aktualisierten Basen in allen 3 Repos, je ein PR; Live-Rollout auf Wunsch gebündelt
History: —

**Scope Challenge result:** scope accepted as-is (D2 Smaller arrangement ändert keinen Funktionsumfang). Dispositions: Befund 1 → D4 accepted A; Befund 2 → D3 accepted A; Befund 3 → D9 accepted A; Befund 4 → D5, D6, D7, D8 accepted A.

## Section 1 — Architecture

**Zwei Formen (design-twice), neue öffentliche Funktion für die Leiste:**
- Form 1 (Plan): eniky-travel ruft in `eniky_kurz_gesagt()` die Funktion `attraction_manager_facts_bar( $post )` des Plugins auf (`function_exists`-Guard). Platzierung gehört eniky-travel, Daten und Regeln gehören attraction-manager.
- Form 2: attraction-manager hängt sich selbst an `genesis_entry_header` mit Priorität 14, eniky-travel bleibt unverändert.
- Wahl: Form 1. Tiefe: eine Funktion (Post rein, HTML raus) verbirgt Zuordnung, Markierung, Rendering und JSON-LD-Flag. Form 2 koppelt attraction-manager an Genesis, das laut `eniky-travel/inc/kurz-gesagt-placement.php:9-12` abgelöst wird. Bei Form 1 funktioniert der Ablöse-Pfad („call eniky_kurz_gesagt() from the new template“) ohne Änderung.
- Red flags: (2) Information leakage — die Regel „ausreichend“ lebt nur in Laravel, das Plugin liest nur die Markierung: ok. (5) Split ownership — die Zuordnung Beitrag → Attraktion braucht Leiste und Refresher; laut D4 nutzen beide eine gemeinsame Funktion `Facts_Bar::attraction_id_for_content()`: ok. (8) Hand-synced list — CSS-Kopie in `AttractionResource.php:51` gegen Plugin-`widgets.css` ist bestehende, in CLAUDE.md dokumentierte Schuld, nicht neu. Übrige Flags: keine.

**Datenfluss:**
```
Filament speichern ─► Attraction::generateWidgets()
                        └─ generateFactsHtml(): Zellen + data-am-bar="1" wenn D5-Regel erfüllt
                     ─► facts_changed_at (normalisierter HTML-Vergleich)
                     ─► Sync ─► Plugin speichert widget_facts ─► Post-Refresher (D4: + Beiträge mit Leiste)
Seitenaufruf (single post)
  genesis_entry_header @13 ─► eniky_kurz_gesagt()
      ├─ Box (nur wenn kurz_gesagt gefüllt)
      └─ attraction_manager_facts_bar($post)
            ├─ attraction_id_for_content(post_content) ─ keine/mehrere IDs ─► ''
            ├─ Database::get(id) ─ fehlt / widget_facts leer ─► ''
            ├─ kein data-am-bar="1" ─► ''
            └─ wp_kses_post(widget_facts) + JSON-LD-Flag ─► Leiste
```

**Befunde:**
- `[CRITICAL] (confidence: 9/10) docs/ARTIKELDATUM_UND_CACHE.md:45` — „`--force` … leert dagegen keinen Cache.“ Beim Rollout erscheint die Leiste in bestehenden Beiträgen erst, wenn deren WP-Rocket-Cache verfällt. Der dokumentierte Rollout (regenerate + `--force`, `:101-104`) leert keinen Cache. → D10
- `[INFORMATIONAL] (confidence: 8/10) attraction-manager/includes/class-post-repository.php:53-55` — `find_candidate_posts()` liefert auch Treffer aus Metafeldern. Die Zuordnung für die Leiste gilt nur für `post_content`. Der Refresher-Zusatz aus D4 darf nur Inhalts-Zeilen auswerten. Gehört zur genehmigten Umsetzung von D4, keine neue Frage.
- `[INFORMATIONAL] (confidence: 7/10) eniky-travel/inc/kurz-gesagt.php:116-123` — Die Leiste muss dieselbe Bedingung `eniky_kurz_gesagt_should_display()` nutzen, sonst erscheint sie in Feeds oder Nebenschleifen. Gehört zur genehmigten Umsetzung (Plan eniky-travel 1), keine neue Frage.

### R-ROLL: Rollout leert den Cache der Beiträge mit Leiste
Finding: Section 1, CRITICAL, confidence 9/10, docs/ARTIKELDATUM_UND_CACHE.md:45 („`--force` leert dagegen keinen Cache“), Reviewer: Claude (Architecture)
Plan baseline: Plan nennt keinen Rollout; dokumentierter Standard ist regenerate + `--force` (`docs/ARTIKELDATUM_UND_CACHE.md:101-104`)
Runtime evidence: „Renew all widgets“ setzt keine `*_changed_at` und sendet nur `json_ld_changed_at`, was den Cache aller Beiträge mit Widgets dieser Attraktion leert, ohne zu datieren (`docs/ARTIKELDATUM_UND_CACHE.md:60-64`). `JSON_LD_TAGS` umfasst alle Attraktions-Tags (`class-widget-changes.php:37`).
Comparison grid:
| Wahl | Aktuell | A | B | C |
|---|---|---|---|---|
| R-ROLL Rollout | regenerate + `--force`, kein Cache-Leeren | „Renew all widgets“ nach Deploy der 3 Repos; Doku-Abschnitt Rollout | regenerate + `--force` + WP-Rocket „Cache leeren“ auf beiden Sites von Hand | nichts, Leiste erscheint mit Cache-Ablauf |
| Beitragsdaten beim Rollout | unverändert | unverändert | unverändert | unverändert |
| übrige Rows | approved | unverändert | unverändert | unverändert |
Question D10:
D10 — Projekt: Fakten-Leiste. Wie erscheint die Leiste nach dem Rollout sofort in bestehenden Beiträgen?

Der dokumentierte Rollout (regenerate + `sync --force`) leert keinen Cache (docs/ARTIKELDATUM_UND_CACHE.md:45). Gecachte Beiträge zeigen die Leiste dann erst, wenn ihr WP-Rocket-Cache abläuft. „Renew all widgets“ erzeugt alles neu, lässt die Beitragsdaten in Ruhe und leert den Cache aller Beiträge mit Attraktions-Shortcodes (:60-64).

ELI10: Die Seiten liegen fertig gebacken im Cache. Damit die Leiste auftaucht, müssen sie einmal frisch gebacken werden, ohne dass das Datum „Aktualisiert“ springt.

Recommendation: A, weil die Aktion genau dafür gebaut ist: neues Markup, keine Neudatierung, gezielt nur betroffene Caches.

Pros / cons:
✅ A: ein Klick, gezielt, Datum bleibt
❌ A: läuft über die Queue, Worker muss laufen
✅ B: vertrauter Ablauf
❌ B: leert den ganzen Cache beider Sites, ein manueller Schritt mehr
✅ C: kein Aufwand
❌ C: Leiste erscheint verzögert und uneinheitlich

Completeness: A 10/10, B 8/10, C 4/10
Net: A ist der passende, vorhandene Weg.
Header: Rollout
Options:
A) Renew all widgets (recommended)
Rollout: Plugin 1.7.0 und eniky-travel live, Laravel deployen, dann „Renew all widgets“. Neuer Rollout-Abschnitt in docs/ARTIKELDATUM_UND_CACHE.md. Keine Neudatierung, Cache der betroffenen Beiträge wird geleert.
B) Force + Cache leeren
regenerate + `sync --force`, danach WP Rocket „Cache leeren“ auf beiden Sites. Doku-Abschnitt entsprechend.
C) Cache-Ablauf abwarten
Rollout wie bisher, die Leiste erscheint, wenn die Caches verfallen.

State: approved
Actual answer: A) Renew all widgets (D10, 03.12.2026)
Accepted scope: Rollout-Reihenfolge Plugin 1.7.0 und eniky-travel live, Laravel deployen, dann „Renew all widgets“; neuer Rollout-Abschnitt in docs/ARTIKELDATUM_UND_CACHE.md; keine Neudatierung, Cache der betroffenen Beiträge wird geleert
History: —

Section 1 dispositions: R-ROLL → D10 accepted A; Meta-Zeilen im Refresher → Teil der genehmigten Umsetzung von D4; Anzeigebedingung → Teil der genehmigten Umsetzung (Plan eniky-travel 1).

## Section 2 — Code quality

- `[INFORMATIONAL] (confidence: 8/10) app/Models/Attraction.php:511-513` — `$cells = $this->renderFactsAddressCell($language).$this->renderFactsHoursCell($language).$this->renderFactsPriceCell($language);` Die Regel aus D5 muss aus genau diesen Zell-Ergebnissen abgeleitet werden (Zelle nicht leer = vorhanden). Eine zweite Prüfung der Rohdaten wäre ein zweiter Weg für dieselbe Aufgabe und könnte von der Ausgabe abweichen. Gehört zur genehmigten Umsetzung von D5, keine neue Frage.
- `[INFORMATIONAL] (confidence: 8/10) app/Models/Attraction.php:744` — `$lines[] = implode(', ', $runs).' '.$value;` Für die zweispaltigen Öffnungszeiten muss `compactDayLines()` Paare aus Tagen und Zeit liefern statt fertiger Zeilen. Einziger Aufrufer ist `renderFactsHoursCell()` (`:588`). Gehört zum Plan (Laravel 3), keine neue Frage.
- `[INFORMATIONAL] (confidence: 7/10) attraction-manager/includes/class-facts-label.php:39` — Das Label-Regex zielt auf `<dt class="am-facts-price-label">`. Die neue Preis-Darstellung (`<strong>`) darf diese `dt` nicht ändern, sonst greift `label=` im Listicle nicht mehr. Der bestehende `FactsLabelTest` deckt das ab, solange die `dt` gleich bleibt.
- `[INFORMATIONAL] (confidence: 9/10) app/Models/Attraction.php:206-211` — `normalizeHtml()` vergleicht Attribute mit. Ein Wechsel von `data-am-bar` setzt also `facts_changed_at`, wie es D2 voraussetzt. Kein Handlungsbedarf.
- Neue Freitextfelder (Linien, Haltestelle, Parken) werden mit `e()` escaped wie die übrigen Zellen.

Section 2 dispositions: alle Befunde sind Umsetzungshinweise zu genehmigten Entscheidungen (D2, D5, Plan Laravel 3), keine neuen Wahlmöglichkeiten.

## Section 3 — Tests

Framework: PHPUnit 11 (Laravel, `php artisan test --compact`), PHPUnit ohne WordPress im Plugin (`src/tests/bootstrap.php` lädt nur WP-unabhängige Klassen), Jest-ähnlicher JS-Test `widgets-season.test.js`. eniky-travel hat keine Tests.

```
CODE PATHS                                                    USER FLOWS
[+] Laravel Attraction::generateFactsHtml()                   [+] Redakteur pflegt Attraktion
  ├── renderFactsTransitCell() (neu)                            ├── [GAP] Linien/Haltestelle/Parken speichern → Vorschau zeigt Anfahrt
  │   ├── [GAP] Linien + Haltestelle + Parken                   └── [GAP] Daten ergänzen → Leiste erscheint (Markierung gesetzt)
  │   ├── [GAP] nur Parken → Zelle mit nur Parken             [+] Leser öffnet Beitrag
  │   ├── [GAP] EN fällt auf DE zurück                          ├── [GAP] [→E2E] (browser) Leiste unter Box, Desktop + 375 px
  │   └── [GAP] leer → keine Zelle                              ├── [GAP] [→E2E] (browser) Leiste ohne Box (D6)
  ├── renderFactsHoursCell() zweispaltig                        ├── [GAP] Beitrag mit 2 Attraktionen → keine Leiste
  │   ├── [★★★ TESTED] Gruppierung, Saisons — FactsWidgetTest:143-267 (Assertions anpassen)
  │   └── [GAP] Markup Tage/Zeit getrennt                       └── [GAP] Attraktion nicht ausreichend → keine Leiste
  ├── renderFactsPriceCell() Betrag fett                      [+] Fakten ändern sich
  │   ├── [★★★ TESTED] erste Zeile, gratis, Saisons — :279-335 (Assertions anpassen)
  │   └── [GAP] <strong>Betrag</strong> Bezeichnung             └── [GAP] Beitrag mit Leiste: neues Datum + Cache (D4)
  ├── Regel D5 → data-am-bar="1"
  │   ├── [GAP] Adresse + 2 von 3 (alle Kombinationen, Tabelle)
  │   ├── [GAP] ohne Adresse → nie
  │   └── [GAP] nur Parken zählt nicht
  └── [★★★ TESTED] Änderungserkennung — :396 (+ Fall Markierungswechsel)
[+] Plugin Facts_Bar (neu)
  ├── attraction_id_for_content()
  │   ├── [GAP] eine ID über mehrere Tags → ID
  │   ├── [GAP] zwei IDs → 0
  │   ├── [GAP] keine Shortcodes → 0
  │   └── [GAP] Quote-Varianten wie ShortcodeMatcherTest:11
  ├── is_ready(html)  [GAP] mit/ohne data-am-bar="1"
  └── render (WP) — [→E2E] (browser) per wp eval + /browse
[+] Plugin Post_Refresher Zusatz (D4)
  ├── [GAP] Beitrag nur mit [attraction_contact id=12] + widget_facts → Datum + Cache
  ├── [GAP] Beitrag mit 12 und 13 → kein Datum (keine Leiste)
  ├── [GAP] Treffer nur im Metafeld → zählt nicht für die Leiste
  └── [★★★ TESTED] bisheriges Verhalten — PostRefresherTest:44-153
[+] eniky-travel eniky_kurz_gesagt()
  └── [GAP] [→E2E] (browser) Ausgabe mit/ohne Box, Guard ohne attraction-manager

COVERAGE: 4/27 Pfade getestet (15 %) | Code: 4/21 | User flows: 0/6
QUALITY: ★★★:4 | GAPS: 23 (4 E2E Browser)
Legend: ★★★ behavior + edge + error | ★★ happy path | ★ smoke check | [→E2E] = Integrations-/Browserprüfung
```

**Geplante Tests (Ergänzung zu genehmigten Entscheidungen):**
- Laravel `tests/Feature/AttractionFactsWidgetTest.php`: Anfahrt-Zelle (alle Varianten, EN-Rückfall, Escaping); Regel D5 als Tabelle mit allen Kombinationen von Adresse, Zeiten, Eintritt, Anfahrt, Parken; Markierungswechsel setzt `facts_changed_at`; neues Markup für Zeiten und Preis.
  Value: protects=D5-Regel und Markierung; fails_when=Zelle zählt falsch oder Parken zählt mit; why_new=Regel neu; seam=none; no_claim=Darstellung im Browser
- Laravel `tests/Feature/AttractionResourceTest.php`: Formular speichert die neuen Felder, Vorschau zeigt „Anfahrt“.
  Value: protects=Felder werden gespeichert; fails_when=Feld fehlt in $fillable oder Formular; why_new=neue Felder; seam=none; no_claim=none beyond protects
- Plugin `src/tests/FactsBarTest.php`: `attraction_id_for_content()` und `is_ready()` (WP-unabhängig).
  Value: protects=Zuordnung D3; fails_when=zwei IDs ergeben trotzdem eine Leiste; why_new=Klasse neu; seam=none; no_claim=Rendering mit WordPress
- Plugin `src/tests/PostRefresherTest.php` erweitern: drei Fälle aus dem Diagramm.
  Value: protects=D4 Datum + Cache; fails_when=Beitrag mit Leiste bleibt alt oder Beitrag mit 2 Attraktionen wird datiert; why_new=bisher nur Tag-genau; seam=none; no_claim=echte WP-Datenbank (Fake-Store)
- Browser (/browse, lokal): Budvar-Beitrag mit und ohne Box, Desktop und 375 px, Beitrag mit zwei Attraktionen, Attraktion unter der Schwelle.

**Tests made obsolete by this plan:** keine; die Assertions zu Zeiten- und Preis-Markup in `AttractionFactsWidgetTest` werden angepasst, nicht gelöscht.

### R-REG: Regressionsvertrag für das Fakten-Widget
Finding: Section 3, CRITICAL, confidence 8/10, app/Models/Attraction.php:588-592 (`$lines = array_map('e', $this->compactDayLines(` … `$content = implode('<br>', $lines);`) und :637 (`e($label !== null ? "{$amount} ({$label})" : $amount)`), Reviewer: Claude (Test review)
Plan baseline: Plan ändert Zeiten- und Preis-Markup des bestehenden Fakten-Widgets (Laravel 3); kein Regressionsvertrag genehmigt
Runtime evidence: Bestehende Tests decken Saison-Attribute, Standard-Saison, erste Preiszeile, gratis, Fußnote, Label-`dt`, Route, Escaping und Änderungserkennung ab (`AttractionFactsWidgetTest.php:106-416`, `FactsLabelTest.php:8-41`, `widgets-season.test.js`).
Comparison grid:
| Wahl | Aktuell | A | B |
|---|---|---|---|
| R-REG Vertrag | keiner | Erhalten: `dd.am-facts-season` mit `data-season-*` und `am-facts-inactive`, `dt.am-facts-price-label`, Route-Link, Escaping, Änderungserkennung, Zellen entfallen ohne Daten. Gewollt anders: Zeiten zweispaltig, Betrag fett ohne Klammern, neue Zelle Anfahrt, `data-am-bar`. Bestehende Tests anpassen, nicht löschen. | wie A, zusätzlich ein Golden-Test mit dem kompletten HTML einer Beispiel-Attraktion |
| übrige Rows | approved | unverändert | unverändert |
Question D11:
D11 — Projekt: Fakten-Leiste. Welche Eigenschaften des Fakten-Widgets müssen beim Umbau erhalten bleiben?

Der Plan ändert das Markup von Öffnungszeiten und Eintritt (app/Models/Attraction.php:588 und :637). Das Widget wird schon im Listicle-Plan und vom Saison-Script im Plugin genutzt. Die bestehenden Tests decken Saisons, Preise, Label, Route, Escaping und Änderungserkennung ab.

ELI10: Wir bauen am Widget um. Vorher legen wir fest, was gleich bleiben muss, damit das Saison-Script und das Label im Listicle weiter funktionieren.

Recommendation: A, weil die bestehenden Tests den Vertrag schon prüfen und ein Golden-Test bei jeder gewollten Markup-Änderung mitgepflegt werden müsste.

Pros / cons:
✅ A: klarer Vertrag, vorhandene Tests tragen ihn
❌ A: Gesamt-HTML wird nicht als Ganzes geprüft
✅ B: jede Markup-Änderung fällt sofort auf
❌ B: Golden-Datei bei jeder gewollten Änderung anpassen

Completeness: A 9/10, B 10/10
Net: A reicht, B ist strenger, aber pflegeintensiver.
Header: Regression
Options:
A) Vertrag + Tests anpassen (recommended)
Erhalten: `dd.am-facts-season` mit `data-season-*` und `am-facts-inactive`, `dt.am-facts-price-label`, Route-Link, Escaping, Änderungserkennung, leere Zellen entfallen. Gewollt anders: Zeiten zweispaltig, Betrag fett ohne Klammern, Zelle Anfahrt, `data-am-bar`. Bestehende Tests anpassen, nicht löschen. CC ~10 Min.
B) Zusätzlich Golden-Test
Wie A, plus Golden-Test mit komplettem HTML einer Beispiel-Attraktion (DE und EN). CC ~15 Min, Pflege bei jeder Markup-Änderung.

State: approved
Actual answer: A) Vertrag + Tests anpassen (D11, 03.12.2026)
Accepted scope: Erhalten bleiben `dd.am-facts-season` mit `data-season-*` und `am-facts-inactive`, `dt.am-facts-price-label`, Route-Link, Escaping, Änderungserkennung, leere Zellen entfallen; gewollt anders: Zeiten zweispaltig, Betrag fett ohne Klammern, Zelle Anfahrt, `data-am-bar`; bestehende Tests anpassen, nicht löschen
History: —

Section 3 dispositions: R-REG → D11 accepted A; geplante Tests sind Pflichtnachweise der genehmigten Entscheidungen D3, D4, D5, D7, D11.

## Section 4 — Performance

- `[INFORMATIONAL] (confidence: 7/10) eniky-travel/inc/kurz-gesagt.php:116` — Pro Einzelbeitrag kommen ein Regex über `post_content` und höchstens eine Abfrage `Database::get()` (Primärschlüssel, `class-database.php:189-195`) dazu. Skala: ein Aufruf pro ungecachtem Seitenaufruf; WP Rocket liefert sonst gecachte Seiten. Kein Handlungsbedarf.
- `[INFORMATIONAL] (confidence: 7/10) attraction-manager/includes/class-post-repository.php:47-61` — Der Refresher-Zusatz (D4) sucht mit allen Attraktions-Tags; die `LIKE`-Suche über `post_content` läuft schon heute für `JSON_LD_TAGS` mit denselben Tags (`class-widget-changes.php:37`). Skala: einmal pro Sync einer geänderten Attraktion. Kein Handlungsbedarf.
- Keine Schleifen mit Abfragen, keine neuen Caches.

Section 4 dispositions: keine Befunde mit Handlungsbedarf.

## Outside Voice (Claude subagent, native fallback)

Codex nicht installiert (`CODEX_MODE: not_installed`), unabhängiger Plan-Subagent innerhalb der 5-Minuten-Frist abgeschlossen. VERDICT: FINDINGS, 10 Befunde (3 High, 4 Medium, 3 Low). Volltext im Gesprächsverlauf vom 03.12.2026.

**Ohne neue Frage übernommen (notwendige Umsetzung genehmigter Entscheidungen):**
- OV5 (D4): `Post_Store::find_candidate_posts()` liefert zusätzlich `source` (`content`|`meta`), Fake-Store im `PostRefresherTest` angepasst; ein Extraktor `Facts_Bar::attraction_ids_in()` mit denselben Quote- und Escape-Regeln wie `Shortcode_Matcher` (gemeinsame Regex-Bausteine), getestet mit den Fällen aus `ShortcodeMatcherTest`.
- OV6 (D10): Der Rollout-Abschnitt nennt einen einzigen Ablauf (Fakten-Widget und Leiste) und verbietet `locations:regenerate-widgets` ohne anschließendes `--force`; Standardweg ist „Renew all widgets“.
- OV8 (D6 „CSS für beide Fälle“): Reset-Regeln für die Leiste im `entry-header` (Textausrichtung, Schriftgrößen, Abstände), Prüfung mit und ohne Box.
- OV9 (D4 + Anzeige nur bei `post`): Der Refresher-Zusatz datiert nur Beiträge vom Typ `post`, also nur solche, die die Leiste zeigen können.
- OV10 (D2): CSS und JS für die Leiste werden auf den Wrapper aus eniky-travel begrenzt, nicht auf `data-am-bar`.

### R-OV1: Doppelte Inhalte (Leiste + Widget im Text)
Finding: OV1, High, Reviewer: Claude subagent; geprüft: `class-shortcodes.php:154-165` (`[attraction_facts]` gibt dasselbe `widget_facts` aus)
Plan baseline: keine Regel; D3 genehmigt Leiste bei genau einer ID
Runtime evidence: Leiste und `[attraction_facts]` liefern identisches HTML. Kontakt-, Zeiten- und Preis-Widget überschneiden sich nur teilweise (Adresse, Webseite, Zeiten, Preise in ausführlicher Form).
Comparison grid:
| Wahl | Aktuell | A | B | C | D |
|---|---|---|---|---|---|
| R-OV1 Doppelung | keine Regel | keine Leiste, wenn der Inhalt `[attraction_facts]` derselben ID enthält | Leiste immer, auch doppelt | 15 Min untersuchen, wie viele Beiträge `[attraction_facts]` enthalten, Regel bleibt offen | zurückstellen, Regel bleibt offen |
| übrige Rows | approved | unverändert | unverändert | unverändert | unverändert |
Question D12:
D12 — Projekt: Fakten-Leiste. Was passiert, wenn ein Beitrag das Fakten-Widget schon im Text hat?

Die Leiste ist dasselbe HTML wie `[attraction_facts]` (class-shortcodes.php:154). Ein Beitrag mit `[attraction_facts id=12]` im Text würde das Widget zweimal zeigen. Kontakt-, Zeiten- und Preis-Widgets im Text wiederholen nur Teile davon, ausführlicher.

ELI10: Wenn die Faktenbox schon im Artikel steht, soll sie nicht noch einmal oben auftauchen.

Recommendation: A, weil doppelt identisches HTML ein klarer Fehler ist, während die ausführlicheren Widgets im Text die Kurzfassung oben sinnvoll ergänzen.

Pros / cons:
✅ A: keine identische Doppelung, eine Zeile Logik plus Test
❌ A: Die Leiste fehlt oben, wenn jemand das Widget weiter unten einsetzt
✅ B: Leiste immer an derselben Stelle
❌ B: identisches Widget zweimal
✅ C: Entscheidung auf Daten
❌ C: verzögert, Regel bleibt offen
✅ D: nichts zu tun
❌ D: Fehler bleibt möglich

Completeness: A 9/10, B 5/10, C 7/10, D 4/10
Net: A verhindert den Fehler mit minimalem Aufwand.
Header: Doppelung
Options:
A) Keine Leiste bei Widget
Enthält der Beitragsinhalt `[attraction_facts]` mit derselben ID, erscheint keine Leiste oben. Andere Widgets im Text bleiben erlaubt. Test im FactsBarTest. CC ~5 Min.
B) Leiste immer
Leiste erscheint auch, wenn `[attraction_facts]` im Text steht.
C) Erst untersuchen
15 Min Zählung lokal und live, wie viele Beiträge `[attraction_facts]` enthalten; Regel bleibt bis dahin offen, keine Umsetzung.
D) Zurückstellen
Regel zurückstellen; nur diese Frage bleibt offen, alles andere unverändert.

State: approved
Actual answer: Other (D12, 03.12.2026): „Facts Widget ist noch nicht live. Ich würde jetzt definieren, dass wir das Widget nicht mehr anbieten. Also nutzen wir immer die Leiste.“ Präzisiert durch D13 = B.
Accepted scope: siehe R-OV1b (D13); ein Doppelungs-Check entfällt, weil es `[attraction_facts]` nicht mehr gibt
History: pending (Klärung in D13) → approved mit D13

### R-OV1b: Was „Widget nicht mehr anbieten“ für `[attraction_facts]` bedeutet
Finding: OV1 (Folgefrage zu D12), Reviewer: Claude
Plan baseline: D12-Antwort des Users (siehe R-OV1); Listicle-Spec nutzt pro Ort `[attraction_facts id=A label="…"]` (`docs/superpowers/specs/2026-11-14-listicle-design.md:138`)
Runtime evidence: Der Shortcode wird Redakteuren angeboten in der Admin-Liste (`admin/views/list-page.php:63`, Spalte in `admin/views/list.php:164`) und in README/README-LARAVEL/CLAUDE.md. Live ist er noch nicht.
Comparison grid:
| Wahl | Aktuell | A | B | C |
|---|---|---|---|---|
| R-OV1b Shortcode | angeboten (Admin-Liste, Doku) | bleibt technisch für Listicles, wird Redakteuren nicht mehr angeboten (Admin-Liste, Doku als intern markiert) | komplett entfernen, Listicle-Spec auf anderen Weg umstellen | komplett entfernen, Listicle-Fakten in Teil 2 neu planen |
| Doppelung Leiste + Widget im Text (D12) | offen | entfällt für Artikel, kein Extra-Check | entfällt | entfällt |
| `label`-Attribut / `Facts_Label` | vorhanden | bleibt (Listicle) | entfällt | entfällt |
| übrige Rows | approved | unverändert | unverändert | unverändert |
Question D13:
D13 — Projekt: Fakten-Leiste. Was heißt „Fakten-Widget nicht mehr anbieten“ für den Shortcode `[attraction_facts]`?

Die Listicle-Spec braucht ihn: Jeder Ort im Listicle zeigt seine Fakten per `[attraction_facts id=… label="…"]` (docs/superpowers/specs/2026-11-14-listicle-design.md:138). Redakteuren angeboten wird er heute in der Admin-Liste des Plugins (admin/views/list-page.php:63) und in der Doku.

ELI10: In normalen Artikeln gibt es künftig nur die Leiste oben. Das Listicle setzt die Fakten-Box aber intern pro Ort ein. Die Frage ist, ob wir den Baustein ganz wegwerfen oder nur aus dem Werkzeugkasten der Redakteure nehmen.

Recommendation: A, weil das Listicle den Baustein unverändert weiter nutzen kann und Redakteure trotzdem nur noch die Leiste sehen.

Pros / cons:
✅ A: Listicle-Plan bleibt gültig, wenig Arbeit
❌ A: Shortcode existiert technisch weiter, könnte von Hand eingesetzt werden
✅ B: kein verwaister Baustein
❌ B: Listicle-Spec muss umgebaut werden
✅ C: sofort aufgeräumt
❌ C: Teil 2 muss die Fakten im Listicle neu planen

Completeness: A 9/10, B 8/10, C 6/10
Net: A erfüllt deinen Wunsch für Artikel ohne den Listicle-Plan zu brechen.
Header: Shortcode
Options:
A) Nur intern (recommended)
`[attraction_facts]` bleibt technisch für Listicles (inkl. `label`). Aus der Admin-Liste (Hinweis und Spalte) entfernt, in README/CLAUDE.md als intern für Listicles markiert. In Artikeln gibt es nur die Leiste; ein Doppelungs-Check entfällt. CC ~10 Min.
B) Entfernen, Spec anpassen
Shortcode und `Facts_Label` entfernen; Listicle-Spec jetzt auf einen anderen Weg umstellen (z. B. löst `[listicle]` die Fakten selbst auf). CC ~30 Min plus Spec-Änderung.
C) Entfernen, später planen
Shortcode und `Facts_Label` entfernen; wie das Listicle Fakten zeigt, wird in Teil 2 neu geplant.

State: approved
Actual answer: B) Entfernen, Spec anpassen (D13, 03.12.2026)
Accepted scope: Plugin: Shortcode `attraction_facts` und `Facts_Label` samt `FactsLabelTest` entfernen (vom User mit D13 genehmigt); Hinweis und Spalte in der Admin-Liste (`admin/views/list-page.php:63`, `admin/views/list.php:164`) sowie README, README-LARAVEL und CLAUDE.md bereinigen; `Widget_Changes`: `widget_facts` hat keinen Shortcode-Tag mehr, eine Änderung datiert die Beiträge mit Leiste (D4), `attraction_facts` raus aus `JSON_LD_TAGS`. Laravel: `generateFactsHtml()`, Feld `facts_html` und Admin-Vorschau bleiben; Shortcode-Listen in `docs/ARTIKELDATUM_UND_CACHE.md` anpassen. Listicle-Spec geändert: Platzhalter `<div class="am-listicle-facts" data-attraction="A" data-label="…">`, aufgelöst vom `[listicle]`-Handler (Änderungshinweis in `docs/superpowers/specs/2026-11-14-listicle-design.md:8`, erledigt 03.12.2026).
History: —

### R-OV2: Abschalten der Leiste je Beitrag
Finding: OV2, High, Reviewer: Claude subagent; geprüft: lokal nur ein veröffentlichter Beitrag mit `[attraction_*]` (52771)
Plan baseline: D3 A (automatisch, genau eine ID), kein Abschalten
Runtime evidence: Lokale Stichprobe zu klein; live unbekannt. Ein Stadtführer mit genau einem Attraktions-Widget bekäme die Leiste dieser Attraktion.
Comparison grid:
| Wahl | Aktuell | A | B | C | D |
|---|---|---|---|---|---|
| R-OV2 Abschalten | keins | Häkchen „Keine Fakten-Leiste“ (ACF, eniky-travel) je Beitrag | D3 unverändert, kein Abschalten | live zählen (Beiträge mit genau einer ID, Stichprobe Titel), D3 bleibt, Abschalten offen | zurückstellen |
| R-O2 Zuordnung | approved A (D3) | unverändert | unverändert | unverändert | unverändert |
| übrige Rows | approved | unverändert | unverändert | unverändert | unverändert |
Question D14:
D14 — Projekt: Fakten-Leiste. Brauchen Redakteure ein Häkchen, um die Leiste in einem Beitrag abzuschalten?

Die automatische Zuordnung (D3) zeigt die Leiste in jedem Beitrag mit genau einer Attraktion. Ein Stadtführer, der nur eine Attraktion als Widget einbindet, bekäme deren Leiste unter seine Überschrift. Lokal gibt es nur einen solchen Beitrag, die Live-Lage kenne ich nicht.

ELI10: Die Automatik rät manchmal falsch. Ein Häkchen „hier keine Leiste“ ist die Notbremse.

Recommendation: A, weil die Automatik bleibt und Fehlgriffe ohne Code-Änderung behoben werden können.

Pros / cons:
✅ A: Automatik plus Notbremse, ein ACF-Feld
❌ A: ein Feld mehr im Editor
✅ B: nichts zu tun
❌ B: falsche Leisten nur durch Umbau des Beitrags zu beheben
✅ C: Entscheidung auf Live-Daten
❌ C: braucht Zugriff auf die Live-Datenbank, verzögert
✅ D: nichts jetzt
❌ D: Risiko bleibt offen

Completeness: A 9/10, B 6/10, C 7/10, D 4/10
Net: A sichert die Automatik billig ab.
Header: Abschalten
Options:
A) Häkchen je Beitrag
ACF-Feld „Keine Fakten-Leiste“ in eniky-travel (in der Gruppe „Kurz gesagt“). Gesetzt = keine Leiste; der Refresher-Zusatz (D4) datiert solche Beiträge nicht. CC ~10 Min.
B) Kein Abschalten
D3 bleibt ohne Ausnahme.
C) Erst live zählen
Live zählen, wie viele Beiträge genau eine Attraktions-ID haben, und Titel stichprobenartig prüfen; Abschalten bleibt bis dahin offen.
D) Zurückstellen
Nur diese Frage bleibt offen.

State: approved
Actual answer: Other (D14, 03.12.2026): „Listicles haben eigentlich nichts mit den anderen Elementen zu tun. Bitte behandle sie getrennt. Die Fakten-Leiste soll nur in Posts erscheinen. Posts ohne Widgets haben keine Faktenleiste.“
Accepted scope: kein Abschalt-Häkchen (entspricht B); D3 bleibt: Leiste nur bei Beiträgen vom Typ `post` mit Attraktions-Widgets, ohne Widgets keine Leiste; Listicles sind nicht Teil dieses Plans (Spec-Änderung aus D13 bleibt als Hinweis für Teil 2, OV10 entfällt hier)
History: —

### R-OV4: Zählen Shortcodes in Metafeldern? (entfällt durch D16)
Finding: OV4, Medium, Reviewer: Claude subagent; geprüft: `class-post-repository.php:53-55` (Refresher durchsucht `postmeta`)
Plan baseline: D3 A mit Zuordnung aus `post_content`
Runtime evidence: Der Refresher findet Shortcodes auch in Metafeldern; ob Beiträge live Attraktions-Shortcodes in Metafeldern haben, ist unbekannt.
Comparison grid:
| Wahl | Aktuell | A | B | C | D |
|---|---|---|---|---|---|
| R-OV4 Quellen | nur Inhalt (Plan) | nur `post_content` zählt, für Leiste und Refresher-Zusatz | Inhalt + Metafelder zählen für „genau eine ID“ | lokal/live zählen, ob Metafelder Attraktions-Shortcodes enthalten; offen | zurückstellen |
| übrige Rows | approved | unverändert | unverändert | unverändert | unverändert |
Question D15:
D15 — Projekt: Fakten-Leiste. Zählen Attraktions-Shortcodes in Zusatzfeldern (Metafeldern) bei der Zuordnung mit?

Der Refresher sucht Shortcodes auch in Metafeldern (class-post-repository.php:53). Die Leiste schaut bisher nur in den Beitragstext. Steht im Text ID 12 und in einem Zusatzfeld ID 13, gäbe es trotzdem eine Leiste für 12.

ELI10: Die Widgets stehen normalerweise im Text. Manche Felder neben dem Text könnten auch welche enthalten. Sollen die mitzählen?

Recommendation: A, weil du die Leiste an „Posts mit Widgets“ knüpfst und die Widgets im Text stehen; das ist einfach und schnell beim Seitenaufruf.

Pros / cons:
✅ A: einfach, eine Quelle, kein Laden aller Metafelder
❌ A: Widgets in Zusatzfeldern werden übersehen
✅ B: „mehrere IDs = keine Leiste“ gilt vollständig
❌ B: alle Metafelder bei jedem Aufruf lesen, mehr Logik
✅ C: Entscheidung auf Daten
❌ C: verzögert
✅ D: nichts jetzt
❌ D: offen

Completeness: A 8/10, B 9/10, C 7/10, D 4/10
Net: A passt zu „Posts mit Widgets“ und bleibt einfach.
Header: Metafelder
Options:
A) Nur Beitragstext
Nur `post_content` zählt, für die Leiste und für den Refresher-Zusatz (D4); Metafeld-Treffer werden dafür ignoriert. CC ~0 Min extra.
B) Text + Metafelder
IDs aus Text und Metafeldern zählen zusammen; genau eine ID insgesamt = Leiste. CC ~15 Min.
C) Erst zählen
Zählen, ob Metafelder Attraktions-Shortcodes enthalten; Regel bleibt offen.
D) Zurückstellen
Nur diese Frage bleibt offen.

State: approved
Actual answer: Other (D15, 03.12.2026): „Das wird ja immer komplexer. Lieber doch ein Custom Field mit ID. Oder sowas?“ → öffnet D3 neu (R-O2, D16)
Accepted scope: entfällt durch D16 A (Zuordnung per Feld, keine Shortcode-Auswertung beim Seitenaufruf)
History: —

### R-O2 (neu geöffnet): Zuordnung per eigenem Feld
Finding: Folge aus D15 (User wünscht Vereinfachung), Reviewer: Claude
Plan baseline: D3 A (automatisch aus Shortcodes), D4 A (Refresher über dieselbe Zuordnung)
Runtime evidence: Die automatische Zuordnung braucht einen ID-Extraktor mit Quote-Regeln, eine `source`-Unterscheidung im Store (OV5) und Regeln für Metafelder (OV4). Mit einem Feld findet der Refresher Beiträge per Meta-Abfrage (`meta_key` + `meta_value` = ID).
Comparison grid:
| Wahl | Aktuell | A | B | C |
|---|---|---|---|---|
| R-O2 Zuordnung | approved A (D3, automatisch) | Feld „Attraktion für die Fakten-Leiste“ je Beitrag + einmalige Vorbelegung per WP-CLI aus Beiträgen mit genau einer ID | Feld ohne Vorbelegung | Automatik bleibt (D3) |
| R-REF Refresher (D4: Datum + Cache) | über Zuordnung aus Inhalt | über Meta-Abfrage | über Meta-Abfrage | über Zuordnung aus Inhalt |
| OV4 Metafelder, OV5 `source`/Extraktor | offen / Umsetzung | entfallen | entfallen | bleiben |
| übrige Rows | approved | unverändert | unverändert | unverändert |
Question D16:
D16 — Projekt: Fakten-Leiste. Zuordnung neu: eigenes Feld mit der Attraktion je Beitrag?

Du hast in D15 ein Feld statt der Automatik vorgeschlagen. Das macht vieles einfacher: kein Durchsuchen des Textes, keine Sonderfälle mit Metafeldern, der Refresher findet Beiträge mit einer einfachen Abfrage. Nachteil: Bestehende Beiträge brauchen einen Wert. Das ließe sich einmalig per WP-CLI vorbelegen, und zwar für Beiträge, die genau eine Attraktion im Text haben.

ELI10: Statt zu raten, welche Attraktion gemeint ist, wählt man sie im Beitrag aus einer Liste aus. Für die alten Beiträge füllen wir die Liste einmal automatisch vor.

Recommendation: A, weil das Feld die Logik stark vereinfacht und die Vorbelegung die meisten Beiträge sofort versorgt.

Pros / cons:
✅ A: einfach und eindeutig, alte Beiträge sofort versorgt, später korrigierbar
❌ A: Vorbelegung ist ein einmaliger Schritt beim Rollout
✅ B: am einfachsten
❌ B: alle alten Beiträge von Hand pflegen
✅ C: keine Pflege
❌ C: mehr Logik (Extraktor, Metafelder, Store-Schnittstelle)

Completeness: A 9/10, B 7/10, C 8/10
Net: A verbindet einfache Technik mit sofortiger Abdeckung.
Header: Feld
Options:
A) Feld + Vorbelegung (recommended)
attraction-manager registriert das Meta-Feld `am_facts_bar_attraction` mit Auswahlbox „Attraktion für die Fakten-Leiste“ (Attraktionen der Site nach Name und Stadt) an Beiträgen. Leer = keine Leiste. Refresher (D4) findet Beiträge per Meta-Abfrage. Einmaliger WP-CLI-Befehl belegt Beiträge mit genau einer Attraktions-ID im Text vor (Probelauf mit `--dry-run`). CC ~25 Min.
B) Nur Feld
Wie A, aber ohne Vorbelegung; alle Beiträge werden von Hand gepflegt. CC ~15 Min.
C) Automatik bleibt
D3 bleibt; OV4/OV5 werden wie besprochen umgesetzt.

State: approved
Actual answer: A) Feld + Vorbelegung (D16, 03.12.2026)
Accepted scope: attraction-manager registriert Meta-Feld `am_facts_bar_attraction` mit Auswahlbox „Attraktion für die Fakten-Leiste“ (Attraktionen der Site nach Name und Stadt) an Beiträgen vom Typ `post`; leer = keine Leiste; Refresher (D4) findet Beiträge per Meta-Abfrage; einmaliger WP-CLI-Befehl belegt Beiträge mit genau einer Attraktions-ID im Text vor, mit `--dry-run`
History: D3 A (automatisch) genehmigt am 03.12.2026, ersetzt durch D16 A. Folgen: D15 (Metafelder) entfällt; OV5 entfällt bis auf den ID-Extraktor für den WP-CLI-Befehl; D4 bleibt (Datum + Cache), Mechanismus jetzt Meta-Abfrage

### R-OV7: Englischer Rückfall für Anfahrt und Parken
Finding: OV7, Medium, Reviewer: Claude subagent; geprüft: Plan Laravel 1 („Bei EN wird wie bei der Webseite auf DE zurückgegriffen“), `app/Models/Attraction.php:515` (`$website = $isEnglish ? ($this->en_website ?: $this->website) : $this->website;`)
Plan baseline: EN fällt für alle neuen Felder auf DE zurück (nicht einzeln genehmigt)
Runtime evidence: Die Webseite ist eine URL und sprachneutral; Parken ist Fließtext, Linien und Haltestellen sind meist Eigennamen.
Comparison grid:
| Wahl | Aktuell | A | B | C | D |
|---|---|---|---|---|---|
| R-OV7 EN-Rückfall | alle Felder auf DE | Linien und Haltestelle fallen auf DE zurück, Parken nicht | alle Felder fallen auf DE zurück | kein Rückfall, alle Felder je Sprache | zurückstellen |
| Regel D5 auf EN | zählt Rückfall mit | Anfahrt zählt mit Rückfall (Linien/Haltestelle) | zählt mit | zählt nur EN | offen |
| übrige Rows | approved | unverändert | unverändert | unverändert | unverändert |
Question D17:
D17 — Projekt: Fakten-Leiste. Was zeigt die englische Seite, wenn Anfahrt oder Parken nur auf Deutsch gepflegt sind?

Der Plan lässt alle neuen Felder auf Deutsch zurückfallen, wie bei der Webseite (app/Models/Attraction.php:515). Die Webseite ist aber eine URL. Linien („Tram 2A“) und Haltestellen sind meist Eigennamen, Parken ist deutscher Fließtext.

ELI10: Haltestellennamen sind in jeder Sprache gleich, ein Satz über Parkplätze nicht.

Recommendation: A, weil Linien und Haltestellen ohne Übersetzung funktionieren, deutscher Parktext auf der englischen Seite aber falsch wirkt.

Pros / cons:
✅ A: EN-Leiste vollständig, ohne deutschen Fließtext
❌ A: Parken auf EN nur, wenn übersetzt
✅ B: am meisten Inhalt auf EN
❌ B: deutscher Parktext auf der englischen Seite
✅ C: sauber getrennt
❌ C: EN-Leiste oft ohne Anfahrt, weniger Leisten

Completeness: A 9/10, B 6/10, C 7/10, D 4/10
Net: A trennt Eigennamen von Fließtext.
Header: EN-Rückfall
Options:
A) Nur Linien/Haltestelle
`en_transit_lines` und `en_transit_stop` fallen auf DE zurück, `en_parking` nicht. Test für beide Fälle. CC ~5 Min.
B) Alle Felder
Alle drei Felder fallen auf DE zurück.
C) Kein Rückfall
Jede Sprache nur mit eigenen Werten.
D) Zurückstellen
Nur diese Frage bleibt offen.

State: approved
Actual answer: Other (D17, 03.12.2026): „Es muss immer DE und EN Version geben.“
Accepted scope: kein Rückfall (entspricht C); Linien, Haltestelle und Parken werden je Sprache gepflegt; das Formular verlangt das Gegenstück, sobald eine Sprache gefüllt ist (z. B. `en_parking` Pflicht, wenn `parking` gefüllt, und umgekehrt); die Regel D5 zählt je Sprache nur die eigenen Werte; Tests für Validierung und beide Sprachen
History: —

**Outside Voice dispositions:** OV1 → D12/D13 (Shortcode entfernt); OV2 → D14 (kein Abschalten) und durch D16 (Feld) überholt; OV3 → TODO-Frage D18; OV4 → entfällt durch D16; OV5 → entfällt durch D16 bis auf den ID-Extraktor des WP-CLI-Befehls; OV6, OV8, OV9 → übernommen als Umsetzung; OV7 → D17 (kein Rückfall, beide Sprachen Pflicht); OV10 → entfällt (Listicles getrennt, D14).

## TODO-Entscheidungen

### R-TODO1: Datenlage live messen und Anfahrt-Daten pflegen
Finding: OV3, High, Reviewer: Claude subagent; lokal 12 Attraktionen, 2 mit Zeiten, 1 mit Preisen [measured: lokale DB]
What: Live (DE und EN) zählen, wie viele Attraktionen die Regel D5 erfüllen und wie viele Beiträge die WP-CLI-Vorbelegung (D16) treffen würde; danach Anfahrt (DE/EN), Öffnungszeiten und Preise der wichtigsten Attraktionen pflegen.
Why: Ohne gepflegte Daten erscheint die Leiste nach dem Rollout kaum.
Pros: Nutzen der Leiste wird planbar; Rollout lohnt sich sichtbar.
Cons: Redaktionsaufwand, kein Code.
Context: Regel D5 in `Attraction::generateFactsHtml()`; Vorbelegung per WP-CLI mit `--dry-run` liefert die Beitragszahl ohne Änderung.
Depends on / blocked by: Laravel-Felder für Anfahrt (dieser Plan) und WP-CLI-Befehl (D16).
Question D18:
D18 — Projekt: Fakten-Leiste. TODO: Live-Datenlage messen und Anfahrt-Daten pflegen?

Lokal erfüllen fast keine Attraktionen die Regel „Adresse + 2 von 3“; Anfahrt ist ein neues, leeres Feld. Ohne Pflege erscheint die Leiste nach dem Rollout kaum.

ELI10: Die Leiste ist fertig gebaut, aber leer, solange niemand die Daten einträgt.

Recommendation: A, weil das Redaktionsarbeit ist, nicht Code, und sie neben der Umsetzung laufen kann.

Pros / cons:
✅ A: festgehalten, läuft parallel
❌ A: neue Datei TODOS.md
✅ B: nichts zu tun
❌ B: Risiko einer fast leeren Einführung
✅ C: Zählung gleich mitbauen (Artisan-Befehl für die Statistik)
❌ C: mehr Umfang im PR

Completeness: A 9/10, B 4/10, C 8/10
Net: A hält das Risiko sichtbar ohne den PR zu vergrößern.
Header: TODO Daten
Options:
A) In TODOS.md aufnehmen
Neue Datei TODOS.md mit diesem Punkt (What/Why/Kontext/Abhängigkeiten).
B) Überspringen
Kein TODO.
C) Jetzt mitbauen
Artisan-Befehl, der je Sprache zählt, wie viele Attraktionen die Regel erfüllen und welche Zelle fehlt; Teil des Laravel-PRs.

State: approved
Actual answer: B) Überspringen (D18, 03.12.2026)
Accepted scope: kein TODO; Risiko „wenige Leisten nach Rollout“ bleibt als bekannte Einschränkung im Abschnitt „Failure modes“
History: —

Approval readiness: PASS — geprüft D2–D18: D2 B, D3 → ersetzt durch D16 A, D4 A, D5 A, D6 A, D7 A, D8 A, D9 A, D10 A, D11 A, D12 Other (→ D13), D13 B, D14 Other (kein Abschalten), D15 Other (→ D16), D16 A, D17 Other (kein Rückfall, beide Sprachen Pflicht), D18 B; OV5/OV6/OV8/OV9 als notwendige Umsetzung genehmigter Entscheidungen übernommen.

## NOT in scope
- Listicles (Teil 2/3): getrennt geplant (D14); nur der Änderungshinweis in der Listicle-Spec (D13) ist erledigt.
- Bahnhof als eigene Angabe: vom User offen gelassen.
- Abschalt-Häkchen je Beitrag: nicht nötig, das Feld aus D16 leer lassen genügt (D14).
- Live-Zählung und Datenpflege: kein TODO (D18), bekannte Einschränkung.
- Golden-Test des kompletten Widget-HTML (D11 A).

## What already exists
- `Attraction::generateFactsHtml()` mit Adresse, Zeiten, Eintritt, Webseite: wird erweitert, nicht neu gebaut.
- Änderungserkennung `assignWidgetHtml()`/`normalizeHtml()`: trägt die Markierung aus D2 ohne Zusatzcode.
- Post-Refresher und Post-Store im Plugin: um die Meta-Abfrage erweitert.
- „Renew all widgets“: Rollout ohne Neudatierung (D10).
- Box „Kurz gesagt“ (`eniky_kurz_gesagt()`): bekommt die Leiste als zweite Ausgabe.
- Saison-Script `widgets.js`: unverändert für `dd.am-facts-season` (Vertrag D11).

## Failure modes
| Pfad | Realistischer Fehler | Test / Behandlung | Für Nutzer sichtbar |
|---|---|---|---|
| Regel D5 | Zelle zählt, obwohl leer (z. B. nur Leerzeichen) | Tabellen-Test, Regel aus erzeugten Zellen | Leiste mit Lücken |
| Feld → Ausgabe | Attraktion im Plugin gelöscht, Feld zeigt noch darauf | `Database::get()` liefert null → `''`, Test | keine Leiste (still, gewollt) |
| Refresher | Beitrag mit Feld wird bei Faktenänderung nicht datiert | PostRefresherTest | altes Datum, Cache frisch nur per JSON-LD |
| Rollout | `regenerate-widgets` ohne `--force` → Massen-Neudatierung | Doku-Verbot (OV6) | alle Beiträge „Aktualisiert“ — **kein Test, nur Doku** |
| Vorbelegung | falscher Beitrag bekommt eine Attraktion | `--dry-run`, Feld im Editor korrigierbar | falsche Leiste bis zur Korrektur |
| Datenlage | kaum Attraktionen erfüllen D5 | keiner (D18 B) | Leiste erscheint selten — bekannte Einschränkung |

Critical gaps (kein Test, keine Behandlung, still): keine. Der Rollout-Fehler ist sichtbar und dokumentiert.

## Worktree parallelization strategy
| Step | Modules touched | Depends on |
|---|---|---|
| Fakten-Widget abschließen | Laravel app/, Plugin includes/ | — |
| Laravel Leiste | app/Models, app/Filament, database/migrations, tests/ | Fakten-Widget gemergt |
| Plugin Leiste | attraction-manager/includes, assets/, src/tests | Fakten-Widget gemergt |
| eniky-travel | inc/, assets/css | Plugin-Funktion (Name/Signatur) |

Lane A: Laravel Leiste. Lane B: Plugin Leiste → eniky-travel. Start A + B nach dem Merge des Fakten-Widgets; eniky-travel nach der Signatur von `attraction_manager_facts_bar()`. Konflikt: Markup/Klassennamen (`am-facts-*`, `data-am-bar`) zwischen A und B abstimmen; CSS-Kopie in der Admin-Vorschau zuletzt aus B übernehmen.

## Implementation Tasks
Synthesized from this review's findings. Each task derives from a specific finding above.

- [ ] **T1 (P1, human: ~2h / CC: ~15min)** — Fakten-Widget — abschließen und mergen
  - Surfaced by: D9 — Branches nicht gepusht
  - Files: beide `feature/facts-widget`-Branches
  - Verify: Plan 2026-11-14 Schritt 8, PRs grün
- [ ] **T2 (P1, human: ~1d / CC: ~30min)** — Laravel — Felder Anfahrt/Parken, Zelle, Markup, Regel, Markierung
  - Surfaced by: D5, D7, D8, D11, D17, Section 2
  - Files: Migration, `app/Models/Attraction.php`, `app/Filament/Resources/AttractionResource.php`, `tests/Feature/AttractionFactsWidgetTest.php`, `tests/Feature/AttractionResourceTest.php`
  - Verify: `php artisan test --compact tests/Feature/AttractionFactsWidgetTest.php tests/Feature/AttractionResourceTest.php`
- [ ] **T3 (P1, human: ~1d / CC: ~30min)** — attraction-manager — Shortcode entfernen, Feld, Ausgabe-Funktion, Refresher, WP-CLI, CSS, 1.7.0
  - Surfaced by: D4, D10, D13, D16, OV6, OV8, OV9
  - Files: `includes/class-shortcodes.php`, `includes/class-facts-label.php` (löschen), neue `includes/class-facts-bar.php`, `includes/class-post-refresher.php`, `includes/class-post-repository.php`, `includes/interface-post-store.php`, `includes/class-widget-changes.php`, `admin/views/*`, `assets/css/widgets.scss`, README*, CLAUDE.md, `src/tests/*`
  - Verify: `vendor/bin/phpunit`, `npm run test:js`, `php -l`
- [ ] **T4 (P1, human: ~2h / CC: ~10min)** — eniky-travel — Leiste nach der Box, auch ohne Box
  - Surfaced by: D6, Section 1
  - Files: `inc/kurz-gesagt.php`, `assets/css/kurz-gesagt.css`
  - Verify: `wp eval`, /browse Desktop + 375 px
- [ ] **T5 (P2, human: ~1h / CC: ~10min)** — Doku — Rollout und Shortcode-Listen
  - Surfaced by: D10, D13, OV6
  - Files: `docs/ARTIKELDATUM_UND_CACHE.md`
  - Verify: Abschnitt Rollout nennt Reihenfolge und `--force`-Verbot
- [ ] **T6 (P2, human: ~1h / CC: ~15min)** — Lokale Prüfung über alle 3 Repos
  - Surfaced by: Test review, Test Plan
  - Files: —
  - Verify: Test Plan Artifact (Critical Paths)

## Unresolved decisions
Keine.

## Nachtrag 07.12.2026: Themen-Auswahl statt Regel

Die automatische Regel (Adresse plus zwei von Öffnungszeiten, Eintritt, Anfahrt) entfällt. Entscheidungen:

- Die Leiste hat zwei oder drei Felder. Die Redaktion wählt sie je Attraktion im neuen Tab „Fakten“ über drei Dropdowns, von denen mindestens zwei gewählt sein müssen; die Reihenfolge der Dropdowns ist die Reihenfolge der Felder, leere Dropdowns werden übersprungen. Jedes Thema nur einmal.
- Themen (`App\Enums\FactsTopic`): Adresse, Öffnungszeiten, Eintritt, Anfahrt (Linien, Haltestelle, Parken), Kontakt (Webseite, E-Mail), Bewertung, Barrierefreiheit (bis zu drei Merkmale, Rest als „+ N weitere“).
- Gespeichert in `facts_topics` (JSON, gilt für DE und EN). Ohne Auswahl keine Leiste; es gibt keine Vorbelegung.
- Unter den Dropdowns zeigen DE- und EN-Vorschau die Leiste mit den gespeicherten Daten und der aktuellen Auswahl.
- Speichern wird verhindert, wenn ein gewähltes Thema in DE oder EN keine Daten hat, auch wenn die Daten in einem anderen Tab geleert werden. Die Meldung nennt Thema und Sprache.
- Die Fußzeile „Mehr Infos – Offizielle Webseite“ bleibt.
- Das Plugin bleibt unverändert bis auf CSS für die neuen Zellen (`.am-facts-contact`, `.am-facts-rating`, `.am-facts-check`); die CSS-Kopie der Admin-Vorschau ist angeglichen.

## Nachtrag 07.12.2026: Vorbelegung bestehender Attraktionen

Einmaliger Befehl `attractions:prefill-facts-topics [--dry-run]` für Attraktionen ohne Auswahl. Wertigkeit (`FactsTopic::byPriority()`): Eintritt, Öffnungszeiten, Adresse, Anfahrt, Bewertung, Barrierefreiheit, Kontakt. Genommen werden die ersten drei Themen mit Daten in DE und EN, zwei, wenn nur zwei Daten haben, sonst keine. Vorhandene Auswahl bleibt. Neue Attraktionen werden von Hand gesetzt; der Befehl läuft nicht automatisch.

## Completion summary
- Step 0: Scope Challenge — scope accepted as-is
- Reality rows: 7/7 applicable rows emitted (`PLAN_REALITY: phase=eng rows=7/7 missing=none unverified=0 verdict=complete`), 0 unverified premises
- Architecture Review: 3 issues found
- Code Quality Review: 5 issues found
- Test Review: diagram produced, 23 gaps identified
- Performance Review: 2 issues found
- NOT in scope: written
- What already exists: written
- TODOS.md updates: 1 item proposed to user (skipped)
- Failure modes: 0 critical gaps flagged
- Unresolved decisions: 0 in this review
- Outside voice: Claude subagent (native fallback, Codex not installed), completed, 10 findings
- Parallelization: 2 lanes, 2 parallel / 2 sequential
- Lake Score: 8/12 = Antworten mit der höchstbewerteten Option / bewertete Antworten (Other-Antworten nicht gezählt)

## GSTACK REVIEW REPORT

| Review | Trigger | Why | Runs | Status | Findings |
|--------|---------|-----|------|--------|----------|
| CEO Review | `/plan-ceo-review` | Scope & strategy | 0 | — | — |
| Outside Review | Claude subagent (native fallback, auto) | Independent 2nd opinion | 1 | unavailable (outside), native completed | 10 findings, alle entschieden (D12–D17) oder übernommen |
| Eng Review | `/plan-eng-review` | Architecture & tests (required) | 1 | ISSUES OPEN | 33 issues, 0 critical gaps |
| Design Review | `/plan-design-review` | UI/UX gaps | 0 | — | — |
| DX Review | `/plan-devex-review` | Developer experience gaps | 0 | — | — |

- **OUTSIDE COVERAGE:** Codex nicht installiert, externe Abdeckung fehlt; native Claude-Plan-Subagent (phase plan-review) abgeschlossen mit 10 Befunden.
- **VERDICT:** Kein Review CLEAR. Alle Befunde sind entschieden und als Aufgaben T1–T6 erfasst; eng review required (Status ISSUES OPEN = erfasste Arbeit, keine offenen Fragen).

NO UNRESOLVED DECISIONS
