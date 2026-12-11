# Reisezeit-Seiten, Teil B: WordPress

Stand: 10.12.2026, Entwurf vor Plan-Review. Teil A (Travelworker) ist umgesetzt, siehe [Spec Teil A](2026-12-09-reisezeit-design.md). Datenvertrag, Perioden und Plausibilität stehen dort.

## Absicht

Pro Ort fünf Seiten auf vonortzuort.reisen: Übersicht „Beste Reisezeit“ und je eine Seite für Frühling, Sommer, Herbst und Winter. Texte schreibt die Redaktion in WordPress, alle Zahlen kommen aus dem Push von Travelworker. Später dasselbe auf fromplacetoplace.travel (Englisch).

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
| `{prefix}eniky_places` | `place_key` (unique), `name_de`, `name_en`, `timezone`, `wp_category_slug`, `land_lat`, `land_lon`, `sea_lat`, `sea_lon`, `providers` (JSON), `climate_status`, `climate_source`, `climate_attribution`, `rain_day_threshold_mm`, `computed_at`, `received_at`, `payload_hash` |
| `{prefix}eniky_climate` | `place_key`, `period` (`1991-2020`/`recent`), `month`, `year_from`, `year_to`, `temp_max`, `temp_min`, `precip_mm`, `rain_days`, `sea_temp`, `sunshine_h`; unique (`place_key`, `period`, `month`) |
| `{prefix}eniky_months` | `place_key`, `month`, `rating_weather`, `rating_swim`, `crowds`; unique (`place_key`, `month`) |
| `{prefix}eniky_events` | `place_key`, `date_start`, `date_end`, `title_de`, `title_en`, `month` |

**REST:** `POST attraction-manager/v1/places/{key}` und `GET attraction-manager/v1/places/{key}` (zum Prüfen). Berechtigung `manage_travel_data`; `Capabilities::install()` gibt sie der Rolle `attraction_api` **auch wenn die Rolle schon existiert** (Korrektur O10 aus Teil A) und Administratoren. Versionssprung auf 1.8.0, damit `check_version` das auf bestehenden Sites nachholt.

**Prüfung des JSON:** `schema_version` muss 1 sein, sonst `400`. `{key}` in der URL muss `place.key` entsprechen. Pflichtfelder und Wertebereiche (Monat 1–12, Ampel `green/yellow/red`, Andrang `ruhig/mittel/voll`, Zahlen oder `null`). Fehler → `400` mit Feldname, nichts wird gespeichert.

**Speichern:** Ort, Monate und Events werden bei jedem Push vollständig ersetzt. Der Block `climate` ersetzt die Klimawerte nur, wenn er im JSON steht; fehlt er, bleiben die gespeicherten Werte (R11 aus Teil A). Travelworker schickt `climate` nur bei `ok` oder `released`; einen `review`-Status kann das Plugin deshalb nie bekommen.

**Lesen für die Darstellung:** öffentliche Funktion `am_get_travel_place( string $key ): ?array` mit einem fest definierten Array (Ort, Perioden je Monat, Monate, Events, Anbieter, `computed_at`, `received_at`). eniky-travel ruft nur diese Funktion auf, nie die Tabellen direkt, und prüft vorher `function_exists`.

**Nach dem Speichern:** Action `am_travel_place_saved( $key )`. eniky-travel hängt sich daran und leert den Cache der betroffenen Seiten. So kennt der Attraction Manager keine Seitentypen.

**Tests:** wie im Plugin üblich mit Stubs und SQLite: Validierung (Version, Key, Wertebereiche), Ersetzen von Monaten und Events, `climate` fehlt → alte Werte bleiben, Berechtigung, Action wird ausgelöst, Lesefunktion.

## B2 eniky-travel: Seitentyp und URLs

**Seitentyp `reisezeit`:** `public`, `show_in_rest`, Kategorien, Unterstützung für Titel, Editor, Beitragsbild, Autor, Revisionen, Auszug. Meta `et_place_key` und `et_season` (`overview`, `spring`, `summer`, `autumn`, `winter`). Je Ort und Saison höchstens eine veröffentlichte Seite; die Meta-Box warnt bei Dubletten.

**URLs:** `/{kategoriepfad}/reisezeit/` (Übersicht) und `/{kategoriepfad}/reisezeit/{saison}/` mit `fruehling`, `sommer`, `herbst`, `winter`. Der Kategoriepfad kommt aus der Hauptkategorie des Beitrags, z. B. `/griechenland/korfu/reisezeit/herbst/`.

