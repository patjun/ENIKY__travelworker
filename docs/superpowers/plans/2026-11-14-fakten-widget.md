# Fakten-Widget Implementation Plan (Listicle, Teil 1 von 3)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Jede Attraktion bekommt ein kompaktes Fakten-Widget (Adresse mit Route, Öffnungszeiten, Preis, Webseite) mit Shortcode `[attraction_facts id="…" label="…"]`, nutzbar in Artikeln und später in Listicles.

**Architecture:** Laravel erzeugt `facts_html` / `en_facts_html` über den vorhandenen `widgetMap()`-Ablauf; Änderungserkennung, Delta-Sync und Post-Refresher greifen damit automatisch. Das Plugin speichert und gibt das Widget wie die anderen aus. Saisons stehen alle im HTML; `widgets.js` zeigt die heute gültige, wie beim Preis-Widget.

**Tech Stack:** Laravel 12, Filament 3, PHPUnit 11, WordPress-Plugin (PHP, SCSS, Vanilla JS, `node --test`).

**Spec:** `docs/superpowers/specs/2026-11-14-listicle-design.md` (Abschnitte 4.2 und 5, Punkt Fakten-Widget und JSON-LD)

Teil 2 (Listicle: Datenmodell, Admin, HTML, Sync, Plugin-Shortcodes) und Teil 3 (Kartenbild) bekommen eigene Pläne.

## Global Constraints

- Zwei Repos, getrennte Branches und PRs: Laravel `feature/facts-widget` von `develop`, Plugin `feature/facts-widget` von `origin/main`.
- Plugin nur in einem eigenen Worktree bearbeiten: `git -C ../ENIKY__travelworker_wp_plugin worktree add ../ENIKY__travelworker_wp_plugin-facts -b feature/facts-widget origin/main`. `src/_backup/` im Haupt-Arbeitsverzeichnis bleibt unangetastet.
- Plugin-Version `1.6.0` (aktuell `1.5.0`).
- Ausrollen: erst Plugin, dann Laravel. Das Plugin-Update spielt Patrick manuell ein, Claude deployt nicht.
- Keine neuen Abhängigkeiten.
- Laravel-Spalten: ohne Präfix Deutsch, `en_` Englisch. CSS-Klassen mit Präfix `am-facts`. Texte mit `e()` ausgeben.
- Keine HTML-Attribute, die `wp_kses_allowed_html( 'post' )` entfernt: Sichtbarkeit über die Klasse `am-facts-inactive`, nicht über `hidden`; Saisons über `data-season-start` / `data-season-end` im Format `MM-DD`.
- Beschriftungen DE / EN: `Adresse` / `Address`, `Route planen →` / `Plan route →`, `Öffnungszeiten` / `Opening hours`, `Eintritt` / `Admission`, `Mehr Info` / `More info`, `Offizielle Webseite →` / `Official website →`, `geschlossen` / `closed`, `Täglich` / `Daily`, `gratis` / `free`.
- Tagkürzel DE `Mo Di Mi Do Fr Sa So`, EN `Mon Tue Wed Thu Fri Sat Sun`. Spannen mit `–` (Halbgeviertstrich).
- Laravel: nach Änderungen `vendor/bin/pint --dirty --format agent`, Tests mit `php artisan test --compact <Datei>`.

## Review Focus

1. Attraktion mit ganzjähriger Saison **und** datierter Sommersaison, Widget im Winter erzeugt, Seite im Juli aufgerufen: Der Sommer-Block ist sichtbar, der ganzjährige ausgeblendet. Ohne Treffer gewinnt der ganzjährige Block. Test in Task 2.
2. Saison über den Jahreswechsel (`11-01` bis `02-28`): im Januar und Dezember gültig. Vorhandener Test `isInSeason` deckt das ab; Task 2 nutzt dieselbe Funktion.
3. Attraktion ganz ohne Adresse, Zeiten, Preise und Webseite: Generator liefert `null`, gespeichert wird ein leerer String, der Shortcode gibt nichts aus. Test in Task 3.
4. Preis-Label mit `"`, `<` oder `&` im Shortcode-Attribut: wird escaped ausgegeben, kein HTML-Einschleusen. Test in Task 1.
5. Tage mit mehreren Zeitfenstern (`9–12, 14–18 Uhr`) und gleiche Zeiten an nicht aufeinanderfolgenden Tagen (`Mo, Mi`): korrekt gruppiert. Test in Task 3.

