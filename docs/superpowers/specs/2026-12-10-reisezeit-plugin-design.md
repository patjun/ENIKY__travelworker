# Reisezeit-Seiten, Teil B: WordPress

Stand: 10.12.2026, Entwurf vor Plan-Review. Teil A (Travelworker) ist umgesetzt, siehe [Spec Teil A](2026-12-09-reisezeit-design.md). Datenvertrag, Perioden und Plausibilität stehen dort.

## Absicht

Pro Ort fünf Seiten auf vonortzuort.reisen: Übersicht „Beste Reisezeit“ und je eine Seite für Frühling, Sommer, Herbst und Winter. Texte schreibt die Redaktion in WordPress, alle Zahlen kommen aus dem Push von Travelworker. Dasselbe gleichzeitig auf fromplacetoplace.travel (Englisch, D30): Travelworker pusht an beide Sites, Slugs und Texte je Sprache; die englischen Redaktionstexte schreibt die Redaktion.

## Entscheidungen von Patrick (10.12.2026)

- **Aufteilung auf zwei Plugins (D21):**
  - **Attraction Manager** (Repo `ENIKY__travelworker_wp_plugin`) empfängt und speichert die Daten. Er ist schon das Gegenstück zu Travelworker: REST-Namespace `attraction-manager/v1`, Rolle `attraction_api`, eigene Tabellen.
  - **eniky-travel** (Repo `eniky/ENIKY__vonortzuort.reisen_plugin_eniky-travel`) stellt dar: Seitentyp, URLs, Redaktionsfelder, Template, Blöcke, Anbieter, SEO. Es registriert schon die Seitentypen `overview`, `airport` und `cat_intro` und enthält Autorenbox, „Kurz gesagt“ und die SEO-Ergänzungen.
- **Anzeige (D20):** Hauptwerte sind die letzten 5 Jahre (`recent`), 1991–2020 steht als „langjähriges Mittel“ daneben.
- **Kein ACF** (Memory): Redaktionsfelder als registrierte Post-Meta mit eigenen Meta-Boxen.
- Live-Update der Plugins macht Patrick selbst.

## Bestand (geprüft 10.12.2026)

| Thema | Befund |
| --- | --- |
| WordPress | 7.1.5, Multisite mit Subdomains/Domain-Mapping: Blog 1 `vonortzuort.test` (`wp_`), Blog 2 `fromplacetoplace.test` (`wp_2_`), PHP 8.3 |
| Theme | klassisch, Genesis 3.6.2 + Child Essence Pro 1.2.9; `single.php` ruft `genesis()`; eigene `single-overview.php` und `single-airport.php` im Child-Theme |
| URLs | Permalink-Struktur `/%category%/%postname%/`, Kategorie-Basis leer. **Permalink Manager Pro 2.5.4** verwaltet alle URIs (1 408 Einträge), Permastruktur `overview: %category%/%overview%`. Soll von den Seiten entfernt werden (Entscheidung Patrick, 11.12.2026), wird hier nicht eingeplant |
| Testorte | `griechenland/korfu` (term 25), `portugal/lissabon` (212), `portugal/porto` (621), `spanien/asturien` (644) |
| Kollisionen | keine Beiträge, Seiten oder Rewrite-Regeln mit `reisezeit`; nur zwei Lottie-Anhänge `beste-reisezeit-sun` |
| SEO | Yoast 28.1, XML-Sitemap an, Yoast-Breadcrumbs aus, **Genesis-Breadcrumbs** an; MultilingualPress netzwerkweit aktiv (hreflang) |
| Cache | WP Rocket 3.23, Seiten-Cache an, CSS/JS minifiziert |
| Attraction Manager | 1.7.0, kein Autoloader (feste `require_once`-Liste), Versionsprüfung bei jedem Laden (`check_version` legt Tabellen und Rollen neu an), Tabellen per `dbDelta`, Capability `manage_attractions` für Rolle `attraction_api` und Administrator, Tests mit PHPUnit 9.6 ohne echtes WordPress (Stubs, SQLite statt `$wpdb`), PHP-Ziel 7.4, Plugin Check in CI |
| eniky-travel | kein Test-Setup, Dateien per `include` in `eniky-travel.php`, Text Domain `eniky-travel` |
| Benutzer | Rolle `attraction_api` auf beiden Blogs vorhanden, Benutzer `travelworker` lokal **nicht** angelegt |

## B1 Attraction Manager: Datenempfang

**Tabellen** (je Site über `$wpdb->prefix`, angelegt mit `dbDelta` beim Versionssprung):

| Tabelle | Inhalt |
| --- | --- |
| `{prefix}eniky_places` | `place_key` (unique), `name_de`, `name_en`, `timezone`, `wp_category_slug`, `land_lat`, `land_lon`, `sea_lat`, `sea_lon`, `providers` (JSON), `climate_status`, `climate_source`, `climate_attribution`, `rain_day_threshold_mm`, `computed_at`, `received_at`, `changed_at` (nur bei geändertem `payload_hash`, D42), `payload_hash` |
| `{prefix}eniky_climate` | `place_key`, `period` (`1991-2020`/`recent`), `month`, `year_from`, `year_to`, `temp_max`, `temp_min`, `precip_mm`, `rain_days`, `sea_temp`, `sunshine_h`; unique (`place_key`, `period`, `month`) |
| `{prefix}eniky_months` | `place_key`, `month`, `rating_weather`, `rating_swim`, `crowds`; unique (`place_key`, `month`) |
| `{prefix}eniky_events` | `place_key`, `date_start`, `date_end`, `title_de`, `title_en`, `month` |

**REST:** `POST attraction-manager/v1/places/{key}` und `GET attraction-manager/v1/places/{key}` (zum Prüfen). Berechtigung `manage_attractions` wie bei den Attraktionen, keine neue Capability und keine Rollen-Änderung (D43). Versionssprung auf 1.8.0 für die neuen Tabellen.

**Prüfung des JSON:** `schema_version` muss 1 sein, sonst `400`. `{key}` in der URL muss `place.key` entsprechen. Pflichtfelder und Wertebereiche (Monat 1–12, Ampel `green/yellow/red`, Andrang `ruhig/mittel/voll`, Zahlen oder `null`). Fehler → `400` mit Feldname, nichts wird gespeichert.

**Speichern:** Ort, Monate und Events werden bei jedem Push vollständig ersetzt. Der Block `climate` ersetzt die Klimawerte nur, wenn er im JSON steht; fehlt er, bleiben die gespeicherten Werte (R11 aus Teil A). Travelworker schickt `climate` nur bei `ok` oder `released`; einen `review`-Status kann das Plugin deshalb nie bekommen. Alle Schreibvorgänge eines Pushs laufen in einer Transaktion; bei jedem DB-Fehler `ROLLBACK` und `500`, die alten Werte bleiben (D31).

**Lesen für die Darstellung:** öffentliche Funktion `am_get_travel_place( string $key ): ?array` mit einem fest definierten Array (Ort, Perioden je Monat, Monate, Events, Anbieter, `computed_at`, `received_at`). eniky-travel ruft nur diese Funktion auf, nie die Tabellen direkt, und prüft vorher `function_exists`.

**Nach dem Speichern:** Action `am_travel_place_saved( $key )`, erst nach `COMMIT`. eniky-travel hängt sich daran und leert den Cache der betroffenen Seiten. So kennt der Attraction Manager keine Seitentypen.

**Tests:** wie im Plugin üblich mit Stubs und SQLite; der SQLite-Stub wird für D31 erweitert (Fehler als `false` statt Exception wie `$wpdb`, `START TRANSACTION` → `BEGIN`, Tabellen der Orte), damit der Rollback-Test wirklich läuft: Validierung (Version, Key, Wertebereiche), Ersetzen von Monaten und Events, `climate` fehlt → alte Werte bleiben, Berechtigung, Action wird ausgelöst, Lesefunktion.

## B2 eniky-travel: Seitentyp und URLs

**Seitentyp `reisezeit`:** `public`, `show_in_rest`, Kategorien, Unterstützung für Titel, Editor, Beitragsbild, Autor, Revisionen, Auszug. Meta `et_place_key` und `et_season` (`overview`, `spring`, `summer`, `autumn`, `winter`). Je Ort und Saison höchstens eine veröffentlichte Seite pro Site: eine zweite bleibt beim Veröffentlichen Entwurf, mit Hinweis im Editor (D37).

**URLs:** `/{kategoriepfad}/reisezeit/` (Übersicht) und `/{kategoriepfad}/reisezeit/{saison}/` mit `fruehling`, `sommer`, `herbst`, `winter`. Der Kategoriepfad ist die Elternkette der Ortskategorie in WordPress, z. B. `/griechenland/korfu/reisezeit/herbst/`. Welche Kategorie das ist, bestimmt der Ort: Travelworker schickt in `place.wp_category_slug` den Slug der Ortskategorie (`korfu`), eniky-travel setzt diese Kategorie beim Speichern der Seite automatisch (R9, D25) und zieht sie bei jedem Push (`am_travel_place_saved`) an allen Seiten des Orts nach; Änderungen ins Log und als Hinweis in der Seitenliste, alte URLs ohne automatische Weiterleitung (D36).

**Umsetzung (R1 entschieden):** ohne Permalink Manager Pro, nur mit WordPress-Bordmitteln. Sprache der Slugs und des Segments (`reisezeit`/EN) kommt aus `get_current_blog_id()`, nicht aus dem Locale, damit Links nach `switch_to_blog()` (MultilingualPress) stimmen; Test mit gewechseltem Blog.
- eigene Rewrite-Regeln (`add_rewrite_rule`, oben eingereiht) für `(.+?)/reisezeit/?$` und `(.+?)/reisezeit/(fruehling|sommer|herbst|winter)/?$` mit den Query-Variablen `et_rz_path` und `et_rz_season`
- Auflösung in `request` bzw. `pre_get_posts`: Kategoriepfad → Term (`get_category_by_path`) → veröffentlichte `reisezeit`-Seite mit dieser Kategorie und `et_season`; kein Aufruf des AM, funktioniert auch ohne ihn (D35); nichts gefunden → 404
- `post_type_link` baut den Permalink aus der Ortskategorie und der Saison; fehlt der Slug oder die Kategorie, bleibt die Standard-URL und die Meta-Box warnt; `rewrite => false` am Seitentyp
- Flush nur bei Aktivierung und Versionswechsel, nicht bei jedem Laden
- Solange Permalink Manager Pro noch aktiv ist: Seitentyp dort ausschließen (Filter `permalink_manager_disabled_post_types`, siehe `permalink-manager-helper-functions.php:299`), damit er keine eigenen URIs anlegt; die Regeln funktionieren mit und ohne Plugin. Test lokal in beiden Zuständen.

**Kategorie-Archive (D29):** `pre_get_posts` nimmt `reisezeit` nur in die Hauptabfrage von Kategorie-Archiven auf (`is_main_query() && is_category() && ! is_feed()`), damit die Seiten unter `/griechenland/korfu/` erscheinen; Feeds, Widgets und Nebenabfragen bleiben unverändert.

## B3 eniky-travel: Redaktionsfelder

Registrierte Post-Meta (`register_post_meta`, `auth_callback` mit `edit_post`) und eine Meta-Box „Reisezeit“ am Seitentyp:

- Ort (`et_place_key`, Auswahl aus den gepushten Orten über `am_get_travel_places()`) und Saison
- Urteil (1–2 Sätze, Textfeld); die Einleitung ist der normale Editor-Inhalt
- Pro Monat der Saison (Übersicht: alle 12): Kommentar, eigene Erfahrung, Reisedatum. Gespeichert als ein Meta-Array `et_months`; Kommentar und Erfahrung als einfache Textfelder mit erlaubtem Basis-HTML (`wp_kses_post`), kein `wp_editor` je Monat
- FAQ als Liste (Frage, Antwort) mit „Zeile hinzufügen/entfernen“ in schlankem JS
- Besuche der Autoren (Monat/Jahr) für die Autorbox
- Kampagnen-ID überschreiben (leer = aus dem Slug)

Keine Zahlen in diesen Feldern.

## B4 eniky-travel: Template und Blöcke

**Template:** kein neues Theme-Template. eniky-travel hängt sich bei `is_singular( 'reisezeit' )` in die Genesis-Hooks ein (wie „Kurz gesagt“ und die Autorenbox) und gibt die Bausteine in fester Reihenfolge aus: Urteil, Einleitung (Editor), Klimatabelle, Monatsampel, Monatsabschnitte mit Kommentar/Erfahrung, Events, Touren, Hotel-Link, FAQ, Methodik und Quelle, Navigation.

**Saison → Monate:** Frühling 3–5, Sommer 6–8, Herbst 9–11, Winter 12, 1, 2 (meteorologisch, wie in Teil A).

**Bausteine** (alle als Server-HTML im Quelltext, außer GetYourGuide):

| Baustein | Inhalt |
| --- | --- |
| Klimatabelle | Monate der Saison bzw. alle 12; Tag, Nacht, Wasser, Niederschlag, Regentage aus `recent`; darunter bzw. als Zusatz das langjährige Mittel 1991–2020 (D20) |
| Monatsampel | Wetter, Baden, Andrang je Monat |
| Events | Events der Monate mit Datum |
| Methodik und Quelle | Zeitspanne `recent` je Monat der Saison (R4 aus Teil A, z. B. „Sep–Nov: 2022–2026“), Vergleichszeitraum 1991–2020, Regentag ab 1,0 mm, Quelle und Copernicus-Attribution (CC-BY-Pflicht), „Zuletzt aktualisiert“ aus `computed_at` |
| Touren | Platzhalter: gibt gepushtes Tour-HTML aus Travelworker aus, sobald Teil C es liefert; bis dahin kein Baustein (D40) |
| Hotel-Link Stay22 | Allez-Link mit Koordinate und Reisemonat |
| Navigation | Übersicht und die anderen Jahreszeiten desselben Orts |

**Gutenberg-Blöcke:** keine (D38). Die Bausteine werden nur auf den Reisezeit-Seiten über die Render-Funktionen ausgegeben.

**CSS:** eigene kleine Datei in eniky-travel, nur auf Seiten mit den Bausteinen geladen; Klassenpräfix `et-rz-`.

## B5 eniky-travel: Anbieter

- **Kampagnen-ID (D41):** Ort-Key + Saison-Slug der Sprache ohne Bindestriche (`korfuherbst`, Übersicht `korfureisezeit`, EN `korfuautumn`), außer die Redaktion überschreibt sie. An jeden Affiliate-Link; Teil C nutzt dieselbe Funktion.
- **Stay22:** Link-Builder ohne API, `https://www.stay22.com/allez/roam?aid=…&lat=…&lng=…&checkin=…&checkout=…&campaign=…`. Vorbelegung: Saisonseite → erster Monat der Saison im nächsten Jahr, in dem er noch bevorsteht; Übersicht ohne Datum. Direct Travel API nur vorbereiten (Schalter).
- **Viator und GetYourGuide:** nicht in Teil B (D40). Travelworker wählt die Touren je Seite mit Ersatztouren, erzeugt das HTML und pusht es (Teil C, eigene Spec).
- **Fehler:** Block zeigt nichts und schreibt ins Log. Die Seite bleibt intakt.
- **Werbehinweis** über jedem Block mit Affiliate-Links: „Werbung: Bei Buchung über diesen Link erhalten wir eine Provision. Für dich ändert sich der Preis nicht.“
- **Zugangsdaten (D28, D40):** Konstante `ENIKY_STAY22_AID` in `wp-config.php`; fehlt sie, bleibt der Hotel-Link aus.