**Umsetzung (R1 entschieden):** ohne Permalink Manager Pro, nur mit WordPress-Bordmitteln:
- eigene Rewrite-Regeln (`add_rewrite_rule`, oben eingereiht) für `(.+?)/reisezeit/?$` und `(.+?)/reisezeit/(fruehling|sommer|herbst|winter)/?$` mit den Query-Variablen `et_rz_path` und `et_rz_season`
- Auflösung in `request` bzw. `pre_get_posts`: Kategoriepfad → Term (`get_category_by_path`), dazu die Seite mit passender Kategorie und `et_season`; nichts gefunden → 404
- `post_type_link` baut den Permalink aus der Hauptkategorie und der Saison; `rewrite => false` am Seitentyp
- Flush nur bei Aktivierung und Versionswechsel, nicht bei jedem Laden
- Solange Permalink Manager Pro noch aktiv ist: Seitentyp dort ausschließen (`permalink_manager_excluded_post_types` bzw. Einstellung), damit er keine eigenen URIs anlegt; die Regeln funktionieren mit und ohne Plugin. Test lokal in beiden Zuständen.

**Kategorie-Archive:** Laut Prompt per `pre_get_posts` den Typ `reisezeit` in Kategorie-Abfragen aufnehmen, damit die Seiten unter `/griechenland/korfu/` erscheinen. Offen, siehe R6.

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
| Touren Viator | 3–6 Touren nach Ziel-ID und Tags, Server-HTML |
| Touren GetYourGuide | 3–6 Touren nach Koordinaten, im Browser nachgeladen über einen Proxy-Endpunkt des Plugins |
| Hotel-Link Stay22 | Allez-Link mit Koordinate und Reisemonat |
| Navigation | Übersicht und die anderen Jahreszeiten desselben Orts |

**Gutenberg-Blöcke:** Klimatabelle, Monatsampel, Events, Methodik, Navigation und Stay22 zusätzlich als dynamische Blöcke (`block.json` + `render_callback`, Attribute `place`, `months`), damit sie auch in normalen Beiträgen nutzbar sind. Editor-Skript ohne Build-Schritt mit `wp.serverSideRender`. Die Reisezeit-Seite ruft dieselben Render-Funktionen direkt auf.

**CSS:** eigene kleine Datei in eniky-travel, nur auf Seiten mit den Bausteinen geladen; Klassenpräfix `et-rz-`.

## B5 eniky-travel: Anbieter

- **Kampagnen-ID:** Slug der Seite ohne Bindestriche (`korfuimherbst`, `bestereisezeitkorfu`), außer die Redaktion überschreibt sie. An jeden Affiliate-Link.
- **Stay22:** Link-Builder ohne API, `https://www.stay22.com/allez/roam?aid=…&lat=…&lng=…&checkin=…&checkout=…&campaign=…`. Vorbelegung: Saisonseite → erster Monat der Saison im nächsten Jahr, in dem er noch bevorsteht; Übersicht ohne Datum. Direct Travel API nur vorbereiten (Schalter).
- **Viator:** `POST https://api.viator.com/partner/products/search` mit `exp-api-key`, `Accept: application/json;version=2.0`, `Accept-Language: de-DE`. Ergebnis höchstens 1 Stunde als Transient. Kampagnen-ID über den Parameter, den die Viator-Doku für `productUrl` vorsieht (vor der Umsetzung prüfen).
- **GetYourGuide:** `GET https://api.getyourguide.com/1/tours` mit `X-ACCESS-TOKEN`, `cnt_language=de`, `currency=EUR`, über einen Proxy-Endpunkt (`eniky-travel/v1/tours`) mit Rate-Limit-Schutz; keine Speicherung, im Browser nachgeladen. Partner-ID und `cmp` in den Links.
- **Fehler:** Block zeigt nichts und schreibt ins Log. Die Seite bleibt intakt.
- **Werbehinweis** über jedem Block mit Affiliate-Links: „Werbung: Bei Buchung über diesen Link erhalten wir eine Provision. Für dich ändert sich der Preis nicht.“
- **Zugangsdaten:** siehe R4.

## B6 eniky-travel: SEO