---

### Task 1: Plugin speichert und gibt `widget_facts` aus

**Repo:** Plugin-Worktree

**Files:**
- Modify: `src/attraction-manager/includes/class-database.php`, `class-rest-api.php`, `class-shortcodes.php`, `class-widget-changes.php`
- Create: `src/attraction-manager/includes/class-facts-label.php`
- Modify: `src/tests/bootstrap.php` (neue Datei laden)
- Modify: `src/attraction-manager/admin/views/list.php`, `list-page.php`
- Modify: `src/attraction-manager/attraction-manager.php`, `README.md`, `README-LARAVEL.md`, `CLAUDE.md`
- Test: `src/tests/WidgetChangesTest.php`, Create `src/tests/FactsLabelTest.php`

**Interfaces:**
- Produces: REST-Felder `widget_facts`, `widget_facts_changed_at`; Shortcode `attraction_facts` mit Attributen `id`, `label`; `Facts_Label::apply( string $html, string $label ): string`.
- Consumes: Markup aus Task 3: Die Preis-Überschrift steht in `<dt class="am-facts-price-label">…</dt>`.

- [ ] **Step 1: Failing tests schreiben.**

In `WidgetChangesTest`:
```php
public function test_facts_widget_dates_only_its_own_shortcode(): void {
	$result = Widget_Changes::parse( array( 'widget_facts_changed_at' => '2026-11-14T10:00:00+00:00' ) );

	$this->assertSame( array( 'attraction_facts' ), array_keys( $result['date_tags'] ) );
	$this->assertSame( array( 'attraction_facts' ), $result['cache_tags'] );
}
```
Im vorhandenen JSON-LD-Test `attraction_facts` zur erwarteten Liste ergänzen.

`FactsLabelTest`:
```php
public function test_replaces_price_label(): void {
	$html = '<dl><div><dt class="am-facts-price-label">Eintritt</dt><dd>30 PLN</dd></div></dl>';
	$this->assertStringContainsString( '<dt class="am-facts-price-label">Auf der Karte</dt>', Facts_Label::apply( $html, 'Auf der Karte' ) );
}
public function test_empty_label_keeps_html(): void {
	$html = '<dt class="am-facts-price-label">Eintritt</dt>';
	$this->assertSame( $html, Facts_Label::apply( $html, '' ) );
	$this->assertSame( $html, Facts_Label::apply( $html, '   ' ) );
}
public function test_label_is_escaped(): void {
	$out = Facts_Label::apply( '<dt class="am-facts-price-label">Eintritt</dt>', '<b>"A&B"</b>' );
	$this->assertStringContainsString( '&lt;b&gt;&quot;A&amp;B&quot;&lt;/b&gt;', $out );
	$this->assertStringNotContainsString( '<b>', $out );
}
```

- [ ] **Step 2: Tests laufen lassen.** `cd src && composer install && vendor/bin/phpunit --filter 'WidgetChangesTest|FactsLabelTest'`. Erwartet: FAIL.