## B6 eniky-travel: SEO

- **JSON-LD (D27):** im Yoast-Graphen: `wpseo_schema_article_type` → `Article` für `reisezeit`, `wpseo_schema_article` setzt `dateModified` = später von Beitragsänderung und `changed_at` (D42), Sitemap-`lastmod` über `wpseo_sitemap_entry` gleich; eigenes `FAQPage`-Teil über `wpseo_schema_graph_pieces` aus den FAQ-Feldern. Yoast setzt für neue Seitentypen den Schema-Typ `None` (`class-wpseo-option-titles.php:318`, live auch für `overview` und `airport`), gibt für `reisezeit` also kein `Article` aus; siehe R3.
- **Sitemap:** Seitentyp öffentlich, in der Yoast-Sitemap, `noindex` aus.
- **Breadcrumbs:** Genesis gibt eigene Seitentypen über `get_cpt_crumb()` als „Typ › Titel“ aus (`class-genesis-breadcrumb.php:470`); eniky-travel ersetzt das über den Filter `genesis_cpt_crumb` durch Start › Griechenland › Korfu › Reisezeit › Herbst (Kategoriekette der Ortskategorie). Test und Abnahmepunkt.
- **hreflang (D30):** über MultilingualPress; Seitentyp dort freischalten, DE- und EN-Seite je Ort und Saison verknüpfen.
- **Cache:** Bei `am_travel_place_saved` alle `reisezeit`-Seiten mit diesem `et_place_key` per `clean_post_cache` und `rocket_clean_post` leeren und deren `post_modified` nicht ändern (das Datum steuert `dateModified` und Sitemap-`lastmod` über `changed_at`, D42).

## Einrichtung

- Lokal auf Blog 1 und Blog 2: Benutzer `travelworker` mit Rolle `attraction_api` und Anwendungspasswort; Zugangsdaten in Travelworkers `.env` (`WORDPRESS_DE_*`, `WORDPRESS_EN_*`) prüfen. Live gibt es den Benutzer schon (Memory); Rollen gelten je Site, daher prüft Patrick live, dass `travelworker` auch auf Blog 2 die Rolle `attraction_api` hat.
- Seiten für Korfu anlegen (5 Stück auf Blog 1, 5 auf Blog 2), Ort `korfu`; Kategorie setzt das Plugin. Lokal auch Blog 2 mit Benutzer `travelworker` und `WORDPRESS_EN_*` in Travelworkers `.env`.

## Reihenfolge

0. Travelworker-Nachtrag (D25, D30): `wp_category_slug` mit Formatprüfung, neues Feld `wp_category_slug_en`, Push an `de` und `en`, `pushed_at`/`push_hash` je Sprache; Korfu-Slugs eintragen
1. B1 Attraction Manager (Empfang), lokal erster echter Push Korfu aus Travelworker an beide Sites
2. B2 Seitentyp und URLs, Korfu-Übersicht und Herbstseite erreichbar
3. B3, B4, B6: Redaktionsfelder, Template, Bausteine, SEO
4. B5: Stay22
4a. Teil C Touren (eigene Spec und Review direkt nach diesem Review, D46): Travelworker wählt Touren je Seite mit Ersatztouren, erzeugt HTML, pusht; Ausgabe im reservierten Platz
5. Weitere Orte (Lissabon, Porto, Asturien)

Release: Teil B und Teil C gemeinsam (D46). Attraction Manager vor eniky-travel; beide vor dem ersten Live-Abruf in Travelworker (siehe DEPLOYMENT.md, Release-Reihenfolge).

## Abnahme

- Korfu-Übersicht und Herbstseite lokal unter `/griechenland/korfu/reisezeit/` und `/griechenland/korfu/reisezeit/herbst/` erreichbar (EN entsprechend auf fromplacetoplace.test), ohne 404. Die Reisezeit-URLs funktionieren mit aktivem und mit deaktiviertem Permalink Manager Pro.
- Regression (D33): URL-Skript je Site (50 Beiträge, 20 Kategorien, alle `overview`), Status und Canonical vorher/nachher bei unverändertem PMP-Zustand, null Abweichungen; AM-Suite und Capability-Test grün; Feeds ohne `reisezeit`; Travelworker-Push-Tests grün.
- Klimatabelle entspricht dem Push, nach neuem Push sofort aktuell (WP-Rocket-Cache geleert).
- Klimatabelle, Ampel und Events als HTML im Quelltext.
- Breadcrumb Start › Griechenland › Korfu › Reisezeit › Herbst (DE) bzw. die EN-Kette.
- Viator/GetYourGuide aus → Seite intakt.
- Alle Affiliate-Links mit der richtigen Kampagnen-ID.
- Lighthouse Mobile: Performance und SEO nicht schlechter als eine normale Ortsseite.

## Offene Fragen für das Plan-Review

- **R1 URLs:** entschieden: eigene Rewrite-Regeln, kein Permalink Manager Pro (wird von den Seiten entfernt), siehe B2.
- **R2 Zugriff eniky-travel → Daten:** entschieden (D26): Lesefunktionen `am_get_travel_place()`/`am_get_travel_places()`, keine Post-Meta-Kopie.
- **R3 JSON-LD:** entschieden (D27): Yoast-Graph erweitern.
- **R4 Zugangsdaten der Anbieter:** entschieden (D28): Konstanten in `wp-config.php`. Offen bis B5: Welche Zugänge gibt es schon (Viator-Key, GetYourGuide-Token und Partner-ID, Stay22-AID)?
- **R5 Daten-Cache:** entschieden (D34): keine Transients für Datenbausteine, WP Rocket wird beim Push geleert (Viator entfällt, D40).
- **R6 Kategorie-Archive:** entschieden (D29): nur Hauptabfrage der Kategorie-Archive, ohne Feeds.
- **R7 Tests in eniky-travel:** entschieden (D32): PHPUnit mit Stubs wie im Attraction Manager, Integration per `/qa`.
- **R8 Englische Seite:** entschieden (D30): gleich mitbauen (Push an `de` und `en`, `wp_category_slug_en`, Slugs je Sprache, hreflang über MultilingualPress).

## Plan-Review Teil B (gstack /plan-eng-review, 11.12.2026)

Ziel: diese Spec. Report-Datei: diese Spec.

### Scope-Eintrag

feature answers: D22 „Mitbauen, zuletzt“ (Patrick 11.12.2026); structure: A „Original arrangement“ D23 (Patrick 11.12.2026); accepted scope: B1–B6 wie oben, ohne Gutenberg-Blöcke (D22 durch D38 „Cut“ ersetzt); Dateiaufteilung: AM mit eigener `class-travel-place-store.php` und `class-travel-rest.php` plus Lesefunktion, eniky-travel mit Ordner `inc/reisezeit/` und je einer Datei pro Thema und Anbieter; pending remedies: R2–R9.

Korrekturen ohne Verhaltensänderung (Scope Challenge A): Filtername `permalink_manager_disabled_post_types` statt `…_excluded_post_types` (B2); Yoast gibt für `reisezeit` standardmäßig kein `Article` aus (B6). Beide Plugin-Repos stehen lokal auf dem schon gemergten `feature/facts-bar`; neue Arbeit auf neuen Branches ab `main`.

Scope Challenge: scope accepted as-is; später durch D38 (Blöcke gestrichen) reduziert, daher Modus: scope reduced per recommendation der Outside Voice.

## Decision ledger

### R9: Quelle des URL-Pfads
Finding: 3, INFORMATIONAL, confidence 8/10, Spec Zeile 60 („Der Kategoriepfad kommt aus der Hauptkategorie des Beitrags“) und Zeile 64, Reviewer Claude
Plan baseline: Pfad aus der „Hauptkategorie“ der Seite (Original-Vorschlag, nicht freigegeben)
Runtime evidence: WordPress kennt keine Hauptkategorie; `overview` hat `taxonomies => category` ohne Hauptkategorie (`cpt-overview.php`). Länder und Orte sind die normalen Beitragskategorien (Patrick, Antwort auf D24), z. B. Korfu (Term 25) unter Griechenland. Travelworker schickt `place.wp_category_slug` (`PlacePayloadBuilder.php:38`), Feld ist ein freier Text „WordPress-Kategorie (Slug)“ ohne Formatprüfung (`PlaceResource.php:90`), für Korfu leer.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R9 Wer legt die Kategorie fest | „Hauptkategorie“, unklar, pending | der Ort: `wp_category_slug` = Slug der Ortskategorie (z. B. `korfu`); eniky-travel setzt diese Kategorie beim Speichern der Seite automatisch | die Redaktion: hakt die Ortskategorie an der Seite an; Meta-Box verlangt genau eine |
| Pfad in der URL | pending | Elternkette der Kategorie in WordPress (`griechenland/korfu`), folgt Umbenennungen automatisch | Elternkette der Kategorie in WordPress |
| Routing | pending | Pfad → Kategorie (`get_category_by_path`) → Ort mit diesem Slug → Seite mit `et_place_key` + `et_season` | Pfad → Kategorie → Seite mit Kategorie + `et_place_key` + `et_season` |
| Fehlerfall | pending | Slug leer oder Kategorie fehlt: Meta-Box warnt, Seite nur mit Standard-URL | keine oder mehrere Ortskategorien: Meta-Box warnt, Seite nur mit Standard-URL |
| R2–R8 | pending | pending | pending |
Question D25:
D25 — Wer legt die Ortskategorie (z. B. Korfu) an der Reisezeit-Seite fest?

Projekt: eniky-travel B2, Spec Zeile 60/64; Travelworker `PlaceResource.php:90`.

ELI10: Die Reisezeit-Seiten bekommen die normale Beitragskategorie des Orts, z. B. Korfu unter Griechenland. Die URL `/griechenland/korfu/reisezeit/herbst/` entsteht in beiden Varianten aus der Kategorie und ihrer Elternkette in WordPress. Offen ist nur, wer die Kategorie an der Seite setzt: (A) Der Ort in Travelworker nennt seine Kategorie (Feld „WordPress-Kategorie (Slug)“, für Korfu `korfu`), und das Plugin setzt sie an der Seite automatisch. (B) Die Redaktion hakt sie an jeder Seite selbst an.

Stakes: Seiten mit falscher oder doppelter Kategorie bekommen eine falsche URL; Ort und Kategorie können auseinanderlaufen.

Recommendation: A, weil Ort und Kategorie dann nicht auseinanderlaufen können und die Redaktion nur den Ort auswählt.

Pros / cons:
✅ A: eine Quelle, fünf Seiten pro Ort automatisch richtig
❌ A: Slug muss in Travelworker gepflegt werden (einmal pro Ort)
✅ B: alles in WordPress
❌ B: an jeder Seite von Hand; Ort Korfu mit Kategorie Lissabon möglich

Net: A ist robuster, B kommt ohne Travelworker aus.
Header: Kategorie
Options:
A) Ort setzt Kategorie (recommended)
In Travelworker steht beim Ort der Slug seiner Kategorie (`korfu`, Formatprüfung `a-z0-9-`). eniky-travel setzt diese Kategorie beim Speichern der Seite und baut die URL aus ihrer Elternkette. Fehlt der Slug oder die Kategorie, warnt die Meta-Box, und die Seite hat nur die Standard-URL. Aufwand CC ca. 10 min (Travelworker + Plugin), Risiko gering.
B) Redaktion setzt Kategorie
Die Redaktion hakt die Ortskategorie an der Seite an; die Meta-Box verlangt genau eine und prüft sie gegen nichts. URL aus der Elternkette. Keine Änderung in Travelworker. Aufwand CC ca. 10 min, Risiko: Ort und Kategorie können auseinanderlaufen.

State: approved
Actual answer: A) Ort setzt Kategorie (recommended), D25, Patrick 11.12.2026
Accepted scope: Travelworker: `wp_category_slug` = Slug der Ortskategorie mit Formatprüfung `a-z0-9-` und Hilfetext (Teil-A-Nachtrag, mit Test). eniky-travel: setzt beim Speichern der Seite die Kategorie des Orts automatisch, URL aus deren Elternkette in WordPress; Routing Pfad → Kategorie → Ort mit diesem Slug → Seite mit `et_place_key` + `et_season`; fehlt Slug oder Kategorie, warnt die Meta-Box und die Seite hat nur die Standard-URL. Tests für URL-Bildung, Routing und Fehlerfall. Spec B2 angepasst.
History: D24 (Pfad vom Ort als voller Pfad vs. Pfad von der Kategorie) gestellt; Antworten von Patrick: Rückfrage „Ortskategorie = category der posts?“ und „Die Länder und Orte sind die normalen Post Kategorien.“ Keine Option gewählt. Neu gefasst als D25: Pfad kommt in beiden Varianten aus der WordPress-Elternkette; offen bleibt nur, wer die Kategorie setzt.

### R2: Zugriff eniky-travel → Daten
Finding: Architektur 1, INFORMATIONAL, confidence 8/10, Spec Zeile 50 („eniky-travel ruft nur diese Funktion auf, nie die Tabellen direkt“) und offene Frage R2, Reviewer Claude
Plan baseline: Lesefunktion `am_get_travel_place()` mit `function_exists`-Prüfung oder Daten zusätzlich als Post-Meta (Original-Vorschlag, beide offen)
Runtime evidence: AM hat schon öffentliche Template-Funktionen für eniky-travel (`template-functions.php`; eniky-travel ruft für die Faktenleiste AM-Code auf, Commit `3dc59e8`). Post-Meta-Kopie gibt es nirgends.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R2 Datenzugriff | offen, pending | Funktion `am_get_travel_place()` / `am_get_travel_places()`; AM besitzt die Daten allein; eniky-travel prüft `function_exists` und zeigt ohne AM nichts | AM schreibt bei jedem Push die Daten als Post-Meta an alle Seiten des Orts; eniky-travel liest nur Post-Meta |
| Cache-Leerung | Action `am_travel_place_saved` | bleibt | bleibt |
| R3–R8 | pending | pending | pending |
Question D26:
D26 — Wie liest eniky-travel die Klimadaten?

Projekt: Attraction Manager B1 / eniky-travel B4, Spec Zeile 50.

ELI10: Die Zahlen liegen in den Tabellen des Attraction Managers. eniky-travel braucht sie für die Seiten. (A) Der Attraction Manager bietet eine Lesefunktion an, eniky-travel ruft sie auf; die Daten liegen nur an einer Stelle. (B) Der Attraction Manager kopiert die Daten bei jedem Push zusätzlich an die Seiten (Post-Meta); dann gibt es zwei Kopien, die gleich bleiben müssen.

Stakes: Veraltete oder widersprüchliche Zahlen auf Seiten, wenn eine Kopie nicht nachgezogen wird.