- **JSON-LD:** `Article` mit Autor, `datePublished`, `dateModified` = später von Beitragsänderung und `received_at`; `FAQPage` aus den FAQ-Feldern. Yoast gibt bereits einen Graphen mit `Article` aus, siehe R3.
- **Sitemap:** Seitentyp öffentlich, in der Yoast-Sitemap, `noindex` aus.
- **Breadcrumbs:** Genesis-Breadcrumbs folgen der Hauptkategorie: Start › Griechenland › Korfu › Reisezeit › Herbst.
- **hreflang:** über MultilingualPress, sobald es englische Seiten gibt; Seitentyp dort freischalten.
- **Cache:** Bei `am_travel_place_saved` alle `reisezeit`-Seiten mit diesem `et_place_key` per `clean_post_cache` und `rocket_clean_post` leeren und deren `post_modified` nicht ändern (das Datum steuert `dateModified` über `received_at`).

## Einrichtung

- Lokal auf Blog 1: Benutzer `travelworker` mit Rolle `attraction_api` und Anwendungspasswort anlegen; Zugangsdaten in Travelworkers `.env` (`WORDPRESS_DE_*`) prüfen. Live gibt es den Benutzer schon (Memory), er braucht nach dem Update nur die neue Capability, die der Versionssprung vergibt.
- Seiten für Korfu anlegen (5 Stück), Kategorie Korfu, Ort `korfu`.

## Reihenfolge

1. B1 Attraction Manager (Empfang), lokal erster echter Push Korfu aus Travelworker
2. B2 Seitentyp und URLs, Korfu-Übersicht und Herbstseite erreichbar
3. B3, B4, B6: Redaktionsfelder, Template, Bausteine, SEO
4. B5: Stay22, dann Viator und GetYourGuide, sobald Zugangsdaten da sind
5. Weitere Orte (Lissabon, Porto, Asturien)

Release: Attraction Manager vor eniky-travel; beide vor dem ersten Live-Abruf in Travelworker (siehe DEPLOYMENT.md, Release-Reihenfolge).

## Abnahme

- Korfu-Übersicht und Herbstseite lokal unter `/griechenland/korfu/reisezeit/` und `/griechenland/korfu/reisezeit/herbst/` erreichbar, ohne 404, bestehende Beiträge unverändert (Stichprobe von Beitrags- und Kategorie-URLs vorher/nachher). Die Reisezeit-URLs funktionieren mit aktivem und mit deaktiviertem Permalink Manager Pro.
- Klimatabelle entspricht dem Push, nach neuem Push sofort aktuell (WP-Rocket-Cache geleert).
- Klimatabelle, Ampel und Events als HTML im Quelltext.
- Viator/GetYourGuide aus → Seite intakt.
- Alle Affiliate-Links mit der richtigen Kampagnen-ID.
- Lighthouse Mobile: Performance und SEO nicht schlechter als eine normale Ortsseite.

## Offene Fragen für das Plan-Review

- **R1 URLs:** entschieden: eigene Rewrite-Regeln, kein Permalink Manager Pro (wird von den Seiten entfernt), siehe B2.
- **R2 Zugriff eniky-travel → Daten:** Funktion `am_get_travel_place()` mit `function_exists`-Prüfung (Plugin-Abhängigkeit) oder Daten zusätzlich als Post-Meta an die Seiten schreiben.
- **R3 JSON-LD:** eigener `<script>` neben Yoast (doppeltes `Article`) oder Yoast-Graph über `wpseo_schema_article` und ein eigenes `FAQPage`-Stück erweitern.
- **R4 Zugangsdaten der Anbieter:** Konstanten in `wp-config.php` (keine Geheimnisse in der Datenbank, keine Einstellungsseite) oder eine Einstellungsseite. Welche Zugänge gibt es schon (Viator-Key, GetYourGuide-Token und Partner-ID, Stay22-AID)?
- **R5 Daten-Cache:** Prompt verlangt 24 h Transients für Klimatabelle, Ampel, Events, Methodik, Navigation. Mit WP-Rocket-Seiten-Cache und Leeren beim Push sind diese Transients doppelt; Vorschlag: keine Transients für Datenbausteine, nur Viator 1 h.
- **R6 Kategorie-Archive:** `reisezeit` in alle Kategorie-Abfragen aufnehmen (Prompt) oder nur auf der Ortskategorie als eigener Hinweis-Block „Beste Reisezeit“.
- **R7 Tests in eniky-travel:** dort gibt es kein Test-Setup. PHPUnit mit Stubs wie im Attraction Manager einführen (URL-Bildung, Kampagnen-ID, Saison → Monate, Render-Funktionen) oder nur manuelle Prüfung.
- **R8 Englische Seite:** jetzt nur Übersetzungsschlüssel und Saison-Slugs als Filter vorbereiten; Push an `WORDPRESS_EN_*` und englische Texte später.