- [ ] **Step 3: Implementieren.**
  - `class-facts-label.php`: Klasse `Facts_Label` im Namespace `AttractionManager`, WordPress-unabhängig. `apply()` gibt bei leerem/Whitespace-Label `$html` unverändert zurück, sonst ersetzt sie per `preg_replace_callback` den Inhalt des ersten `<dt class="am-facts-price-label">…</dt>` durch `htmlspecialchars( trim( $label ), ENT_QUOTES, 'UTF-8' )`.
  - `FIELD_TAGS`: `'widget_facts' => 'attraction_facts'`; `JSON_LD_TAGS`: `'attraction_facts'` ergänzen.
  - Überall, wo `widget_prices` in Datenbank, REST-API, Admin-Listen steht, `widget_facts` analog ergänzen (Prüfliste: `grep -rn "widget_prices\|attraction_prices" src/attraction-manager`). Spalte `widget_facts LONGTEXT`. Format-Array in `create()` und Reihenfolge in `sanitize_data()` synchron halten.
  - Shortcode `facts_shortcode( $atts )`: Attribute `id` (0) und `label` (''), Ausgabe `Facts_Label::apply( $this->render_widget( $atts['id'], 'widget_facts' ), $atts['label'] )`. `render_widget()` setzt damit auch das JSON-LD-Flag (gewollt, Spec 5).
  - `Facts_Label` im Plugin-Bootstrap (`attraction-manager.php`) und in `src/tests/bootstrap.php` laden.

- [ ] **Step 4: Version und Doku.** `Version:` und `EN_ATTRACTION_MANAGER_VERSION` auf `1.6.0`, Changelog in `README.md`; `README-LARAVEL.md` und `CLAUDE.md` um Feld, Shortcode und `label` ergänzen.

- [ ] **Step 5: Tests laufen lassen.** `vendor/bin/phpunit` und `php -l` für alle geänderten PHP-Dateien. Erwartet: alle PASS, keine Syntaxfehler.

- [ ] **Step 6: Commit.** `git add -A src/attraction-manager src/tests && git commit -m "feat: Add facts widget field and shortcode"`

### Task 2: Plugin-Stile und aktuelle Saison im Fakten-Widget

**Repo:** Plugin-Worktree

**Files:**
- Modify: `src/attraction-manager/assets/js/widgets.js`, `src/attraction-manager/assets/css/widgets.scss`, `widgets.css`
- Test: `src/tests/widgets-season.test.js`

**Interfaces:**
- Consumes: Markup aus Task 3 (siehe dort, Klassen `am-facts*`).
- Produces: `pickSeasonIndex( today: string, seasons: Array<{start: string|null, end: string|null}> ): number` (exportiert unter Node).

- [ ] **Step 1: Failing test schreiben.** In `widgets-season.test.js`:
```js
const { pickSeasonIndex } = require( '../attraction-manager/assets/js/widgets.js' );

test( 'dated season wins over year-round', () => {
	const seasons = [ { start: null, end: null }, { start: '04-01', end: '10-31' } ];
	assert.equal( pickSeasonIndex( '07-15', seasons ), 1 );
} );
test( 'year-round block when no dated season matches', () => {
	const seasons = [ { start: '04-01', end: '10-31' }, { start: null, end: null } ];
	assert.equal( pickSeasonIndex( '12-01', seasons ), 1 );
} );
test( 'no match and no year-round keeps server choice', () => {
	assert.equal( pickSeasonIndex( '12-01', [ { start: '04-01', end: '10-31' } ] ), -1 );
} );
test( 'season across new year', () => {
	assert.equal( pickSeasonIndex( '01-10', [ { start: '11-01', end: '02-28' } ] ), 0 );
} );
```

- [ ] **Step 2: Test laufen lassen.** `cd src && npm run test:js`. Erwartet: FAIL, `pickSeasonIndex` fehlt.

- [ ] **Step 3: JS implementieren.** `pickSeasonIndex` gibt den Index der ersten datierten Saison mit `isInSeason()` zurück, sonst den ersten Index ohne Daten, sonst `-1`. `showCurrentFacts( widget )` arbeitet je Zelle `.am-facts-hours` und `.am-facts-price` getrennt auf deren `.am-facts-season`-Kindern: Bei Index ≥ 0 bekommt genau dieser Block keine, alle anderen die Klasse `am-facts-inactive`; bei `-1` bleibt alles. `init()` ruft es für alle `.am-facts` auf. Export um `pickSeasonIndex` erweitern.