Recommendation: A, weil die Daten einen einzigen Besitzer haben und der Attraction Manager keine Seitentypen kennen muss.

Pros / cons:
✅ A: eine Quelle, kleine Schnittstelle, Muster wie bei der Faktenleiste
❌ A: eniky-travel hängt vom Attraction Manager ab (ohne ihn: keine Zahlen)
✅ B: eniky-travel läuft auch ohne Attraction Manager
❌ B: zwei Kopien, AM muss Seiten kennen, neue Seite hat bis zum nächsten Push keine Daten

Net: A ist einfacher und sicherer.
Header: Datenzugriff
Options:
A) Lesefunktion (recommended)
`am_get_travel_place( $key )` und `am_get_travel_places()` liefern ein festes Array; eniky-travel prüft `function_exists`, ohne AM erscheinen die Datenbausteine nicht, die Seite bleibt intakt. Tests: Lesefunktion im AM, Fallback ohne AM in eniky-travel. Aufwand CC ca. 5 min, Risiko gering.
B) Kopie als Post-Meta
AM schreibt bei jedem Push die Daten an alle `reisezeit`-Seiten mit diesem Ort; eniky-travel liest Post-Meta. Neue Seiten brauchen einen Nachtrag beim Speichern. Aufwand CC ca. 20 min, Risiko: zwei Kopien laufen auseinander.

State: approved
Actual answer: A) Lesefunktion (recommended), D26, Patrick 11.12.2026
Accepted scope: AM bietet `am_get_travel_place( $key )` und `am_get_travel_places()` mit festem Array an und besitzt die Daten allein; eniky-travel prüft `function_exists`, ohne AM erscheinen die Datenbausteine nicht und die Seite bleibt intakt. Tests: Lesefunktion im AM, Fallback ohne AM in eniky-travel. Keine Post-Meta-Kopie. Spec offene Frage R2 erledigt.
History: –

### R3: JSON-LD
Finding: Architektur 2, INFORMATIONAL, confidence 9/10, Spec Zeile 119 (B6 JSON-LD) und offene Frage R3, Reviewer Claude
Plan baseline: eigener `<script>` neben Yoast oder Yoast-Graph erweitern (Original-Vorschlag, offen; Annahme „doppeltes Article“ ist falsch, siehe Korrekturen)
Runtime evidence: Yoast 28.1 gibt für neue Seitentypen kein `Article` aus (Standard `None`, `class-wpseo-option-titles.php:318`). Der Filter `wpseo_schema_article_type` läuft auch bei `None` (`meta-tags-context.php:589`) und kann für `reisezeit` `Article` liefern; `wpseo_schema_graph_pieces` (`schema-generator.php:322`) nimmt eigene Graph-Teile auf. eniky-travel hat schon SEO-Ergänzungen (`seo-published-date.php`).
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R3 JSON-LD | offen, pending | im Yoast-Graphen: `wpseo_schema_article_type` → `Article` für `reisezeit`; `dateModified` über `wpseo_schema_article`; eigenes `FAQPage`-Teil über `wpseo_schema_graph_pieces`, verknüpft mit `@id` der Seite | eigener `<script type="application/ld+json">` mit `Article` und `FAQPage` neben dem Yoast-Graphen |
| R4–R8 | pending | pending | pending |
Question D27:
D27 — Wie geben die Reisezeit-Seiten ihr JSON-LD aus?

Projekt: eniky-travel B6, Spec Zeile 119.

ELI10: Suchmaschinen lesen auf jeder Seite einen Datenblock (JSON-LD) mit Artikel, Autor, Datum und FAQ. Yoast schreibt so einen Block schon, für neue Seitentypen aber ohne „Article“. (A) Wir hängen unsere Angaben in den Yoast-Block ein: ein Block, alles verknüpft. (B) Wir schreiben einen zweiten, eigenen Block daneben.

Stakes: Zwei unverknüpfte Blöcke können sich widersprechen (zwei Autoren- oder Datumsangaben); Google wertet dann unsicher aus.

Recommendation: A, weil es einen einzigen, verknüpften Graphen gibt und Yoast-Updates Autor und Breadcrumb weiter pflegen.

Pros / cons:
✅ A: ein Graph, Autor/Website/Breadcrumb von Yoast, nur Ergänzungen von uns
❌ A: hängt an Yoast-Filtern (seit Jahren stabil)
✅ B: unabhängig von Yoast
❌ B: doppelte Angaben zu Seite und Autor, nicht verknüpft

Net: A ist sauberer. Hinweis: FAQ-Rich-Results zeigt Google seit 2023 fast nur noch für Behörden- und Gesundheitsseiten; das `FAQPage`-Teil bleibt gültig, bringt aber wahrscheinlich keine Sonderdarstellung.
Header: JSON-LD
Options:
A) Yoast-Graph erweitern (recommended)
`wpseo_schema_article_type` liefert `Article` für `reisezeit`, `wpseo_schema_article` setzt `dateModified` (später von Beitragsänderung und `received_at`), ein eigenes `FAQPage`-Teil über `wpseo_schema_graph_pieces` aus den FAQ-Feldern. Ohne Yoast: keine Ausgabe. Tests für Typ, Datum und FAQ-Teil. Aufwand CC ca. 15 min, Risiko gering.
B) Eigenes Script
Eigener `<script type="application/ld+json">` mit `Article` und `FAQPage`; Yoast bleibt unverändert. Tests für das Script. Aufwand CC ca. 15 min, Risiko: zweite, unverknüpfte Angaben zu Seite und Autor.

State: approved
Actual answer: A) Yoast-Graph erweitern (recommended), D27, Patrick 11.12.2026
Accepted scope: `wpseo_schema_article_type` liefert `Article` für `reisezeit`; `wpseo_schema_article` setzt `dateModified` (später von Beitragsänderung und `received_at`); eigenes `FAQPage`-Teil über `wpseo_schema_graph_pieces` aus den FAQ-Feldern, verknüpft mit der `@id` der Seite. Ohne Yoast keine Ausgabe. Tests für Typ, Datum und FAQ-Teil. Kein eigenes Script. Spec B6 und offene Frage R3 angepasst.
History: –

### R4: Zugangsdaten der Anbieter
Finding: Architektur 3, INFORMATIONAL, confidence 8/10, Spec Zeile 115 und offene Frage R4, Reviewer Claude
Plan baseline: Konstanten in `wp-config.php` oder Einstellungsseite (Original-Vorschlag, offen)
Runtime evidence: Grundregel aus dem Prompt: Zugangsdaten nur über Plugin-Einstellungen oder `wp-config.php`, nie im Code. eniky-travel hat keine Einstellungsseite. Multisite: Konstanten in `wp-config.php` gelten für beide Sites. Welche Zugänge es gibt (Viator-Key, GYG-Token und Partner-ID, Stay22-AID), ist unbekannt.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R4 Ablage | offen, pending | Konstanten `ENIKY_VIATOR_API_KEY`, `ENIKY_GYG_ACCESS_TOKEN`, `ENIKY_GYG_PARTNER_ID`, `ENIKY_STAY22_AID` in `wp-config.php`; fehlt eine, bleibt der Block aus | Einstellungsseite in eniky-travel (Netzwerk-Admin), Werte in `wp_sitemeta` |
| R5–R8 | pending | pending | pending |
Question D28:
D28 — Wo liegen die Zugangsdaten für Viator, GetYourGuide und Stay22?

Projekt: eniky-travel B5, Spec Zeile 115.

ELI10: Für die Touren und den Hotel-Link braucht das Plugin Schlüssel der Anbieter. (A) Du trägst sie einmal in die `wp-config.php` auf dem Server ein; sie landen nie in der Datenbank oder in Backups und Exporten. (B) Eine Einstellungsseite im WordPress-Admin; bequemer zu ändern, aber die Schlüssel liegen dann in der Datenbank.

Stakes: Ein API-Schlüssel in der Datenbank gelangt mit jedem DB-Export (Staging, Backup) weiter.

Recommendation: A, weil die Schlüssel so nie in Datenbank-Kopien landen und du `wp-config.php` beim Plugin-Update ohnehin selbst pflegst.

Pros / cons:
✅ A: keine Geheimnisse in der Datenbank, kein Admin-Code
❌ A: Änderung nur mit Serverzugang
✅ B: Änderung im Admin ohne Server
❌ B: Schlüssel in jedem DB-Export, zusätzlicher Code mit Rechteprüfung

Net: A ist sicherer und kleiner.
Header: Zugangsdaten
Options:
A) wp-config-Konstanten (recommended)
Konstanten `ENIKY_VIATOR_API_KEY`, `ENIKY_GYG_ACCESS_TOKEN`, `ENIKY_GYG_PARTNER_ID`, `ENIKY_STAY22_AID` in `wp-config.php` (lokal und live von dir eingetragen, nie im Repo). Fehlt eine Konstante, bleibt der jeweilige Block aus. Test: Block aus ohne Konstante. Aufwand CC ca. 5 min, Risiko gering.
B) Einstellungsseite
Netzwerk-Einstellungsseite in eniky-travel mit Feldern für die vier Werte, gespeichert in der Datenbank, nur für Super-Admins. Tests für Rechte und Speichern. Aufwand CC ca. 20 min, Risiko: Schlüssel in DB-Exporten.

State: approved
Actual answer: A) wp-config-Konstanten (recommended), D28, Patrick 11.12.2026
Accepted scope: Konstanten `ENIKY_VIATOR_API_KEY`, `ENIKY_GYG_ACCESS_TOKEN`, `ENIKY_GYG_PARTNER_ID`, `ENIKY_STAY22_AID` in `wp-config.php`, von Patrick lokal und live eingetragen, nie im Repo; fehlt eine, bleibt der jeweilige Block aus (Test). Keine Einstellungsseite. Spec B5 und offene Frage R4 angepasst. Durch D40 eingeschränkt: in WordPress nur noch `ENIKY_STAY22_AID`; Viator/GYG-Schlüssel gehören nach Teil C in Travelworkers `.env`.
History: D40 (Touren nach Teil C) hat die Viator- und GYG-Konstanten aus Teil B entfernt.

### R6: Reisezeit-Seiten in Kategorie-Archiven
Finding: Architektur 4, INFORMATIONAL, confidence 7/10, Spec Zeile 69 („per `pre_get_posts` den Typ `reisezeit` in Kategorie-Abfragen aufnehmen“) und offene Frage R6, Reviewer Claude
Plan baseline: Prompt: `reisezeit` in Kategorie-Abfragen aufnehmen (Original-Vorschlag, nicht freigegeben)
Runtime evidence: Die Seiten bekommen die Ortskategorie automatisch (D25). Ohne Einschränkung würde `pre_get_posts` auch Feeds, Widgets und Nebenabfragen ändern (WordPress-Verhalten); `overview` wird heute nicht in Archive aufgenommen (`cpt-overview.php`, kein `pre_get_posts`).
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R6 Archiv | Prompt: alle Kategorie-Abfragen, pending | `reisezeit` nur in der Hauptabfrage von Kategorie-Archiven (`is_main_query() && is_category() && ! is_feed()`), Seiten erscheinen dort zwischen den Beiträgen | keine Aufnahme in Archive; stattdessen Hinweis-Block „Beste Reisezeit“ mit Links zur Übersicht und den vier Jahreszeiten oben im Archiv der Ortskategorie |
| R5, R7, R8 | pending | pending | pending |
Question D29:
D29 — Wie erscheinen die Reisezeit-Seiten im Archiv der Ortskategorie (z. B. /griechenland/korfu/)?

Projekt: eniky-travel B2, Spec Zeile 69.

ELI10: Der Prompt wollte, dass die fünf Reisezeit-Seiten im Korfu-Archiv mit auftauchen. (A) Sie stehen dort zwischen den normalen Beiträgen, aber nur in der Archiv-Liste selbst, nicht im RSS-Feed oder in Widgets. (B) Sie stehen nicht in der Liste; dafür zeigt das Archiv oben einen eigenen Kasten „Beste Reisezeit“ mit Links zu allen fünf Seiten.

Stakes: Sichtbarkeit und interne Verlinkung der neuen Seiten; Aufbau der Archivseiten.

Recommendation: A, weil es dem Prompt entspricht und die Einschränkung auf die Hauptabfrage Feeds und Widgets unverändert lässt.

Pros / cons:
✅ A: wie gewünscht, Seiten werden über das Archiv gefunden
❌ A: Archivliste mischt Reisezeit-Seiten und Artikel; Seitenzählung verschiebt sich um bis zu fünf Einträge
✅ B: gebündelter, auffälliger Einstieg
❌ B: weicht vom Prompt ab; zusätzlicher Baustein im Archiv-Template

Net: A ist prompttreu und eng begrenzt; B ist die gestaltete Alternative.
Header: Archiv
Options:
A) In der Archivliste (recommended)
`pre_get_posts` nimmt `reisezeit` nur bei `is_main_query() && is_category() && ! is_feed()` auf. Tests: Hauptabfrage im Kategorie-Archiv enthält den Typ, Feed und Nebenabfragen nicht. Aufwand CC ca. 5 min, Risiko gering.
B) Eigener Hinweis-Block
Keine Aufnahme in Archivlisten; oben im Archiv der Ortskategorie ein Kasten „Beste Reisezeit“ mit Links zu Übersicht und Jahreszeiten des Orts (Genesis-Hook im Archiv). Tests: Kasten nur bei Kategorie mit Ort. Aufwand CC ca. 15 min, Risiko gering, weicht vom Prompt ab.

State: approved
Actual answer: A) In der Archivliste (recommended), D29, Patrick 11.12.2026
Accepted scope: `pre_get_posts` nimmt `reisezeit` nur bei `is_main_query() && is_category() && ! is_feed()` auf; Feeds, Widgets und Nebenabfragen bleiben unverändert. Tests: Hauptabfrage im Kategorie-Archiv enthält den Typ, Feed und Nebenabfragen nicht. Kein Hinweis-Block. Spec B2 und offene Frage R6 angepasst.
History: –

### R8: Englische Seite
Finding: Architektur 5, INFORMATIONAL, confidence 8/10, Spec Zeile 7 („Später dasselbe auf fromplacetoplace.travel“) und offene Frage R8, Reviewer Claude
Plan baseline: jetzt nur Übersetzungsschlüssel und Saison-Slugs als Filter vorbereiten; Push an `WORDPRESS_EN_*` und englische Texte später (Original-Vorschlag, nicht freigegeben)
Runtime evidence: Grundregel aus dem Prompt: Englisch über Übersetzungsschlüssel vorbereiten. AM-Tabellen liegen je Site (`$wpdb->prefix`, Blog 2 = `wp_2_`); Travelworker pusht heute nur an `WORDPRESS_DE_API_URL`. Der Vertrag enthält schon `name.en` und `title.en` (`PlacePayloadBuilder.php:36,60`).
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R8 Englisch | vorbereiten, pending | alle Texte der Bausteine über `__()` mit Text Domain `eniky-travel`; Saison-Slugs und Kampagnen-ID über Filter; AM speichert `name_en`/`title_en` schon mit; kein EN-Push, keine EN-Seiten | zusätzlich jetzt: Push an `WORDPRESS_EN_*` in Travelworker, englische Slugs `spring/summer/autumn/winter`, hreflang-Verknüpfung über MultilingualPress |
| R5, R7 | pending | pending | pending |
Question D30:
D30 — Wie weit wird die englische Seite (fromplacetoplace.travel) jetzt schon gebaut?

Projekt: eniky-travel / Travelworker, Spec Zeile 7.

ELI10: Später soll es die Reisezeit-Seiten auch auf Englisch geben. (A) Jetzt nur so vorbereiten, dass es später leicht geht: alle festen Texte sind übersetzbar, die URL-Wörter wie „herbst“ lassen sich pro Sprache ändern, die englischen Namen werden schon gespeichert. (B) Gleich mitbauen: Travelworker schickt die Daten auch an die englische Seite, englische URLs, hreflang-Verknüpfung.

Stakes: Aufwand jetzt gegen Umbau später; ohne englische Texte der Redaktion bringt B noch keine Seite online.

Recommendation: A, weil es den Prompt erfüllt und B ohne englische Redaktionstexte noch keine Seite liefert.

Pros / cons:
✅ A: kleiner, kein ungenutzter Push, später ohne Umbau erweiterbar
❌ A: EN-Push und hreflang kommen in einem späteren Schritt
✅ B: Technik für Englisch sofort fertig
❌ B: Push und Daten auf Blog 2 ohne Seiten, die sie nutzen; mehr Tests jetzt

Net: A reicht für jetzt.
Header: Englisch
Options:
A) Nur vorbereiten (recommended)
Alle Ausgabetexte über `__()`/`esc_html__()` mit Text Domain `eniky-travel`; Saison-Slugs und Kampagnen-ID über Filter; AM speichert `name_en` und `title_en` mit. Kein EN-Push, keine EN-Seiten, hreflang später. TODO für den EN-Schritt. Aufwand CC: in der normalen Umsetzung enthalten.
B) Gleich mitbauen
Zusätzlich: Travelworker pusht an `WORDPRESS_EN_*`, englische Saison-Slugs, Seitentyp in MultilingualPress freigeschaltet, hreflang-Test. Aufwand CC ca. 30 min, Risiko: ungenutzte Daten auf Blog 2 bis zu den ersten Texten.

State: approved
Actual answer: B) Gleich mitbauen, D30, Patrick 11.12.2026
Accepted scope: Englisch wird jetzt mitgebaut. Travelworker: `PlacePushService` pusht an `de` und `en` (`WordPressApiService` ist schon sprachfähig, `config/wordpress.php` hat `WORDPRESS_EN_*`); `pushed_at`/`push_hash` je Sprache; ist eine Sprache nicht konfiguriert, wird sie übersprungen. Weil die EN-Site eigene Kategorien hat, bekommt der Ort zusätzlich `wp_category_slug_en`; der Payload trägt in `place.wp_category_slug` den Slug der jeweiligen Zielsprache. eniky-travel: Saison-Slugs je Sprache (DE `fruehling/sommer/herbst/winter`, EN `spring/summer/autumn/winter`), `reisezeit`-Segment je Sprache (EN `best-time-to-visit`, Wortwahl vor der Umsetzung mit Patrick bestätigen), alle Ausgabetexte über `__()`/`esc_html__()` mit Text Domain `eniky-travel` und englische Übersetzung; Seitentyp in MultilingualPress freigeschaltet, hreflang zwischen DE- und EN-Seite über MLP-Verknüpfung. Tests: Push an beide Sprachen und Überspringen, Slugs je Sprache, hreflang-Ausgabe. Englische Redaktionstexte schreibt die Redaktion. Spec Absicht, B2, B6, Einrichtung, offene Frage R8 angepasst.
History: –

### R10: Speichern im Attraction Manager atomar
Finding: Architektur 6, CRITICAL, confidence 8/10, Spec Zeile 48 („Ort, Monate und Events werden bei jedem Push vollständig ersetzt“) und Zeile 46 („Fehler → 400 …, nichts wird gespeichert“), Reviewer Claude
Plan baseline: Ersetzen von Ort, Monaten, Events und Klima; „nichts wird gespeichert“ nur für Validierungsfehler (Original-Vorschlag)
Runtime evidence: Ersetzen heißt Löschen und neu Einfügen in vier Tabellen. Der AM nutzt heute keine Transaktionen (keine Treffer für `START TRANSACTION` in `includes/`). Bricht ein Insert ab (z. B. DB-Fehler, Timeout), fehlen Monate oder Klimawerte, bis zum nächsten Push in bis zu einem Monat; die Seiten zeigen dann leere Bausteine.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R10 Atomar speichern | nicht geregelt, pending | alle Schreibvorgänge eines Pushs in `START TRANSACTION`/`COMMIT`, bei jedem `$wpdb`-Fehler `ROLLBACK` und `500` mit Fehlertext; Action `am_travel_place_saved` erst nach `COMMIT` | keine Transaktion; Fehler wird mit `500` gemeldet, Travelworker wiederholt den Push |
| R5, R7 | pending | pending | pending |
Question D31:
D31 — Soll ein Push im Attraction Manager ganz oder gar nicht gespeichert werden?

Projekt: Attraction Manager B1, Spec Zeile 46–48.

ELI10: Bei jedem Push löscht das Plugin die alten Monate, Events und Klimawerte und schreibt die neuen. Geht mittendrin etwas schief, fehlen danach Werte, und die Seite zeigt leere Tabellen, bis zum nächsten Push (bis zu einem Monat). (A) Eine Datenbank-Transaktion sorgt dafür, dass entweder alles neu ist oder alles beim Alten bleibt. (B) Ohne Transaktion; der Fehler wird gemeldet und Travelworker versucht es erneut.

Stakes: Leere oder halbe Klimatabellen auf Live-Seiten nach einem abgebrochenen Push.

Recommendation: A, weil ein halber Push sonst still sichtbar auf den Seiten landet und die Transaktion nur wenige Zeilen kostet.

Pros / cons:
✅ A: nie halbe Daten, alte Werte bleiben bei Fehlern sichtbar
❌ A: braucht InnoDB-Tabellen (Standard bei `dbDelta` auf MySQL 8)
✅ B: kein zusätzlicher Code
❌ B: halbe Daten bis zum erfolgreichen Wiederholen; Wiederholung hilft nicht bei bleibendem Fehler

Net: A schützt die Live-Seiten mit sehr wenig Aufwand.
Header: Atomar
Options:
A) Transaktion (recommended)
`START TRANSACTION` vor dem ersten Schreiben, `COMMIT` am Ende, bei jedem `$wpdb`-Fehler `ROLLBACK` und `500` mit Fehlertext; `am_travel_place_saved` erst nach `COMMIT`. Test: Fehler beim Einfügen der Monate → alte Monate und Klimawerte unverändert, keine Action. Aufwand CC ca. 5 min, Risiko gering.
B) Ohne Transaktion
Fehler wird mit `500` gemeldet, Travelworker wiederholt (Retry vorhanden). Kein zusätzlicher Code. Risiko: halbe Daten bis zum nächsten erfolgreichen Push.

State: approved
Actual answer: A) Transaktion (recommended), D31, Patrick 11.12.2026
Accepted scope: Alle Schreibvorgänge eines Pushs in `START TRANSACTION`/`COMMIT`; bei jedem `$wpdb`-Fehler `ROLLBACK` und `500` mit Fehlertext; `am_travel_place_saved` erst nach `COMMIT`. Test: Fehler beim Einfügen der Monate → alte Monate und Klimawerte unverändert, keine Action. Spec B1 angepasst.
History: –

### R7: Tests in eniky-travel
Finding: Test 1, CRITICAL, confidence 9/10, Spec Zeile 30 („eniky-travel | kein Test-Setup“) und offene Frage R7, Reviewer Claude
Plan baseline: PHPUnit mit Stubs wie im AM einführen oder nur manuelle Prüfung (Original-Vorschlag, offen)
Runtime evidence: eniky-travel hat kein `composer.json`, kein PHPUnit, `package.json` ohne Tests. Der AM testet mit PHPUnit 9.6, `src/tests/bootstrap.php` mit WordPress-Stubs und SQLite statt `$wpdb` (Grundregel der Projekt-CLAUDE.md: jede Änderung programmatisch getestet). Neue Logik in eniky-travel mit Regressionsrisiko: URL-Bildung und Routing (D25), Archiv-Abfrage (D29), Slugs je Sprache (D30), Kampagnen-ID, Saison → Monate, Render-Bausteine, Anbieter-Links, JSON-LD-Teile (D27), Fallback ohne AM (D26), fehlende Zugangsdaten (D28).
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R7 Testart eniky-travel | keine, pending | PHPUnit 9.6 mit WordPress-Stubs wie im AM (`composer.json` dev, `tests/bootstrap.php`); Logik in testbaren Funktionen/Klassen; Integration (Rewrite, Genesis, Yoast, MLP, WP Rocket) per `/qa` auf vonortzuort.test und fromplacetoplace.test | WordPress-Testbibliothek mit echter Datenbank (`wp-env` oder `install-wp-tests.sh`), Integrationstests für Rewrite und Abfragen, dazu `/qa` |
| R5 | pending | pending | pending |
Question D32:
D32 — Wie testen wir eniky-travel, das bisher gar keine Tests hat?

Projekt: eniky-travel, Spec Zeile 30.

ELI10: Im Attraction Manager laufen Tests ohne echtes WordPress: kleine Ersatzfunktionen (Stubs) täuschen WordPress vor, das ist schnell und läuft überall. (A) Dasselbe für eniky-travel; was nur im echten WordPress prüfbar ist (URLs auflösen, Genesis, Yoast, Sprachverknüpfung), prüfen wir mit `/qa` auf den lokalen Seiten. (B) Eine echte WordPress-Testumgebung mit Datenbank; prüft auch das Auflösen der URLs automatisch, ist aber deutlich aufwendiger einzurichten.

Stakes: Unentdeckte Fehler bei URLs, Daten oder Affiliate-Links auf Live-Seiten.

Recommendation: A, weil es das bewährte Muster aus dem Attraction Manager übernimmt und die Logik vollständig abdeckt; die Integration prüft `/qa` ohnehin vor dem Release.

Pros / cons:
✅ A: gleiches Muster wie im AM, schnell, wenig Einrichtung
❌ A: Rewrite-Auflösung und Plugin-Zusammenspiel nur per `/qa`, nicht automatisch
✅ B: auch Rewrite und Abfragen automatisch getestet
❌ B: Testdatenbank und WordPress-Download in der Einrichtung, langsamer, neues Muster im Projekt

Net: A deckt die Logik ab, B zusätzlich die Integration zu höherem Preis.
Header: Tests
Options:
A) Stubs wie im AM (recommended)
`composer.json` (dev: PHPUnit 9.6), `tests/bootstrap.php` mit Stubs, Tests für URL-Bildung, Routing-Auflösung (Pfad → Ort → Seite), Archiv-Abfrage, Slugs je Sprache, Kampagnen-ID, Saison → Monate, Render-Bausteine mit Beispieldaten, Anbieter-Links, JSON-LD-Teile, Fallback ohne AM, fehlende Konstanten. Integration per `/qa` auf beiden lokalen Sites. Aufwand CC ca. 15 min Einrichtung, Risiko gering.
B) Echte WP-Testumgebung
WordPress-Testbibliothek mit Testdatenbank (`wp-env` oder `install-wp-tests.sh`), Integrationstests für Rewrite-Regeln und Abfragen, dazu dieselben Logiktests und `/qa`. Aufwand CC ca. 45 min Einrichtung plus Pflege, Risiko: neue Abhängigkeit (Docker oder Test-DB).

State: approved
Actual answer: A) Stubs wie im AM (recommended), D32, Patrick 11.12.2026
Accepted scope: eniky-travel bekommt `composer.json` (dev: PHPUnit 9.6) und `tests/bootstrap.php` mit WordPress-Stubs nach dem Muster des AM. Tests für URL-Bildung, Routing-Auflösung (Pfad → Ort → Seite), Archiv-Abfrage, Slugs je Sprache, Kampagnen-ID, Saison → Monate, Render-Bausteine mit Beispieldaten, Anbieter-Links, JSON-LD-Teile, Fallback ohne AM, fehlende Konstanten. Integration (Rewrite, Genesis, Yoast, MultilingualPress, WP Rocket) per `/qa` auf vonortzuort.test und fromplacetoplace.test. Keine WP-Testdatenbank. Spec offene Frage R7 angepasst.
History: –

### R11: Regressionsvertrag
Finding: Test 2, CRITICAL, confidence 8/10, Spec Abnahme Zeile 142 („bestehende Beiträge unverändert (Stichprobe …)“), Reviewer Claude
Plan baseline: Stichprobe von Beitrags- und Kategorie-URLs vorher/nachher (Original-Vorschlag, nicht freigegeben)
Runtime evidence: Bestehendes Verhalten, das der Plan berührt: (1) AM-REST für Attraktionen und Rolle `attraction_api` (Versionssprung 1.8.0, neue Capability, `class-capabilities.php:44–60`); (2) Beitrags-, Kategorie- und `overview`-URLs (neue Rewrite-Regeln oben eingereiht, `pre_get_posts` im Kategorie-Archiv); (3) Kategorie-Archive und Feeds; (4) Travelworker-Push an DE (`PlacePushService`, jetzt zwei Sprachen, `push_hash` je Sprache). Bestehende Tests: AM-Suite (`src/tests`), Travelworker `PlacePushTest`, `PlacePayloadBuilderTest`.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R11 Regressionsabdeckung | Stichprobe, pending | (1) AM-Suite grün + neuer Test: `attraction_api` behält `manage_attractions` und bekommt `manage_travel_data`; (2) URL-Abgleich per Skript: 50 Beitrags-, 20 Kategorie- und alle `overview`-URLs je Site, Status und Canonical vor und nach der Aktivierung bei unverändertem Zustand von Permalink Manager Pro (heute aktiv), null Abweichungen; mit deaktiviertem PMP werden nur die `reisezeit`-URLs geprüft (Abweichungen bestehender URLs ohne PMP sind das Entfernungsrisiko, nicht Teil dieses Plans); (3) Test: Feed und Nebenabfragen ohne `reisezeit`; (4) Travelworker: bestehende Push-Tests grün, DE-Payload unverändert bis auf `wp_category_slug`-Herkunft | (1) und (4) wie A; (2) Stichprobe von 5 URLs je Site per Hand; (3) nur `/qa` |
| R5 | pending | pending | pending |
Question D33:
D33 — Wie sichern wir ab, dass bestehende Seiten und Funktionen unverändert bleiben?

Projekt: AM, eniky-travel, Travelworker; Spec Abnahme Zeile 142.

ELI10: Die neuen URL-Regeln, die Archiv-Änderung, die neue Berechtigung und der Push an zwei Sprachen berühren Dinge, die heute laufen. Wir legen fest, was gleich bleiben muss und wie wir es prüfen: (A) gründlich und wiederholbar, mit einem Skript, das 70+ URLs je Site vor und nach dem Einspielen vergleicht; (B) dieselben automatischen Tests, aber nur 5 URLs je Site von Hand.