- [ ] **Step 4: Test laufen lassen.** `npm run test:js`. Erwartet: PASS.

- [ ] **Step 5: Stile ergänzen** nach der Design-Vorlage (Faktenleiste unter jedem Ort): `.am-facts` ohne Kopfzeile, Rahmen `1px solid var(--am-border-sand)`, kein grüner Oberstrich, `padding: 0`, Hintergrund `var(--am-border-sand)`. `.am-facts-grid` als Grid `repeat(auto-fit, minmax(min(100%, 200px), 1fr))` mit `gap: 1px`, Zellen weiß, `padding: 14px 16px`. `dt` in Mono, 10.5px, `letter-spacing: .12em`, Großbuchstaben, grün. `dd` 15.5px, Farbe `var(--am-text-2)`. `.am-facts-route a` und `.am-facts-more a` 14–15px fett grün ohne Unterstreichung. `.am-facts-more` als Flex-Zeile `space-between`, `min-height: 44px`, `padding: 10px 16px`, Hintergrund `#faf8f5`, `margin-top: 1px`. `.am-facts-season-title` kleiner und `var(--am-muted-2)`. `.am-facts-note` 14px `var(--am-muted-2)`. `.am-facts-inactive { display: none; }`. Dann `npm run build:css`.

- [ ] **Step 6: Commit.** `git add -A src/attraction-manager/assets src/tests && git commit -m "feat: Style facts widget and show the current season"`

- [ ] **Step 7: Plugin-PR erstellen.** Push und PR gegen `main`, nicht mergen.

### Task 3: Fakten-Widget in Laravel

**Repo:** Laravel

**Files:**
- Create: Migration per `php artisan make:migration add_facts_widget_to_attractions_table --no-interaction` mit `facts_html`, `en_facts_html` (`text`, nullable) und `facts_changed_at`, `en_facts_changed_at` (`timestamp`, nullable)
- Modify: `app/Models/Attraction.php` (fillable, casts, `widgetMap()`, Generator)
- Create: `tests/Feature/AttractionFactsWidgetTest.php`

**Interfaces:**
- Produces: `Attraction::generateFactsHtml(string $language = 'de'): ?string`; `widgetMap()` enthält `'widget_facts' => ['html' => "{$prefix}facts_html", 'changed_at' => "{$prefix}facts_changed_at", 'generator' => 'generateFactsHtml']`.
- Markup (verbindlich für Task 1 und 2):
```html
<section class="am-widget am-facts">
  <dl class="am-facts-grid">
    <div class="am-facts-cell am-facts-address"><dt>Adresse</dt><dd>ul. Ogrodowa 15, 91-065 Łódź</dd><dd class="am-facts-route"><a class="am-link" href="…" target="_blank" rel="noopener">Route planen →</a></dd></div>
    <div class="am-facts-cell am-facts-hours"><dt>Öffnungszeiten</dt>
      <dd class="am-facts-season" data-season-start="04-01" data-season-end="10-31"><span class="am-facts-season-title">Sommer (01.04. - 31.10.)</span><br>Mo geschlossen<br>Di–Do 9–17 Uhr</dd>
      <dd class="am-facts-season am-facts-inactive">…</dd></div>
    <div class="am-facts-cell am-facts-price"><dt class="am-facts-price-label">Eintritt</dt>
      <dd class="am-facts-season">30 PLN (Erwachsene)</dd>
      <dd class="am-facts-note">Mittwochs frei</dd></div>
  </dl>
  <div class="am-facts-more"><span>Mehr Info</span><a class="am-link" href="…" target="_blank" rel="noopener" aria-label="Offizielle Webseite von … (öffnet in neuem Tab)">Offizielle Webseite →</a></div>
</section>
```