Stakes: Kaputte oder umgeleitete Beitrags-URLs auf einer Seite mit über 1 400 Adressen; das merkt man oft erst in der Search Console.

Recommendation: A, weil ein URL-Fehler viele Seiten auf einmal trifft und das Skript beim späteren Entfernen von Permalink Manager Pro wiederverwendbar ist.

Pros / cons:
✅ A: belastbarer Vorher/Nachher-Vergleich, wiederverwendbar
❌ A: Skript schreiben und pflegen
✅ B: schneller
❌ B: 5 URLs finden Fehler in seltenen Pfaden nicht

Net: A ist der Schutz, der zum Risiko passt.
Header: Regression
Options:
A) Skript-Abgleich (recommended)
Zu erhalten: Attraktions-REST und Rolle; alle Beitrags-, Kategorie- und `overview`-URLs (Status, Canonical); Feeds und Nebenabfragen; DE-Push. Prüfung: AM-Suite + Capability-Test, URL-Skript (50 Beiträge, 20 Kategorien, alle `overview` je Site; vorher/nachher bei unverändertem PMP-Zustand, null Abweichungen; `reisezeit`-URLs zusätzlich mit PMP aus), Feed-Test, Travelworker-Push-Tests. Absichtliche Änderungen: neue `reisezeit`-URLs, `reisezeit` im Kategorie-Archiv. Aufwand CC ca. 15 min, Risiko gering.
B) Stichprobe von Hand
Wie A, aber URL-Prüfung nur 5 URLs je Site von Hand und Feed nur per `/qa`. Aufwand CC ca. 5 min. Risiko: seltene Pfade bleiben ungeprüft.

State: approved
Actual answer: A) Skript-Abgleich (recommended), D33, Patrick 11.12.2026
Accepted scope: Zu erhalten: Attraktions-REST und Rolle `attraction_api`; alle Beitrags-, Kategorie- und `overview`-URLs (Status, Canonical); Feeds und Nebenabfragen; DE-Push. Prüfung: AM-Suite grün + Capability-Test (`attraction_api` behält `manage_attractions`; durch D43 keine neue Capability); URL-Skript (50 Beiträge, 20 Kategorien, alle `overview` je Site; vorher/nachher bei unverändertem PMP-Zustand, null Abweichungen; `reisezeit`-URLs zusätzlich mit PMP aus); Feed-Test; Travelworker-Push-Tests grün. Absichtliche Änderungen: neue `reisezeit`-URLs, `reisezeit` im Kategorie-Archiv. Spec Abnahme angepasst.
History: D43 hat `manage_travel_data` gestrichen; der Capability-Test prüft nur noch `manage_attractions`.

### R5: Daten-Cache
Finding: Performance 1, INFORMATIONAL, confidence 8/10, Spec offene Frage R5 („Prompt verlangt 24 h Transients für Klimatabelle, Ampel, Events, Methodik, Navigation“), Reviewer Claude
Plan baseline: Vorschlag: keine Transients für Datenbausteine, nur Viator 1 h (nicht freigegeben); Prompt: 24 h Transients
Runtime evidence: WP Rocket 3.23 mit Seiten-Cache an; eine Seite liest die Daten mit 4 Abfragen auf indizierten Spalten (`place_key`), nur beim ersten Aufruf nach dem Leeren. Leeren beim Push über `am_travel_place_saved` → `rocket_clean_post` (B6). Mit Transients müssten zusätzlich alle Transient-Schlüssel je Ort, Sprache und Baustein beim Push gelöscht werden; Navigation hängt zusätzlich an Seitenänderungen.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R5 Daten-Cache | Prompt 24 h, pending | keine Transients für Datenbausteine; WP-Rocket-Seiten-Cache, beim Push geleert; nur Viator-Ergebnis 1 h als Transient | 24-h-Transients je Ort, Sprache und Baustein; beim Push und beim Speichern einer `reisezeit`-Seite gezielt gelöscht; Viator 1 h |
Question D34:
D34 — Brauchen Klimatabelle & Co. einen eigenen 24-Stunden-Cache zusätzlich zu WP Rocket?

Projekt: eniky-travel B4/B6, Spec offene Frage R5.

ELI10: WP Rocket speichert die fertige Seite schon, und wir leeren sie bei jedem Push. Der Prompt wollte zusätzlich, dass jeder Baustein seine Daten 24 Stunden zwischenspeichert. Das spart nur die 4 kleinen Datenbankabfragen beim ersten Aufruf nach dem Leeren, und wir müssten bei jedem Push und jeder Seitenänderung auch diesen zweiten Speicher richtig leeren. Vergisst man eine Stelle, zeigt die Seite bis zu 24 Stunden alte Werte.

Stakes: Veraltete Zahlen nach einem Push gegen einige Millisekunden beim ersten Seitenaufruf.

Recommendation: A, weil WP Rocket die Seite schon zwischenspeichert und ein zweiter Cache nur eine weitere Stelle zum Leeren bringt.

Pros / cons:
✅ A: ein Cache, eine Stelle zum Leeren, Werte nach Push sofort aktuell
❌ A: weicht vom Prompt ab; ohne WP Rocket (z. B. eingeloggt) 4 Abfragen je Aufruf
✅ B: wie im Prompt, schneller auch ohne Seiten-Cache
❌ B: zweite Leer-Logik; Fehler darin zeigt bis zu 24 h alte Werte

Net: A ist einfacher und genauso schnell für Besucher.
Header: Cache
Options:
A) Nur WP Rocket (recommended)
Keine Transients für Datenbausteine; Seiten-Cache über WP Rocket, beim Push per `rocket_clean_post` geleert; Viator-Ergebnis 1 h als Transient. Test: Push leert die Seiten des Orts. Aufwand CC: in der Umsetzung enthalten, Risiko gering.
B) 24-h-Transients
Transients je Ort, Sprache und Baustein (24 h), gelöscht bei `am_travel_place_saved` und beim Speichern einer `reisezeit`-Seite; zusätzlich WP Rocket; Viator 1 h. Tests: Löschen bei Push und Seitenänderung. Aufwand CC ca. 15 min, Risiko: veraltete Werte bei vergessenem Löschpfad.

State: approved
Actual answer: A) Nur WP Rocket (recommended), D34, Patrick 11.12.2026
Accepted scope: Keine Transients für Datenbausteine; Seiten-Cache über WP Rocket, beim Push per `rocket_clean_post` geleert; Viator-Ergebnis 1 h als Transient. Test: Push leert die Seiten des Orts. Spec offene Frage R5 angepasst. Der Viator-Transient entfällt durch D40 (keine Viator-Abfragen in WordPress).
History: D40 hat den Viator-Teil gegenstandslos gemacht.

### Outside Voice (Claude-Subagent, 11.12.2026)
Codex nicht installiert, native Fallback mit Plan-Agent, abgeschlossen innerhalb des 5-Minuten-Limits. 13 Funde, VERDICT: FINDINGS.
Ohne Rückfrage übernommen, weil sie zu schon freigegebenen Entscheidungen gehören (geprüft im Code): O1 Sprache aus `get_current_blog_id()` statt Locale (zu D30, `author-box.php:51` nutzt `get_locale()`); O2 Breadcrumb-Filter `genesis_cpt_crumb` mit Test und Abnahmepunkt (zu B6, `class-genesis-breadcrumb.php:470,500`); O3 SQLite-Stub für den Rollback-Test erweitern (zu D31, `DatabaseTest.php` `ERRMODE_EXCEPTION`); O6 Travelworker-Nachtrag als Schritt 0 der Reihenfolge, Benutzer auf Blog 2 (zu D25, D30). Spec B1, B2, B6, Einrichtung, Reihenfolge, Abnahme angepasst.

### R12: Routing-Kette ohne Ortssuche
Finding: Outside Voice O4, Medium, confidence 8/10, Spec Zeile 64 („Kategoriepfad → Term → Ort mit diesem `wp_category_slug` → Seite“), Reviewer Claude-Subagent
Plan baseline: Routing Pfad → Kategorie → Ort mit diesem Slug → Seite mit `et_place_key` + `et_season` (D25, approved)
Runtime evidence: Die Lesefunktionen aus D26 bieten nur `am_get_travel_place( $key )` und `am_get_travel_places()`, keine Suche nach Slug. Ohne aktiven AM fände das Routing keinen Ort → 404, während D26 „Seite bleibt intakt“ verlangt. Die Kategorie wird beim Speichern automatisch gesetzt (D25), steht also an der Seite.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R12 Routing | Pfad → Kategorie → Ort per Slug → Seite (D25) | Pfad → Kategorie → Seite mit dieser Kategorie + `et_season`; kein AM-Aufruf beim Routing | unverändert; AM bekommt zusätzlich `am_get_travel_place_by_category_slug()` | bis 15 min prüfen, ob ein Fall die Ortssuche braucht; Routing bleibt pending | Änderung zurückstellen, D25-Routing bleibt |
| Kategorie setzen (D25) | approved | bleibt | bleibt | bleibt | bleibt |
Question D35:
D35 — Soll das Routing die Seite direkt über Kategorie und Saison finden, ohne den Ort im Attraction Manager nachzuschlagen?

Projekt: eniky-travel B2, Spec Zeile 64; Outside Voice Punkt 4.

ELI10: Heute geplant: Die URL `/griechenland/korfu/reisezeit/herbst/` wird so aufgelöst: Kategorie Korfu → Ort mit dem Slug „korfu“ im Attraction Manager → Seite dieses Orts. Weil das Plugin die Kategorie Korfu ohnehin automatisch an die Seite setzt, geht es kürzer: Kategorie Korfu → Seite mit dieser Kategorie und Saison Herbst. Dann braucht die URL den Attraction Manager nicht, und die Seite bleibt auch ohne ihn erreichbar.

Stakes: Ohne Änderung liefern alle Reisezeit-URLs 404, wenn der Attraction Manager einmal deaktiviert ist (z. B. bei einem Update), und der AM braucht eine zusätzliche Suchfunktion.

Recommendation: A, weil die Kette kürzer ist, keine neue AM-Funktion braucht und D26 („Seite bleibt intakt“) dann auch für die URL gilt.

Pros / cons:
✅ A: kürzer, unabhängig vom AM, eine Funktion weniger
❌ A: verlässt sich darauf, dass die Kategorie an der Seite stimmt (setzt das Plugin selbst)
✅ B: Ort ist die Quelle auch beim Aufruf
❌ B: neue AM-Funktion, 404 ohne AM

Net: A ist einfacher und robuster.
Header: Routing
Options:
A) Kategorie + Saison (recommended)
Routing: Pfad → Kategorie (`get_category_by_path`) → veröffentlichte `reisezeit`-Seite mit dieser Kategorie und `et_season`; kein AM-Aufruf. Tests: Auflösung, unbekannter Pfad → 404, Auflösung ohne AM. Aufwand CC ca. 5 min, Risiko gering.
B) Ortssuche behalten
Routing wie D25; AM bekommt `am_get_travel_place_by_category_slug()` mit Test; ohne AM 404. Aufwand CC ca. 10 min.
C) Erst prüfen
Bis 15 Minuten prüfen, ob ein Fall die Ortssuche braucht; Routing bleibt bis dahin offen, keine Umsetzung.
D) Zurückstellen
Diese Änderung nicht übernehmen; Routing bleibt wie D25 ohne neue AM-Funktion festgelegt, die fehlende Suchfunktion bleibt offen.

State: approved
Actual answer: A) Kategorie + Saison (recommended), D35, Patrick 11.12.2026
Accepted scope: Routing Pfad → Kategorie (`get_category_by_path`) → veröffentlichte `reisezeit`-Seite mit dieser Kategorie und `et_season`; kein AM-Aufruf beim Routing. Tests: Auflösung, unbekannter Pfad → 404, Auflösung ohne AM. Ersetzt den Routing-Teil von D25; das automatische Setzen der Kategorie aus D25 bleibt. Spec B2 angepasst.
History: –

### R13: Kategorie nachziehen, wenn sich der Slug ändert
Finding: Outside Voice O5, Medium, confidence 8/10, Spec Zeile 60 („eniky-travel setzt diese Kategorie beim Speichern der Seite automatisch“), Reviewer Claude-Subagent
Plan baseline: Kategorie wird nur beim Speichern der Seite gesetzt (D25, approved)
Runtime evidence: Ändert sich `wp_category_slug` in Travelworker, kommt der neue Slug mit dem nächsten Push an; bestehende Seiten behalten die alte Kategorie, URL und Ort laufen auseinander, bis jemand jede Seite neu speichert. `am_travel_place_saved` gibt es schon als Haken (B1).
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R13 Nachziehen | nur beim Speichern | bei `am_travel_place_saved` setzt eniky-travel an allen `reisezeit`-Seiten des Orts die neue Kategorie; geänderte Seiten im Log und Hinweis in der Seitenliste; alte URLs leiten nicht automatisch weiter | keine Automatik; Seitenliste und Meta-Box zeigen eine Warnung, wenn Kategorie und Ort nicht passen | bis 15 min prüfen; pending | zurückstellen, nur beim Speichern |
| R12 Routing | approved (D35) | bleibt | bleibt | bleibt | bleibt |
Question D36:
D36 — Was passiert, wenn sich die Kategorie eines Orts in Travelworker später ändert?

Projekt: eniky-travel B2, Spec Zeile 60; Outside Voice Punkt 5.

ELI10: Das Plugin setzt die Kategorie Korfu beim Speichern der Seite. Wird der Slug in Travelworker später geändert (z. B. Ort umgezogen), merken die fünf bestehenden Seiten das nicht. (A) Beim nächsten Push zieht das Plugin die Kategorie an allen Seiten des Orts automatisch nach. (B) Es zieht nichts nach, zeigt aber eine Warnung, wenn Kategorie und Ort nicht zusammenpassen.

Stakes: Seiten mit falscher URL und Breadcrumb, ohne dass es jemand merkt. Bei A ändert sich die URL automatisch; die alte URL leitet dann nicht weiter.

Recommendation: A, weil D25 genau dieses Auseinanderlaufen verhindern soll und ein Slug-Wechsel ohnehin bewusst in Travelworker passiert.

Pros / cons:
✅ A: Ort bleibt die einzige Quelle, nichts läuft auseinander
❌ A: URL ändert sich ohne Zutun; alte URL ohne Weiterleitung
✅ B: keine Änderung ohne menschliche Kontrolle
❌ B: Handarbeit an jeder Seite; Warnung kann übersehen werden

Net: A hält D25 ein, B ist vorsichtiger.
Header: Nachziehen
Options:
A) Beim Push nachziehen (recommended)
Bei `am_travel_place_saved` setzt eniky-travel an allen `reisezeit`-Seiten des Orts die Kategorie aus dem aktuellen Slug; jede Änderung ins Log und als Hinweis in der Seitenliste. Alte URLs leiten nicht automatisch weiter. Test: Slug-Wechsel → Kategorie der Seiten geändert, Cache geleert. Aufwand CC ca. 10 min.
B) Nur warnen
Keine Automatik; Seitenliste und Meta-Box warnen, wenn die Kategorie nicht zum Slug des Orts passt. Test: Warnung bei Abweichung. Aufwand CC ca. 5 min.
C) Erst prüfen
Bis 15 Minuten prüfen, wie oft Slugs wechseln und ob Weiterleitungen nötig sind; keine Umsetzung, bleibt offen.
D) Zurückstellen
Keine Änderung: Kategorie nur beim Speichern der Seite; Auseinanderlaufen bleibt möglich.

State: approved
Actual answer: A) Beim Push nachziehen (recommended), D36, Patrick 11.12.2026
Accepted scope: Bei `am_travel_place_saved` setzt eniky-travel an allen `reisezeit`-Seiten des Orts die Kategorie aus dem aktuellen Slug; jede Änderung ins Log und als Hinweis in der Seitenliste; alte URLs leiten nicht automatisch weiter. Test: Slug-Wechsel → Kategorie der Seiten geändert, Cache geleert. Spec B2 angepasst.
History: –

### R14: Doppelte Seiten je Ort und Saison
Finding: Outside Voice O7, Medium, confidence 8/10, Spec Zeile 58 („Je Ort und Saison höchstens eine veröffentlichte Seite; die Meta-Box warnt bei Dubletten“), Reviewer Claude-Subagent
Plan baseline: nur Warnung in der Meta-Box (Original-Vorschlag)
Runtime evidence: Das Routing (D35) sucht die Seite mit Kategorie + `et_season`; bei zwei veröffentlichten Treffern ist das Ergebnis ohne feste Sortierung beliebig, URL und `post_type_link` können auf verschiedene Seiten zeigen.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R14 Dubletten | Warnung | Veröffentlichen einer zweiten Seite für Ort + Saison (+ Sprache je Site) wird verhindert: Status bleibt Entwurf, Hinweis im Editor | Veröffentlichen erlaubt, Routing nimmt fest die kleinste ID, Warnung in Meta-Box und Seitenliste | bis 15 min prüfen; pending | zurückstellen, nur Warnung |
Question D37:
D37 — Was passiert, wenn jemand für denselben Ort und dieselbe Saison eine zweite Seite veröffentlicht?

Projekt: eniky-travel B2/B3, Spec Zeile 58; Outside Voice Punkt 7.

ELI10: Pro Ort und Jahreszeit soll es genau eine Seite geben. Bisher geplant ist nur eine Warnung. Veröffentlicht jemand trotzdem zwei „Korfu im Herbst“, ist unklar, welche unter der URL erscheint. (A) Das Plugin lässt die zweite nicht veröffentlichen; sie bleibt Entwurf mit einem Hinweis. (B) Beide dürfen online, die URL zeigt fest die ältere, und es gibt eine Warnung.

Stakes: Unter einer URL erscheint zufällig eine von zwei Seiten; die zweite ist nicht erreichbar, wird aber in Sitemap und Archiv geführt.

Recommendation: A, weil es den Fehler verhindert, statt ihn nur anzuzeigen, und Sitemap und Archiv sauber bleiben.

Pros / cons:
✅ A: eindeutig, nie zwei öffentliche Seiten
❌ A: Redaktion muss die alte Seite erst zurückziehen, wenn sie eine neue online stellen will
✅ B: nichts wird blockiert
❌ B: zweite Seite online, aber unerreichbar; Sitemap und Archiv zeigen sie

Net: A verhindert den Fehler.
Header: Dubletten
Options:
A) Veröffentlichen sperren (recommended)
Beim Veröffentlichen prüft eniky-travel Ort + Saison auf der Site; gibt es schon eine veröffentlichte Seite, bleibt die neue Entwurf mit Hinweis im Editor. Test: zweite Seite bleibt Entwurf, erste unverändert. Aufwand CC ca. 10 min.
B) Kleinste ID gewinnt
Veröffentlichen erlaubt; Routing und Links nehmen fest die kleinste ID; Warnung in Meta-Box und Seitenliste. Test: Routing wählt die kleinste ID. Aufwand CC ca. 5 min.
C) Erst prüfen
Bis 15 Minuten prüfen, wie der Block-Editor auf einen erzwungenen Entwurf reagiert; keine Umsetzung, bleibt offen.
D) Zurückstellen
Keine Änderung: nur Warnung, Ergebnis bei Dubletten beliebig.

State: approved
Actual answer: A) Veröffentlichen sperren (recommended), D37, Patrick 11.12.2026
Accepted scope: Beim Veröffentlichen prüft eniky-travel Ort + Saison auf der Site; gibt es schon eine veröffentlichte Seite, bleibt die neue Entwurf mit Hinweis im Editor. Test: zweite Seite bleibt Entwurf, erste unverändert. Spec B2 angepasst.
History: –

### R15: Gutenberg-Blöcke (Kandidat, neu bewertet)
Finding: Outside Voice O8, Medium, confidence 7/10, Spec Zeile 103 (Blöcke) und Scope-Eintrag D22, Reviewer Claude-Subagent
Plan baseline: Include, als letzter Schritt nach B6 (D22, approved)
Runtime evidence: Neues Risiko: Beiträge mit Blöcken werden bei `am_travel_place_saved` nicht geleert (B6 leert nur `reisezeit`-Seiten), ihre Zahlen veralten bis zum nächsten Rocket-Purge (alle 10 h laut `wp_rocket_settings`) oder länger bei Preload. Kein Abnahmepunkt für Blöcke.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R15 Blöcke | Include (D22) | Include, zusätzlich: beim Speichern eines Beitrags merkt sich eniky-travel die Orte seiner Blöcke (`et_rz_places`, aus `parse_blocks`), `am_travel_place_saved` leert auch diese Beiträge; Abnahmepunkt Block im Beitrag | Defer: TODO, Render-Funktionen bleiben blockfähig | Cut: keine Blöcke | Hold: D22 bleibt, Gespräch |
Question D38:
D38 — Bleiben die sechs Gutenberg-Blöcke in diesem Plan?

Projekt: eniky-travel B4, Spec Zeile 103; Outside Voice Punkt 8; bisher D22 „Mitbauen, zuletzt“.

ELI10: Du hast entschieden, die Blöcke mitzubauen. Der zweite Prüfer hat eine Lücke gefunden: Steht die Klimatabelle als Block in einem normalen Beitrag, wird dieser Beitrag nach einem Push nicht aus dem Cache geleert und zeigt alte Zahlen. Das lässt sich lösen, kostet aber etwas mehr Arbeit.

Stakes: Veraltete Klimazahlen in normalen Artikeln; Umfang der ersten Version.

Recommendation: A, weil du die Blöcke bewusst willst und die Cache-Lücke mit einer kleinen Merkliste je Beitrag sauber geschlossen ist.

Pros / cons:
✅ A: Blöcke wie gewünscht, Zahlen auch in Artikeln aktuell
❌ A: etwas mehr Code (Merkliste, Leeren der Beiträge)
✅ B: kleinere erste Version
❌ B: Artikel zeigen vorerst keine Klimadaten

Net: Diese Optionen unterscheiden sich in der Art (Umfang), nicht im Grad.
Header: Blöcke
Options:
A) Include
Blöcke bleiben (D22), zusätzlich merkt sich eniky-travel beim Speichern eines Beitrags die Orte seiner Blöcke und leert diese Beiträge bei jedem Push; Abnahmepunkt „Block im Beitrag zeigt nach Push neue Werte“. Tests: Merkliste, Leeren. Aufwand CC ca. 25 min gesamt.
B) Defer
Keine Blöcke in diesem Plan; TODO in TODOS.md; Render-Funktionen bleiben so gebaut, dass Blöcke später nur registriert werden müssen.
C) Cut
Keine Blöcke, auch nicht später.
D) Hold
D22 bleibt vorerst unverändert; wir besprechen es, bevor etwas geändert wird.

State: approved
Actual answer: C) Cut, D38, Patrick 11.12.2026
Accepted scope: Keine Gutenberg-Blöcke, auch nicht später; die Bausteine gibt es nur auf den Reisezeit-Seiten. Ersetzt D22. Kein TODO. Spec B4 und Scope-Eintrag angepasst.
History: D22 „Mitbauen, zuletzt“ (Patrick 11.12.2026), wieder geöffnet wegen der Cache-Lücke bei Beiträgen mit Blöcken (Outside Voice O8).

### R16: Touren (Viator und GetYourGuide)
Finding: Outside Voice O9, Medium, confidence 7/10, Spec Zeile 98–99 und 111–112 (Touren live per API aus WordPress), Reviewer Claude-Subagent; neu bewertet nach Patricks Antwort auf D39
Plan baseline: Viator per API auf dem Server mit 1-h-Transient, GYG per Proxy im Browser (Original-Vorschlag, nicht freigegeben)
Runtime evidence: Patrick (Antwort auf D39): „Die Touren für eine Seite werden im Travelworker festgelegt und dann wird das HTML in WP übertragen. Im Travelworker können mehr Touren festgelegt werden als Ersatz, falls eine Tour nicht mehr angeboten wird.“ Travelworker hat heute keine Tourenauswahl, nur Suchparameter am Ort (`viator_destination_id`, `viator_tags`, `gyg_radius_km`, `PlaceResource.php:126–131`). Muster „Travelworker erzeugt HTML, WP speichert und gibt aus“ gibt es für Attraktions-Widgets (`Attraction::generate*Html()`, Projekt-CLAUDE.md).
Comparison grid:
| Choice | Current | A | B | C |
|---|---|---|---|---|
| R16 Touren | WP ruft Viator/GYG live ab | eigener Teil C (eigene Spec und Review): Travelworker wählt Touren je Seite mit Ersatztouren, prüft Verfügbarkeit, erzeugt HTML je Sprache und pusht es; Teil B reserviert nur den Platz im Template und gibt gepushtes Tour-HTML aus, sobald es da ist; kein Viator/GYG-Code und keine Viator/GYG-Schlüssel im Plugin | wie A, aber Teil C gleich in diesen Plan aufnehmen (Teil A erweitern, B5 umbauen), ein gemeinsames Review | weiter besprechen; B5-Touren bleiben offen |
| D28 Zugangsdaten | 4 Konstanten | nur noch `ENIKY_STAY22_AID` in WP; Viator/GYG-Schlüssel liegen in Travelworkers `.env` | wie A | offen |
| Stay22 | Link-Builder in WP | bleibt | bleibt | bleibt |
Question D40:
D40 — Wie planen wir die Touren, wenn Travelworker sie auswählt und als HTML schickt?

Projekt: Travelworker + eniky-travel B5, Spec Zeile 98–99/111–112.

ELI10: Bisher plante die Spec, dass WordPress die Touren live bei Viator und GetYourGuide abfragt. Nach deiner Antwort soll es anders laufen: In Travelworker legst du pro Seite die Touren fest, dazu Ersatztouren, falls eine wegfällt; Travelworker baut daraus das HTML und schickt es an WordPress, wie bei den Attraktions-Widgets. Das gibt es in Travelworker heute noch nicht, es ist ein eigenes kleines Projekt (Tourenauswahl, Verfügbarkeitsprüfung, HTML, Push). (A) Wir planen das als eigenen Teil C mit eigener Spec und eigenem Review; Teil B hält nur den Platz frei und zeigt das HTML, sobald es kommt. (B) Wir nehmen alles gleich in diesen Plan.

Stakes: Umfang und Tempo von Teil B; API-Schlüssel und Live-Abrufe fallen in WordPress ganz weg.

Recommendation: A, weil Teil B damit ohne Anbieter-Code fertig werden kann und die Tourenauswahl mit Ersatzlogik eigene Fragen hat (wie viele Touren, je Saison oder je Seite, wie oft prüfen), die ein eigenes Review verdienen.

Pros / cons:
✅ A: Teil B kleiner und früher fertig; Touren sauber durchdacht
❌ A: Seiten gehen zunächst ohne Touren online
✅ B: Seiten starten gleich mit Touren
❌ B: Plan wächst stark, offene Fragen zur Tourenauswahl ungeklärt

Net: A trennt zwei unabhängige Vorhaben.
Header: Touren
Options:
A) Eigener Teil C (recommended)
Teil B: kein Viator/GYG-Code, keine Viator/GYG-Schlüssel in WP (D28 dann nur `ENIKY_STAY22_AID`); Template reserviert den Platz und gibt gepushtes Tour-HTML aus (Vertragsfeld wird in Teil C festgelegt, bis dahin leer). Teil C: eigene Spec und /plan-eng-review für Tourenauswahl mit Ersatztouren, Verfügbarkeitsprüfung, HTML je Sprache und Push. Stay22 bleibt in Teil B.
B) Alles in diesen Plan
Teil A wird um Tourenauswahl, Verfügbarkeitsprüfung und HTML erweitert, B5 wird umgebaut; die Detailfragen klären wir jetzt im laufenden Review.
C) Weiter besprechen
Wir klären zuerst im Gespräch, wie die Tourenauswahl aussehen soll; B5-Touren bleiben offen.

State: approved
Actual answer: A) Eigener Teil C (recommended), D40, Patrick 11.12.2026
Accepted scope: Teil B enthält keinen Viator/GYG-Code und keine Viator/GYG-Schlüssel; D28 reduziert sich auf `ENIKY_STAY22_AID`. Das Template reserviert den Platz für Touren und gibt gepushtes Tour-HTML aus, sobald es im Vertrag steht (Feld legt Teil C fest, bis dahin leer, Baustein erscheint nicht). Teil C bekommt eine eigene Spec und ein eigenes /plan-eng-review (Tourenauswahl je Seite mit Ersatztouren, Verfügbarkeitsprüfung, HTML je Sprache, Push). Stay22 bleibt in Teil B. Spec B4, B5, Reihenfolge angepasst.
History: D39 (Server-Rendering vs. Proxy für GYG) gestellt; Patricks Antwort: „Lass uns das noch besprechen …“ mit der Beschreibung oben, keine Option gewählt. Neu gefasst als D40.

### R17: Kampagnen-ID
Finding: Outside Voice O10, Low, confidence 7/10, Spec Zeile 109 („Slug der Seite ohne Bindestriche (`korfuimherbst`, `bestereisezeitkorfu`), außer die Redaktion überschreibt sie“), Reviewer Claude-Subagent
Plan baseline: Kampagnen-ID aus dem Seiten-Slug ohne Bindestriche, Überschreiben in der Meta-Box (Original-Vorschlag aus dem Prompt)
Runtime evidence: Nach R1/D35 steht der Seiten-Slug nicht mehr in der URL (`/griechenland/korfu/reisezeit/herbst/`); WordPress bildet ihn aus dem Titel, er ändert sich je nach Titel und Sprache und ist für die Redaktion unsichtbar. In Teil B nutzt nur noch Stay22 die ID (D40); Teil C (Touren) braucht dieselbe Regel.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R17 Kampagnen-ID | Seiten-Slug ohne Bindestriche, überschreibbar | aus Ort-Key und Saison gebildet (`korfu-herbst` → `korfuherbst`, Übersicht `korfureisezeit`, EN `korfuautumn`), überschreibbar; Regel als Funktion, die Teil C wiederverwendet | unverändert Seiten-Slug, überschreibbar | bis 15 min prüfen, welche IDs in Stay22 schon laufen; pending | zurückstellen, Slug-Regel bleibt |
Question D41:
D41 — Woraus wird die Kampagnen-ID für die Affiliate-Links gebildet?