- [ ] **Step 1: Failing tests schreiben** in `AttractionFactsWidgetTest` (Hilfsmethoden für Saisons/Preise wie in `AttractionPricesWidgetTest`, Zeit mit `Carbon::setTestNow()` fixieren):
  - `test_address_and_route_link`: `street` „ul. Ogrodowa 15“, `zip` „91-065“, Stadt Łódź, `latitude` 51.7787, `longitude` 19.4475, `place_id` „ChIJabc“ → enthält `ul. Ogrodowa 15, 91-065 Łódź` und `https://www.google.com/maps/dir/?api=1&amp;destination=51.7787000%2C19.4475000&amp;destination_place_id=ChIJabc`. Ohne Koordinaten: `destination=` mit urlencodierter Adresse.
  - `test_groups_days_with_equal_times`: Mo zu, Di–Do 9–17, Fr–So 11–19 → Zeilen `Mo geschlossen`, `Di–Do 9–17 Uhr`, `Fr–So 11–19 Uhr` in dieser Reihenfolge.
  - `test_non_consecutive_days_and_split_slots`: Mo und Mi 9–12 + 14–18, Rest zu → `Mo, Mi 9–12, 14–18 Uhr` und `Di, Do–So geschlossen`.
  - `test_every_day_same_is_daily`: alle Tage 9–17 → `Täglich 9–17 Uhr`; EN `Daily 9:00 AM–5:00 PM` (vorhandenes `formatTime12Hour()`).
  - `test_all_seasons_rendered_with_default_visible`: ganzjährig + Sommer `04-01`–`10-31`, Test-Datum 2026-07-15 → zwei `am-facts-season`-Blöcke, nur der Sommer-Block ohne `am-facts-inactive`, Sommer mit `data-season-start="04-01" data-season-end="10-31"` und Titelzeile.
  - `test_price_first_row_with_label_and_footer`: erste Gruppe ohne Saison mit Zeilen Erwachsene 30 / Kinder 15 (PLN), `price_footer` „Mittwochs frei“ → `30 PLN (Erwachsene)` und `<dd class="am-facts-note">Mittwochs frei</dd>`; Kinder fehlt. `is_free` → `gratis (Erwachsene)`.
  - `test_seasonal_price_groups`: zwei datierte Gruppen → je ein Block mit `data-season-*`, der erste ohne `am-facts-inactive`.
  - `test_website_footer_and_english`: `website` gesetzt → `Offizielle Webseite →` mit `aria-label`; EN nutzt `en_website` mit Fallback auf `website`, Beschriftungen laut Global Constraints.
  - `test_empty_attraction_returns_null`: ohne Adresse, Zeiten, Preise, Webseite → `null`; nach `generateWidgets()` ist `facts_html` `''`.
  - `test_escapes_text`: Straße `<script>` erscheint escaped.
  - `test_change_is_detected`: `generateWidgets()` zweimal ohne Änderung lässt `facts_changed_at` unverändert; geänderte Straße setzt es neu.

- [ ] **Step 2: Tests laufen lassen.** `php artisan test --compact tests/Feature/AttractionFactsWidgetTest.php`. Erwartet: FAIL.

- [ ] **Step 3: Migration und Modell.** Migration anlegen und ausführen. Spalten in `$fillable`, Zeitstempel in `$casts` als `datetime`. Eintrag in `widgetMap()` vor `json_ld`.

- [ ] **Step 4: `generateFactsHtml()` implementieren.** Vorhandene Helfer nutzen: Stadtname wie in `generateContactInfoHtml()`, `transformManualOpeningHoursToTimetable()`, `formatOpeningSlots()`, `sortSeasonsByDate()`, `getActiveOrNextSeason()`, `formatDateRange()`, `hasUsablePrice()`, `formatPrice()`, `priceText()`, Fußnoten-Fallback wie in `generatePricesHtml()`. Saisontitel wie im Öffnungszeiten-Widget (Name, sonst Zeitraum; ganzjährig ohne Titelzeile). Route-URL: `destination` = `"{lat},{lng}"` wenn beide gesetzt, sonst Adresszeile; `destination_place_id` nur mit `place_id`; per `http_build_query`. Zelle entfällt, wenn ihre Daten fehlen; ohne jede Zelle und ohne Webseite `null`. Tagesgruppierung als private Methode:

```
compactDayLines(array $timetable, bool $isEnglish): list<string>
  value[day] = formatOpeningSlots(slots) oder 'geschlossen'/'closed'
  alle 7 gleich und nicht geschlossen -> ['Täglich <value>'] / ['Daily <value>']
  Gruppen nach value in Reihenfolge des ersten Tages (Mo..So)
  je Gruppe: Läufe aufeinanderfolgender Tage; Lauf mit >=2 Tagen "Di–Do", sonst "Mo"; Läufe mit ", " verbinden
  Zeile = "<Tage> <value>"
```

- [ ] **Step 5: Tests laufen lassen.** Neue Datei plus `AttractionWidgetHtmlTest.php`, `AttractionChangeTrackingTest.php`, `AttractionSyncDeltaTest.php`. Erwartet: PASS. Schlägt ein Sync-Test fehl, weil das neue Feld im Payload erscheint, die Erwartung um `widget_facts` ergänzen.

- [ ] **Step 6: Commit.** `feat: Add compact facts widget to attractions`

### Task 4: Vorschau im Admin, Doku, Abschlussprüfung

**Repo:** Laravel, danach beide

**Files:**
- Modify: `app/Filament/Resources/AttractionResource.php` (CSS-Kopie Zeile ~51, Vorschau im Tab „Location“ analog `contact_info_preview`)
- Modify: `docs/ARTIKELDATUM_UND_CACHE.md`
- Test: `tests/Feature/AttractionResourceTest.php`

- [ ] **Step 1: Failing test.** Bearbeiten-Seite einer Attraktion mit `facts_html` zeigt `Facts Widget Preview (DE)` und den Text `Route planen →`.
- [ ] **Step 2: Test laufen lassen.** Erwartet: FAIL.
- [ ] **Step 3: Implementieren.** Vorschau-Placeholders `facts_preview` / `en_facts_preview`. CSS-Kopie durch den Inhalt der neu gebauten `widgets.css` aus Task 2 ersetzen.
- [ ] **Step 4: Test laufen lassen.** Erwartet: PASS.
- [ ] **Step 5: Doku.** In `docs/ARTIKELDATUM_UND_CACHE.md` Widget-Tabelle, Feldliste und Shortcode-Liste um Fakten ergänzen, plus Satz zum `label`-Attribut und dass die Saison wie beim Preis-Widget im Browser gewählt wird.
- [ ] **Step 6: Laravel prüfen.** `vendor/bin/pint --dirty --format agent` und `php artisan test --compact`. Erwartet: alle PASS.
- [ ] **Step 7: Commit und PR.** `feat: Preview and document facts widget`, Push, PR gegen `develop`, nicht mergen. Im PR: erst Plugin 1.6.0 ausrollen, danach `php artisan locations:regenerate-widgets` und sofort `php artisan attractions:sync-wordpress --force` (siehe `docs/ARTIKELDATUM_UND_CACHE.md`, sonst werden alle Beiträge neu datiert).
- [ ] **Step 8: Lokale Prüfung über beide Repos.** Symlink der lokalen Seite auf den Plugin-Worktree umhängen (Ziel vorher notieren, danach zurücksetzen). `config('wordpress.de.api_url')` vorher prüfen: nur lokal syncen, nie live.
  - `wp eval` auf `vonortzuort.test`: `wp_kses_post()` lässt das erzeugte Fakten-HTML samt `data-season-*` und Klassen unverändert.
  - Admin-Seite laden legt Spalte `widget_facts` an; `SHOW COLUMNS` bestätigt sie.
  - Eine Attraktion mit Saisons und Preisen per `attractions:sync-wordpress --language=de` übertragen, `[attraction_facts id=… label="Auf der Karte"]` in einen Testbeitrag setzen.
  - Mit `/browse` prüfen: Aussehen nah an der Vorlage (Desktop und 375 px), richtige Saison, Label ersetzt, Links öffnen. Testbeitrag danach entfernen.