Projekt: eniky-travel B5, Spec Zeile 109; Outside Voice Punkt 10.

ELI10: Jeder Affiliate-Link bekommt eine Kampagnen-ID, damit du in den Statistiken siehst, welche Seite gebucht hat. Geplant war: der Slug der Seite ohne Bindestriche. Der Slug steht aber nicht mehr in der URL, entsteht aus dem Titel und kann sich ändern. (A) Die ID wird fest aus Ort und Saison gebildet, z. B. `korfuherbst`. (B) Es bleibt beim Slug.

Stakes: Wechselnde Kampagnen-IDs machen die Auswertung in Stay22 (und später bei den Touren) unbrauchbar.

Recommendation: A, weil Ort und Saison sich nie ändern und dieselbe Regel später für die Touren gilt.

Pros / cons:
✅ A: stabil, vorhersehbar, für alle Anbieter gleich
❌ A: weicht vom Prompt-Beispiel (`korfuimherbst`) ab
✅ B: wie im Prompt
❌ B: ändert sich mit dem Titel, für die Redaktion unsichtbar

Net: A ist auswertbar.
Header: Kampagne
Options:
A) Aus Ort + Saison (recommended)
Kampagnen-ID = Ort-Key + Saison-Slug der Sprache ohne Bindestriche (`korfuherbst`, Übersicht `korfureisezeit`, EN `korfuautumn`), Überschreiben in der Meta-Box bleibt; als Funktion, die Teil C wiederverwendet. Test: ID je Saison und Sprache, Überschreibung. Aufwand CC ca. 5 min.
B) Seiten-Slug
Wie in der Spec: Slug ohne Bindestriche, Überschreiben in der Meta-Box. Test: Slug-Ableitung. Aufwand gleich.
C) Erst prüfen
Bis 15 Minuten prüfen, welche Kampagnen-IDs in Stay22 schon genutzt werden; keine Umsetzung, bleibt offen.
D) Zurückstellen
Keine Änderung, Slug-Regel aus der Spec bleibt.

State: approved
Actual answer: A) Aus Ort + Saison (recommended), D41, Patrick 11.12.2026
Accepted scope: Kampagnen-ID = Ort-Key + Saison-Slug der Sprache ohne Bindestriche (`korfuherbst`, Übersicht `korfureisezeit`, EN `korfuautumn`); Überschreiben in der Meta-Box bleibt; als Funktion, die Teil C wiederverwendet. Test: ID je Saison und Sprache, Überschreibung. Spec B5 angepasst.
History: –

### R18: Änderungsdatum für JSON-LD und Sitemap
Finding: Outside Voice O11, Low, confidence 7/10, Spec B6 („`dateModified` = später von Beitragsänderung und `received_at`“; Cache: `post_modified` nicht ändern), Reviewer Claude-Subagent
Plan baseline: `dateModified` aus `received_at`, `post_modified` bleibt (D27 approved für den Mechanismus, das Datum selbst ist Original-Vorschlag)
Runtime evidence: Travelworker pusht nur bei geändertem Hash automatisch, aber `travel:push` von Hand und der Monatslauf können denselben Stand erneut senden; `received_at` ändert sich dann trotzdem. Yoast setzt `lastmod` der Sitemap aus `post_modified` (Filter `wpseo_sitemap_entry`, `class-post-type-sitemap-provider.php:224`), nicht aus `received_at`.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R18 Änderungsdatum | `received_at`, Sitemap aus `post_modified` | AM speichert `changed_at`, nur wenn sich `payload_hash` ändert; `dateModified` und Sitemap-`lastmod` (über `wpseo_sitemap_entry`) = später von `post_modified` und `changed_at` | unverändert: `received_at` für `dateModified`, Sitemap aus `post_modified` | bis 15 min prüfen; pending | zurückstellen |
Question D42:
D42 — Welches Datum gilt als „zuletzt aktualisiert“ für Google?

Projekt: AM B1 / eniky-travel B6; Outside Voice Punkt 11.

ELI10: Die Seite meldet Google im JSON-LD und in der Sitemap, wann sie zuletzt geändert wurde. Geplant war das Datum des letzten Pushs. Ein Push ohne neue Werte würde dann aber auch als Änderung zählen, und die Sitemap nennt ein anderes Datum als das JSON-LD. (A) Wir merken uns nur, wann sich die Daten wirklich geändert haben, und nutzen dieses Datum an beiden Stellen. (B) Es bleibt wie geplant.

Stakes: Widersprüchliche oder geschönte Änderungsdaten; Google wertet häufige Scheinänderungen ab.

Recommendation: A, weil beide Stellen dann dasselbe echte Datum zeigen.

Pros / cons:
✅ A: ein ehrliches Datum, Sitemap und JSON-LD gleich
❌ A: eine Spalte und ein Sitemap-Filter mehr
✅ B: kein Zusatzcode
❌ B: Scheinänderungen, zwei verschiedene Daten

Net: A ist stimmig.
Header: Datum
Options:
A) Echtes Änderungsdatum (recommended)
AM speichert `changed_at` nur bei geändertem `payload_hash`; `dateModified` und Sitemap-`lastmod` (Filter `wpseo_sitemap_entry`) = später von `post_modified` und `changed_at`. Tests: Push ohne Änderung lässt `changed_at`; Sitemap-Eintrag und JSON-LD gleich. Aufwand CC ca. 10 min.
B) Wie geplant
`dateModified` aus `received_at`, Sitemap aus `post_modified`. Kein Zusatzcode.
C) Erst prüfen
Bis 15 Minuten prüfen; keine Umsetzung, bleibt offen.
D) Zurückstellen
Keine Änderung.

State: approved
Actual answer: A) Echtes Änderungsdatum (recommended), D42, Patrick 11.12.2026
Accepted scope: AM speichert `changed_at`, nur wenn sich `payload_hash` ändert; `dateModified` (D27) und Sitemap-`lastmod` über `wpseo_sitemap_entry` = später von `post_modified` und `changed_at`. Tests: Push ohne Änderung lässt `changed_at` unverändert; Sitemap-Eintrag und JSON-LD zeigen dasselbe Datum. Spec B1, B6 angepasst.
History: –

### R19: Eigene Capability für Ortsdaten
Finding: Outside Voice O12, Low, confidence 7/10, Spec Zeile 44 („Berechtigung `manage_travel_data`; `Capabilities::install()` gibt sie der Rolle `attraction_api` auch wenn die Rolle schon existiert“), Reviewer Claude-Subagent
Plan baseline: neue Capability `manage_travel_data` für `attraction_api` und Administratoren (Original-Vorschlag)
Runtime evidence: Derselbe Benutzer `travelworker` pusht Attraktionen und Orte. `Capabilities::install()` ergänzt neue Capabilities heute nur bei `administrator`, nicht bei bestehender `attraction_api` (`class-capabilities.php:44–60`, Learning `wp-plugin-capability-existing-role`); vergisst man das, gibt es live 403. Mit `manage_attractions` entfällt die Rollen-Änderung.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R19 Capability | neue `manage_travel_data` | Orts-Routen prüfen `manage_attractions`; keine neue Capability, keine Rollen-Änderung; D33-Capability-Test prüft nur noch, dass `attraction_api` `manage_attractions` behält | `manage_travel_data` wie geplant, `install()` ergänzt sie auch bei bestehender `attraction_api` (Test) | bis 15 min prüfen; pending | zurückstellen |
Question D43:
D43 — Brauchen die Ortsdaten eine eigene Berechtigung im Attraction Manager?

Projekt: AM B1, Spec Zeile 44; Outside Voice Punkt 12.

ELI10: Der Benutzer `travelworker` darf heute Attraktionen schicken (Berechtigung `manage_attractions`). Geplant war für die Orte eine zweite Berechtigung. Weil derselbe Benutzer beides schickt, bringt sie keinen Schutz, aber ein Risiko: Wird sie beim Update der bestehenden Rolle nicht ergänzt, scheitert jeder Push live mit 403. (A) Die Orte nutzen dieselbe Berechtigung. (B) Eigene Berechtigung wie geplant, mit Nachtrag an der bestehenden Rolle.

Stakes: 403 beim ersten Live-Push gegen feinere Rechtevergabe, die niemand nutzt.

Recommendation: A, weil es dieselbe Person mit denselben Rechten ist und die Rollen-Änderung samt Risiko wegfällt.

Pros / cons:
✅ A: keine Rollen-Änderung, kein 403-Risiko
❌ A: wer Attraktionen schicken darf, darf auch Orte schicken
✅ B: Rechte später getrennt vergebbar
❌ B: Rollen-Nachtrag nötig, bekanntes 403-Risiko

Net: A ist einfacher und sicherer.
Header: Berechtigung
Options:
A) manage_attractions nutzen (recommended)
Orts-Routen prüfen `current_user_can( 'manage_attractions' )`; keine neue Capability, kein Rollen-Nachtrag; Tests: Benutzer ohne Recht → 403, `attraction_api` darf pushen. Aufwand CC: weniger als geplant.
B) Eigene Capability
`manage_travel_data`, `install()` ergänzt sie auch bei bestehender `attraction_api` und bei Administratoren; Tests: Nachtrag an bestehender Rolle, 403 ohne Recht. Aufwand CC ca. 5 min.
C) Erst prüfen
Bis 15 Minuten prüfen, ob ein anderer Benutzer nur Orte schicken soll; keine Umsetzung, bleibt offen.
D) Zurückstellen
Keine Änderung: `manage_travel_data` wie in der Spec.

State: approved
Actual answer: A) manage_attractions nutzen (recommended), D43, Patrick 11.12.2026
Accepted scope: Orts-Routen prüfen `current_user_can( 'manage_attractions' )`; keine neue Capability, kein Rollen-Nachtrag. Tests: Benutzer ohne Recht → 403, `attraction_api` darf pushen. D33-Capability-Test prüft, dass `attraction_api` `manage_attractions` behält. Spec B1, Einrichtung, R11 angepasst.
History: –

### R20: Umfang des URL-Skripts
Finding: Outside Voice O13, Low, confidence 6/10, R11/D33 („URL-Skript 50 Beiträge, 20 Kategorien, alle `overview` je Site“), Reviewer Claude-Subagent; Medium confidence, verify this is actually an issue
Plan baseline: URL-Skript wie D33 (approved)
Runtime evidence: Die neuen Rewrite-Regeln greifen nur bei Pfaden mit `/reisezeit/`; Kollisionen mit `reisezeit` wurden am 10.12. geprüft (keine). Das größere Risiko ist `pre_get_posts` im Archiv (D29, eigener Test) und das spätere Entfernen von Permalink Manager Pro, für das das Skript wiederverwendbar ist.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R20 URL-Skript | wie D33 | kleiner: nur 10 Beiträge, 10 Kategorien, 5 `overview` je Site | wie D33 behalten | bis 15 min prüfen; pending | zurückstellen, D33 bleibt |
Question D44:
D44 — Soll das URL-Prüfskript aus D33 kleiner werden?

Projekt: Abnahme / R11; Outside Voice Punkt 13.

ELI10: Der zweite Prüfer meint, das Skript mit 70+ URLs je Site sei zu groß, weil die neuen Regeln nur Adressen mit `/reisezeit/` betreffen. Dagegen spricht: Das Skript kostet einmal ein paar Minuten und wird beim Entfernen von Permalink Manager Pro ohnehin gebraucht, wo es um alle 1 408 Adressen geht.

Stakes: Ein paar Minuten Aufwand gegen eine wiederverwendbare Absicherung.

Recommendation: B, weil der Aufwand gering ist und das Skript für die PMP-Entfernung gleich mitentsteht.

Pros / cons:
✅ A: etwas schneller
❌ A: beim PMP-Entfernen muss es doch erweitert werden
✅ B: wiederverwendbar, breiter abgesichert
❌ B: einige Minuten mehr Laufzeit

Net: B lohnt sich.
Header: URL-Skript
Options:
A) Kleiner
URL-Skript mit 10 Beiträgen, 10 Kategorien, 5 `overview` je Site; sonst wie D33.
B) Wie D33 (recommended)
Keine Änderung: 50 Beiträge, 20 Kategorien, alle `overview` je Site, vorher/nachher bei unverändertem PMP-Zustand.
C) Erst prüfen
Bis 15 Minuten prüfen, wie lange das Skript läuft; keine Änderung, bleibt offen.
D) Zurückstellen
Diesen Vorschlag nicht übernehmen; D33 bleibt.

State: approved
Actual answer: B) Wie D33 (recommended), D44, Patrick 11.12.2026
Accepted scope: Keine Änderung; URL-Skript bleibt wie D33.
History: –

### R21: Zeitpunkt von Teil C (Touren)
Finding: TODO-Frage D45, Reviewer Claude
Plan baseline: D40 „Eigener Teil C“ (approved): eigene Spec und Review, Teil B reserviert nur den Platz
Runtime evidence: Patrick hat bei D45 (TODO für Teil C) „Build it now“ gewählt. Das steht im Widerspruch zu D40 als „später, eigener Plan“, lässt aber offen, ob Teil C in diese Spec wandert oder als eigene Spec sofort im Anschluss mit in diesen Release kommt.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R21 Teil C | eigener Plan, Zeitpunkt offen (D40) | eigene Spec und eigenes /plan-eng-review für Teil C direkt nach diesem Review; Umsetzung im selben Release wie Teil B, Seiten gehen mit Touren live | Teil C wird Teil dieser Spec (D40 → „Alles in diesen Plan“); Detailfragen der Tourenauswahl jetzt in diesem Review |
| Kein TODO | – | kein TODO, weil sofort geplant | kein TODO |
Question D46:
D46 — „Build it now“ für die Touren: Wie genau?

Projekt: Travelworker + eniky-travel; D40 und D45.

ELI10: Du willst die Touren nicht auf später schieben. Zwei Wege: (A) Wir schreiben für die Touren gleich im Anschluss eine eigene kurze Spec mit eigenem Review und bauen sie im selben Release wie die Reisezeit-Seiten, die Seiten gehen also mit Touren live. (B) Wir nehmen die Touren direkt in diese Spec auf und klären ihre Detailfragen (Zahl der Touren, je Seite oder je Saison, Ersatzlogik, Prüfintervall) jetzt in diesem Review.

Stakes: Übersichtlichkeit des Plans; beide Wege liefern die Touren zum selben Release.

Recommendation: A, weil die Tourenauswahl vor allem Travelworker betrifft und eine eigene Spec die schon große Teil-B-Spec nicht weiter aufbläht; zeitlich ist es gleich.

Pros / cons:
✅ A: zwei überschaubare Pläne, gleiches Ziel-Release
❌ A: ein zweites Review
✅ B: alles an einer Stelle
❌ B: diese Spec wird noch größer, Review dauert länger

Net: gleiches Ergebnis, A ist übersichtlicher.
Header: Teil C
Options:
A) Eigene Spec, sofort danach (recommended)
Direkt nach diesem Review: Spec „Teil C Touren“ und /plan-eng-review; Umsetzung und Release zusammen mit Teil B; kein TODO. Teil B reserviert den Platz wie in D40.
B) In diese Spec aufnehmen
D40 wird zu „Alles in diesen Plan“: Teil A wird um Tourenauswahl, Verfügbarkeitsprüfung und HTML erweitert, B5 umgebaut; Detailfragen jetzt in diesem Review.

State: approved
Actual answer: A) Eigene Spec, sofort danach (recommended), D46, Patrick 11.12.2026
Accepted scope: Direkt nach diesem Review folgen Spec „Teil C Touren“ und ein eigenes /plan-eng-review; Umsetzung und Release zusammen mit Teil B, die Seiten gehen mit Touren live. Kein TODO. Teil B reserviert den Platz wie in D40. Spec Reihenfolge und Release angepasst.
History: D45 (TODO Teil C): Antwort „Build it now“.

Approval readiness: PASS. Geprüft: R9 (D25), R2 (D26), R3 (D27), R4 (D28, eingeschränkt durch D40), R6 (D29), R8 (D30), R10 (D31), R7 (D32), R11 (D33, angepasst durch D43), R5 (D34, Viator-Teil durch D40 gegenstandslos), R12 (D35), R13 (D36), R14 (D37), R15 (D38, ersetzt D22), R16 (D40), R17 (D41), R18 (D42), R19 (D43), R20 (D44), R21 (D46); Scope D22/D23; Outside-Voice-Pflichtarbeit O1, O2, O3, O6 zu D30, B6, D31, D25/D30; TODOs D47, D48. Keine offene Entscheidung.

## Review-Ergebnis Teil B

### Abschnitte
- **Scope Challenge:** 4 Funde (Filtername, Yoast-Article-Annahme, Hauptkategorie → R9/D25, Branch-Stand). Umfang zunächst unverändert, später durch D38 (keine Blöcke) und D40 (Touren nach Teil C) verkleinert.
- **Architektur:** 6 Funde, alle entschieden: R2 Lesefunktion (D26), R3 Yoast-Graph (D27), R4 wp-config (D28), R6 Archiv (D29), R8 Englisch jetzt (D30), R10 Transaktion (D31). Two shapes: (1) AM besitzt die Daten, eniky-travel liest über `am_get_travel_place()` (gewählt, tiefes Modul: vier Tabellen hinter zwei Funktionen); (2) Post-Meta-Kopie an jeder Seite (verworfen, geteilte Zuständigkeit, Red Flag 5). Red Flags: Saison → Monate steht in Travelworker und eniky-travel (Red Flag 8, hand-synced list) – bewusst akzeptiert, weil meteorologisch fest; Ampel-/Andrang-Werte stehen in Travelworker-Enums und der AM-Prüfung – durch `schema_version` abgesichert.
- **Codequalität:** keine neuen Entscheidungen; die zwei Red-Flag-Hinweise oben sind informativ.
- **Tests:** 2 Funde: R7 Stubs in eniky-travel (D32), R11 Regressionsvertrag (D33). Testplan: `~/.gstack/projects/patjun-ENIKY__travelworker/patrick-feature-travel-seasons-eng-review-test-plan-20261211-201623.md`.
- **Performance:** 1 Fund: R5 kein Daten-Transient (D34). Lesen je ungecachtem Aufruf: 4 Abfragen auf `place_key` (indiziert); Skala: 5 Seiten je Ort und Sprache, bisher 5 Orte.

Testdiagramm (geplant, noch kein Code):
```
CODE PATHS                                              USER FLOWS
[+] AM POST places/{key}                                [+] Push aus Travelworker
  ├── [GAP] Validierung schema/key/Werte → 400            ├── [GAP] [→E2E] (headless) DE+EN-Push → beide Sites
  ├── [GAP] 403 ohne manage_attractions                   └── [GAP] EN nicht konfiguriert → übersprungen
  ├── [GAP] Transaktion, Rollback bei DB-Fehler        [+] Seite anlegen (Redaktion)
  ├── [GAP] climate fehlt → alte Werte                    ├── [GAP] Ort wählen → Kategorie automatisch
  └── [GAP] changed_at nur bei neuem Hash                 └── [GAP] zweite Seite Ort+Saison bleibt Entwurf
[+] eniky-travel Routing                               [+] Besuch
  ├── [GAP] Pfad → Kategorie → Seite + Saison             ├── [GAP] [→E2E] (browser) /griechenland/korfu/reisezeit/herbst/
  ├── [GAP] unbekannter Pfad → 404                        ├── [GAP] Breadcrumb-Kette
  ├── [GAP] Slugs aus Blog-ID nach switch_to_blog         └── [GAP] hreflang DE↔EN
  └── [GAP] Archiv: Hauptabfrage ja, Feed nein
[+] Render / SEO / Stay22
  ├── [GAP] Klimatabelle recent + 1991–2020, Methodik
  ├── [GAP] ohne AM: keine Datenbausteine, kein Fatal
  ├── [GAP] Kampagnen-ID je Saison/Sprache
  └── [GAP] Article/FAQPage/dateModified, Sitemap-lastmod
COVERAGE: 0/22 (Plan, Code entsteht erst) | alle Pfade haben Testvorgaben im Testplan
```

### NOT in scope
- Gutenberg-Blöcke (D38 gestrichen).
- Viator/GetYourGuide in Teil B (D40); folgt als Teil C direkt danach (D46).
- Entfernen von Permalink Manager Pro und Weiterleitungen dafür (TODO, D47).
- 301 alter Reisezeit-URLs nach Kategorie-Wechsel (TODO, D48).
- Englische Redaktionstexte (schreibt die Redaktion).

### What already exists
- AM: REST-Klasse mit Berechtigungsprüfung, `dbDelta`-Tabellen, Rollen, PHPUnit-Stubs mit SQLite → wiederverwendet (eigene Klassen nach D23).
- eniky-travel: Genesis-Platzierung wie „Kurz gesagt“, `function_exists`-Muster der Faktenleiste (`3dc59e8`).
- Travelworker: `PlacePayloadBuilder`, `PlacePushService`, sprachfähiger `WordPressApiService`, `config/wordpress.php` mit DE/EN.
- Yoast-Filter `wpseo_schema_article_type`, `wpseo_schema_graph_pieces`, `wpseo_sitemap_entry`; Genesis-Filter `genesis_cpt_crumb`.

### Ablauf
```
Travelworker (de, en) ──POST places/{key}──▶ AM (je Site) ──Transaktion──▶ 4 Tabellen
                                              │ COMMIT
                                              ▼
                                   am_travel_place_saved(key)
                                              │
                         eniky-travel: Kategorie nachziehen (D36), rocket_clean_post
Besuch /{kat-pfad}/{segment}/{saison}/ ─▶ Rewrite ─▶ Kategorie + et_season ─▶ Seite
                                                        └▶ Render: am_get_travel_place(key) (ohne AM: ohne Daten)
```

### Failure modes
| Pfad | Realistischer Fehler | Test / Behandlung | Sichtbar? |
|---|---|---|---|
| Push | DB-Fehler mitten im Speichern | Transaktion + Rollback, 500 (D31), Test | ja: Travelworker-Glocke |
| Push EN | EN-Zugangsdaten fehlen | wird übersprungen, Log (D30), Test | ja: Log |
| Routing | Rewrite-Regeln nach Update nicht geflusht | Flush bei Versionswechsel; /qa | ja: 404 |
| Kategorie | Slug in Travelworker leer oder falsch | Meta-Box-Warnung, Standard-URL (D25), Test | ja |
| Render | AM deaktiviert | Datenbausteine fehlen, kein Fatal (D26), Test | ja |
| Stay22 | AID fehlt | Link fehlt (D28), Test | ja |
| SEO | Yoast deaktiviert | kein JSON-LD (D27) | still, aber ohne Datenfehler |
Kritische Lücken (kein Test, keine Behandlung, still): 0.

### Parallelisierung
| Step | Modules touched | Depends on |
|---|---|---|
| B0 Travelworker-Nachtrag | app/, database/, tests/ (Travelworker) | — |
| B1 AM-Empfang | attraction-manager/includes, src/tests | — |
| B2–B7 eniky-travel | eniky-travel/inc/reisezeit, tests | B1 (Lesefunktion-Vertrag) |
| B8 Regression + /qa | beide Sites | B0, B1, B2–B7 |
| Teil C Spec | docs/ | dieses Review |
Lane A: B0 (Travelworker). Lane B: B1 (AM) → Lane C: B2 → … → B7 (eniky-travel). Ausführung: A und B parallel starten, nach B1 Lane C, am Ende B8. Konflikte: keine gemeinsamen Module zwischen den Lanes; der Vertrag (Payload) ist der einzige gemeinsame Punkt.

## Implementation Tasks
Synthesized from this review's findings. Each task derives from a specific finding above. Run with Claude Code or Codex; checkbox as you ship.

- [ ] **B0 (P1, human: ~1 Tag / CC: ~30min)** — Travelworker — Kategorie-Slugs und Push an DE und EN
  - Surfaced by: R9/D25, R8/D30, O6
  - Files: app/Filament/Resources/PlaceResource.php, app/Models/Place.php, database/migrations, app/Services/PlacePushService.php, app/Services/PlacePayloadBuilder.php, tests/Feature/PlacePushTest.php
  - Verify: `php artisan test --compact --filter=PlacePush`
- [ ] **B1 (P1, human: ~2 Tage / CC: ~1h)** — Attraction Manager — Orte empfangen, speichern, lesen
  - Surfaced by: B1, R2/D26, R10/D31, R18/D42, R19/D43, O3; carried from T8
  - Files: includes/class-travel-place-store.php, includes/class-travel-rest.php, includes/template-functions.php, attraction-manager.php (1.8.0), src/tests (SQLite-Stub erweitert)
  - Verify: `cd src && vendor/bin/phpunit`
- [ ] **B2 (P1, human: ~3h / CC: ~15min)** — eniky-travel — Test-Setup mit Stubs
  - Surfaced by: R7/D32
  - Files: composer.json, phpunit.xml, tests/bootstrap.php
  - Verify: `vendor/bin/phpunit`
- [ ] **B3 (P1, human: ~2 Tage / CC: ~1h)** — eniky-travel — Seitentyp, URLs, Kategorie, Archiv
  - Surfaced by: R1, R9/D25, R12/D35, R13/D36, R14/D37, R6/D29, R8/D30, O1
  - Files: inc/reisezeit/ (cpt, routing, category-sync, archive)
  - Verify: phpunit + /qa Korfu-URLs DE/EN, PMP an und aus
- [ ] **B4 (P1, human: ~1 Tag / CC: ~30min)** — eniky-travel — Meta-Box und Post-Meta
  - Surfaced by: B3 der Spec, R14/D37
  - Files: inc/reisezeit/meta-box.php, assets/js
  - Verify: phpunit
- [ ] **B5 (P1, human: ~2 Tage / CC: ~1h)** — eniky-travel — Template und Bausteine DE/EN
  - Surfaced by: B4 der Spec, D20, R16/D40 (Touren-Platzhalter), R8/D30
  - Files: inc/reisezeit/render.php, placement.php, assets/css, languages
  - Verify: phpunit + /qa
- [ ] **B6 (P1, human: ~3h / CC: ~15min)** — eniky-travel — Stay22 und Kampagnen-ID
  - Surfaced by: R4/D28, R17/D41
  - Files: inc/reisezeit/stay22.php, inc/reisezeit/campaign.php
  - Verify: phpunit
- [ ] **B7 (P1, human: ~1 Tag / CC: ~40min)** — eniky-travel — SEO, Breadcrumb, hreflang, Cache
  - Surfaced by: R3/D27, R18/D42, O2, R5/D34, R8/D30
  - Files: inc/reisezeit/seo.php, inc/reisezeit/cache.php
  - Verify: phpunit + /qa (JSON-LD, Sitemap, Breadcrumb, hreflang)
- [x] **B8 (P1, human: ~3h / CC: ~20min)** — beide Sites — Regression und Abnahme (14.12.2026, lokal; Patrick: lokale Abnahme reicht, kein Test mit Live-Daten. URL-Abgleich 0 Abweichungen, auch nach den Review-Korrekturen; Lighthouse, Mobilansicht und Konsole nicht maschinell geprüft)
  - Surfaced by: R11/D33, R20/D44
  - Files: Skript im Scratch/`scripts/`, lokale Einrichtung (Benutzer Blog 1 und 2, Korfu-Seiten)
  - Verify: URL-Skript null Abweichungen, /qa
- [ ] **B9 (P1, human: ~1 Tag / CC: ~30min)** — Travelworker — Spec und Review Teil C Touren
  - Surfaced by: R16/D40, R21/D46
  - Files: docs/superpowers/specs/
  - Verify: /plan-eng-review Teil C

### Unresolved decisions
Keine.

### Completion summary
- Step 0: Scope Challenge — scope reduced per recommendation (D38 Blöcke gestrichen, D40 Touren nach Teil C)
- Reality rows: 7/7 applicable rows emitted, 0 unverified premises (2 widerlegte Annahmen korrigiert)
- Architecture Review: 6 issues found
- Code Quality Review: 0 issues found
- Test Review: diagram produced, 2 gaps identified
- Performance Review: 1 issue found
- NOT in scope: written
- What already exists: written
- TODOS.md updates: 3 items proposed to user (D45 → Build now/D46, D47 added, D48 added)
- Failure modes: 0 critical gaps flagged
- Unresolved decisions: 0 in this review
- Outside voice: Claude-Subagent (native fallback, Codex nicht installiert), completed, 13 findings
- Parallelization: 3 lanes, 2 parallel / 1 sequential
- Lake Score: N/A (Y=0)

## GSTACK REVIEW REPORT

| Review | Trigger | Why | Runs | Status | Findings |
|--------|---------|-----|------|--------|----------|
| CEO Review | `/plan-ceo-review` | Scope & strategy | 0 | — | — |
| Outside Review | Claude-Subagent (native fallback, Codex nicht installiert) via `/plan-eng-review` | Independent 2nd opinion | 2 | issues_found | 13 findings, 4 als Pflichtarbeit übernommen, 9 entschieden (D35–D44) |
| Eng Review | `/plan-eng-review` | Architecture & tests (required) | 2 | ISSUES OPEN | 9 issues, 0 critical gaps (alle entschieden) |
| Design Review | `/plan-design-review` | UI/UX gaps | 0 | — | — |
| DX Review | `/plan-devex-review` | Developer experience gaps | 0 | — | — |

- **OUTSIDE COVERAGE:** Codex nicht installiert; native Fallback (Claude-Subagent, Plan-Agent) im 5-Minuten-Limit abgeschlossen, Phase plan-review, 13 Funde. Zählt nicht als externe Abdeckung.
- **VERDICT:** keine Review CLEAR; eng review required (Status issues_open, weil Funde gezählt werden, auch wenn alle entschieden sind).

NO UNRESOLVED DECISIONS
