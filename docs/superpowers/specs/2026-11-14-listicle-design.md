# Listicle-Seitentyp — Design

**Datum:** 2026-11-14
**Status:** Spec — wartet auf Freigabe (Prüfer-Durchlauf eingearbeitet)
**Repos:** Laravel (`ENIKY__travelworker`) und WordPress-Plugin (`ENIKY__travelworker_wp_plugin`)
**Design-Vorlage:** `~/Documents/eniky/Projekte/Reiseseiten/2026-11-14 Listicle Design/Listicle-Seitentyp – entsorgungs.guru.html` (Desktop + Mobil, Beispiel „6 Sehenswürdigkeiten in Łódź“)

> **Änderung 03.12.2026 (Eng-Review Fakten-Leiste, D13):** Den Shortcode `[attraction_facts]` und `Facts_Label` gibt es nicht mehr. In normalen Artikeln erscheinen die Fakten nur noch als automatische Leiste unter „Kurz gesagt“ (`docs/superpowers/plans/2026-12-03-fakten-leiste.md`). Im Listicle setzt Laravel pro Ort einen Platzhalter `<div class="am-listicle-facts" data-attraction="A" data-label="…"></div>` ins Listicle-HTML. Der Handler von `[listicle]` ersetzt ihn beim Seitenaufruf durch `widget_facts` der Attraktion A (seit 03.12.2026 die komplette Fakten-Leiste aus Laravel, leer bei zu wenig Daten), ersetzt die Preis-Überschrift durch `data-label` (escaped, ohne Doppelkodierung) und setzt das JSON-LD-Flag. Stellen unten, die noch `[attraction_facts …]` nennen, sind so zu lesen.

---

## 1. Ziel und Warum

Listicles („6 Sehenswürdigkeiten in Łódź, die du nicht verpassen solltest“) sind nummerierte Listen von Orten im festen Aufbau der Design-Vorlage. Sie werden in Laravel gepflegt und erscheinen per Shortcode in normalen WordPress-Beiträgen auf vonortzuort.reisen (DE) und fromplacetoplace.travel (EN).

Kernprinzip: **Fakten werden nur an der Attraktion gepflegt.** Öffnungszeiten, Preise, Adresse und Webseite werden einmal geändert und sind danach überall aktuell, in jedem Listicle und jedem Artikel. Ein Listicle enthält deshalb nur die redaktionellen Texte, die Auswahl und die Reihenfolge, nie eine Kopie der Fakten.

### Ziele
- Listicle-Aufbau wie in der Vorlage: Kategorie-Zeile, Meta-Zeile, „Kurz gesagt“, Einleitung, „Alle Orte auf einen Blick“ (Karte + Sprungliste), nummerierte Orte, „Mehr über …“.
- Neues kompaktes Attraktions-Widget **Fakten** (`widget_facts`), in Artikeln als automatische Leiste, im Listicle per Platzhalter (siehe Änderung 03.12.2026).
- Faktenänderungen erreichen Listicles über den bestehenden Attraktions-Sync, inkl. Artikeldatum und WP-Rocket-Cache (siehe `docs/ARTIKELDATUM_UND_CACHE.md`).
- Fotos werden aus der WordPress-Mediathek der jeweiligen Site gewählt **oder** in Laravel hochgeladen.

### Nicht-Ziele
- Header, Navigation, Brotkrumen, Autor, Artikeldatum, Autorenbox und Footer der Vorlage. Die kommen vom Theme bzw. vom WordPress-Beitrag.
- Titel, Slug, Meta-Description und Beitragsbild des WordPress-Beitrags. Die pflegt die Redaktion im Beitrag.
- Interaktive Karte (Leaflet o. ä.).
- Orte ohne Attraktions-Datensatz. Jeder Ort ist eine Attraktion.

### Anti-Ziele
- Fakten, die im Listicle von Hand gepflegt oder kopiert werden und dann veralten.
- Besucher laden Inhalte von fremden Servern (Karte, Fonts, Bilder).

---

## 2. Entscheidungen

| Thema | Entscheidung | Von |
|---|---|---|
| Ausgabe in WordPress | Shortcode `[listicle id=…]` in einem normalen Beitrag, HTML kommt per Sync aus Laravel | Patrick |
| Orte | Jeder Ort ist eine Attraktion; Fakten nur aus der Attraktion | Patrick |
| Sprachen | Eine gemeinsame Ortsliste (Orte, Reihenfolge, Nummern) mit DE- und EN-Feldern pro Ort | Vorschlag, bestätigt |
| Faktenleiste | Kompakte Leiste automatisch aus der Attraktion, Regeln in 4.2 | Patrick |
| Preis in der Leiste | Erste Zeile der ersten Preisgruppe + Preis-Fußnote; Überschrift pro Ort wählbar, Standard „Eintritt“ | Patrick |
| Karte | Statisches Kartenbild, in Laravel aus OSM-Kacheln erzeugt; Pins als HTML-Links darüber | Patrick |
| Fotos | Auswahl aus der WordPress-Mediathek der jeweiligen Site **oder** Upload in Laravel; Uploads werden beim Sync in die Mediathek übertragen | Patrick |
| Medien-Übertragung | Ein gemeinsamer Weg für hochgeladene Fotos und das Kartenbild: vor dem Erzeugen des Listicle-HTML hochladen, Attachment-ID je Site merken (siehe 4.6) | Vorschlag |
| Aktualisierung | Ansatz A: verschachtelte Shortcodes (siehe 3) | Patrick |
| Fakten-Widget auch einzeln | ~~`[attraction_facts id=…]` in normalen Artikeln~~ ersetzt durch die automatische Leiste (03.12.2026) | Patrick |

### Erwogene Ansätze

- **A) Fakten als neues Attraktions-Widget, im Listicle per Shortcode verschachtelt — gewählt.** Laravel erzeugt pro Attraktion zusätzlich `facts_html` und synct es wie die anderen Widgets. Das Listicle-HTML enthält Platzhalter-Shortcodes für Fakten, Fotos und „Mehr über“-Karten, die WordPress beim Seitenaufruf auflöst. Faktenänderungen laufen nur über den normalen Attraktions-Sync. Nutzt die bestehende Technik (Widget-Änderungserkennung, Delta-Sync, Post-Refresher).
- **B) Laravel erzeugt das komplette Listicle inkl. Fakten und Bild-URLs** und synct bei jeder Attraktionsänderung alle betroffenen Listicles neu. Verworfen: zweite Verteilkette, Datum und Cache müssten extra behandelt werden.
- **C) Laravel schickt JSON, das Plugin rendert.** Verworfen: Das Markup läge im Plugin, entgegen der Aufteilung „Laravel erzeugt Widget-HTML“.

---

## 3. Architektur und Datenfluss

```
Laravel                                         WordPress-Plugin
───────                                         ────────────────
Attraction ─ generateWidgets() ─ facts_html ──► Attraktions-Datensatz (widget_facts)
                                                   └► Leiste unter „Kurz gesagt“ (eniky-travel)

Listicle ─ generateListicleHtml(lang) ─────────► Listicle-Datensatz (html, attraction_ids, map)
   enthält Platzhalter:                            └► [listicle id=L] im Beitrag
     <div class="am-listicle-facts" data-attraction=A> löst verschachtelt auf:
     [am_image id=<attachment> …]                     Fakten, Bild (srcset), Beitragskarten
     [am_post_card id=<post>]
   Schritt 0 des Syncs: hochgeladene Fotos +
   Kartenbild ────────────────────────────────► Upload in die Mediathek der Site → Attachment-ID je Site
```

- Die `id` in `[attraction_facts]` ist wie bei den bestehenden Shortcodes die ID der Plugin-Tabelle, also `wp_de_id` bzw. `wp_en_id` der Attraktion. Das Listicle-HTML ist deshalb je Site verschieden. Auch die mitgeschickten `attraction_ids` sind diese WordPress-IDs der jeweiligen Site, sonst findet der Post-Refresher nichts.
- Die `id` in `[listicle]` ist die WordPress-ID des Listicle-Datensatzes je Site, analog `wp_{lang}_id` bei Attraktionen.
- **Post-Refresher:** Er findet Beiträge heute über die Shortcodes im `post_content`. Fakten im Listicle stehen aber im gespeicherten Listicle-HTML, nicht im Beitrag. Das Plugin muss daher auch Beiträge finden, die `[listicle id=L]` enthalten, wenn Listicle L die geänderte Attraktion enthält. Dafür speichert das Plugin pro Listicle die enthaltenen Attraktions-IDs (beim Sync mitgeschickt).
- Ändert sich das Listicle selbst (Texte, Reihenfolge), wird es neu übertragen. Datum und Cache der einbindenden Beiträge werden dann genauso aktualisiert wie bei einer Widget-Änderung (Änderungserkennung per normalisiertem HTML-Vergleich wie bei `Attraction::normalizeHtml()`).

---

## 4. Laravel

### 4.1 Datenmodell

Bestehend: `listicles` (mit SoftDeletes), `content_blocks` (polymorph), `attraction_blocks`, `related_links_blocks`, Pivot `listicle_attraction`. Lokal existiert nur ein Test-Listicle; live sind keine Listicles produktiv. Das Datenmodell darf daher umgebaut werden, Altdaten müssen nicht migriert werden (Builder prüft live vor dem Deploy).

**Vorschlag (Builder darf die Tabellenform anpassen):**

`listicles`
- `title_de`, `title_en` — interner Titel im Admin (der Beitragstitel lebt in WordPress)
- `summary_de`, `summary_en` — Text der Box „Kurz gesagt“
- `intro_de`, `intro_en` — Einleitung (Rich Text, bestehend)
- `kicker_de`, `kicker_en` — optional; leer = automatisch „Liste · <Stadt>“ / „List · <City>“
- `related_post_ids_de`, `related_post_ids_en` — JSON, bis zu 3 WordPress-Beitrags-IDs für „Mehr über …“
- `related_title_de`, `related_title_en` — optional; leer = „Mehr über <Stadt>“ / „More about <City>“
- `map_image_path`, `map_bounds` (JSON), `map_changed_at` — erzeugtes Kartenbild
- `map_wp_de_id`, `map_wp_en_id` — Attachment-ID des hochgeladenen Kartenbilds je Site
- `wp_de_id`, `wp_en_id`, `wp_de_last_sync`, `wp_en_last_sync`, `html_de`, `html_en`, `html_de_changed_at`, `html_en_changed_at`
- Entfallen: `slug_*`, `meta_description_*`, `image_*`, `status`, `published_at`, `generated_html_*` (ersetzt durch `html_*`)

`listicle_items` (ersetzt `content_blocks` + `attraction_blocks` für Listicles)
- `listicle_id`, `attraction_id`, `position`
- `is_top_pick` (bool) — erscheint in „Kurz gesagt“, max. 3 pro Listicle
- je Sprache (`_de`, `_en`): `title`, `category`, `top_pick_text` (Kurzbeschreibung hinter dem Link in „Kurz gesagt“), `text` (Rich Text, nur Fett/Kursiv/Link), `tip`, `article_url` („Mehr erfahren“), `image_id` (in der Mediathek der jeweiligen Site gewählte Attachment-ID), `image_alt`, `image_caption` (leer = aus der Mediathek bzw. beim Upload Pflicht für Alt-Text), `price_label` (leer = „Eintritt“ / „Admission“)
- sprachübergreifend für Uploads: `upload_path` (Datei in Laravel, Disk `public`, Ordner `listicle-images`), `upload_hash` (SHA-1 der Datei), `upload_wp_de_id`, `upload_wp_en_id` (Attachment-ID nach Übertragung je Site)
- `title` leer = Name der Attraktion in der Sprache.

**Welches Foto gilt:** Ist für eine Sprache ein Mediathek-Bild gewählt, gilt es. Sonst gilt das hochgeladene Foto (ein Upload dient beiden Sprachen und wird in beide Sites übertragen). Ohne beides: Ort ohne Foto, Text über volle Breite.

`RelatedLinksBlock` / `ContentBlock` werden für Listicles nicht mehr gebraucht. Ob die Tabellen entfernt werden, entscheidet der Builder (sonst keine Nutzung prüfen).

Stadt für Kicker und „Mehr über“: aus `attraction.city` der Orte; bei mehreren Städten die häufigste.

### 4.2 Fakten-Widget (`facts_html`, `en_facts_html`)

Neues Widget in `Attraction::widgetMap()` mit `facts_changed_at` / `en_facts_changed_at`, API-Feld `widget_facts`. Markup mit `am-*`-Klassen wie die übrigen Widgets. Inhalt:

| Feld | Quelle | Regel |
|---|---|---|
| Adresse | `street`, `zip`, Stadtname | entfällt, wenn leer |
| Route planen | Google-Maps-Link (`https://www.google.com/maps/dir/?api=1&destination=…`), bevorzugt `place_id`, sonst Koordinaten, sonst Adresse | Link, kein Einbetten |
| Öffnungszeiten | `opening_hours` bzw. `en_opening_hours` | je Saison ein kompakter Block mit `data-season-start`/`data-season-end` (siehe unten); Tage mit gleichen Zeiten zusammengefasst, aufeinanderfolgende als Spanne („Di–Do 9–17 Uhr“), sonst als Liste („Mo, Mi 9–17 Uhr“); geschlossene Tage als „Mo geschlossen“ bzw. „Mo–Di geschlossen“; jede Gruppe eine Zeile. Nicht-ganzjährige Saison: Saisonzeitraum als erste Zeile. Entfällt ohne Daten. |
| Preis | `prices` | je Preisgruppe mit Saison ein Block mit `data-season-*` (siehe unten); je Gruppe wird die erste Zeile mit nutzbarem Preis (`hasUsablePrice()`) angezeigt, formatiert wie im Preis-Widget, inkl. „gratis“; darunter `price_footer` bzw. `en_price_footer` (gleiche Fallbacks wie im Preis-Widget). Entfällt ohne Preise. |
| Preis-Überschrift | Platzhalter im Widget-HTML | im Widget „Eintritt“/„Admission“; im Listicle über ein Shortcode-Attribut überschreibbar (`[attraction_facts id=A label="Auf der Karte"]`) |
| Webseite | `website` bzw. `en_website` (Fallback `website`) | Fußzeile „Mehr Infos · Offizielle Webseite →“, entfällt ohne Webseite |

**Saisons (Entscheidung nach Prüfung):** Widget-HTML entsteht nur beim Speichern, nicht täglich (siehe `docs/ARTIKELDATUM_UND_CACHE.md`, Abschnitt „Preis-Widget: aktueller Bereich im Browser“). Eine nur einmal gewählte Saison würde veralten, und tägliches Neuerzeugen würde Artikeldaten verschieben. Deshalb gilt dasselbe Muster wie beim Preis-Widget: Das Fakten-Widget enthält die kompakten Zeiten **aller** Saisons bzw. die erste Zeile **jeder** Preisgruppe, jeweils mit `data-season-start`/`data-season-end`. Laravel markiert einen datumsunabhängigen Standardblock (bei den Öffnungszeiten der erste Block ohne Saisondaten, sonst der erste Block; bei den Preisen die erste Gruppe), damit erneutes Erzeugen in einer anderen Saison die HTML und damit `facts_changed_at` nicht verändert. Das Plugin-JS (`widgets.js`) zeigt beim Laden die Saison, die heute läuft, sonst die erste ganzjährige, sonst die als Nächstes beginnende Saison, und blendet die anderen aus. Ohne JS bleibt der Standardblock sichtbar. Einen „Heute“-Hinweis gibt es in der Leiste nicht.

### 4.3 Listicle-HTML

`Listicle::generateListicleHtml($language)` erzeugt (Klassen `am-listicle*`):

1. Kicker („Liste · Łódź“)
2. Meta-Zeile „6 Orte · Lesezeit ca. 7 Minuten“ — Lesezeit aus der Wortzahl aller Listicle-Texte (200 Wörter/Minute, aufgerundet). Autor und Datum kommen vom Theme. (Builder-Entscheidung: ob die Zeile ins Listicle oder in den Beitrag gehört, siehe Theme.)
3. Box „Kurz gesagt“: `summary` + geordnete Liste der Top-Picks (Link `#platz-N` + `top_pick_text`)
4. Einleitung (`intro`)
5. „Alle Orte auf einen Blick“: `[am_image id=<map_wp_{lang}_id>]` (Kartenbild, ID aus Schritt 0 des Syncs) + Pins (absolut positionierte Links in %) + Sprungliste. Ohne Kartenbild nur die Sprungliste in voller Breite.
6. Pro Ort eine `<section id="platz-N">`: Nummern-Marker, Kategorie, Titel (`h2`), `[am_image id=… alt="…" caption="…"]`, Text + „Mehr erfahren.“ (wenn `article_url`), „Unser Tipp“ (wenn `tip`), Fakten-Platzhalter `<div class="am-listicle-facts" data-attraction="A" data-label="…"></div>`.
7. „Mehr über <Stadt>“: `[am_post_card id=P]` je ausgewähltem Beitrag.

Alle Texte werden escaped bzw. Rich-Text-Felder auf erlaubte Tags gefiltert. Shortcode-Attributwerte dürfen keine `]` / `"` enthalten (escapen).

Englische Beschriftungen: „Short version“, „All places at a glance“, „Our tip“, „Find out more.“, „Plan route →“, „Opening hours“, „Admission“, „More info“, „Official website →“, „More about <City>“, „6 places · approx. 7 min read“.

### 4.4 Kartenbild

- Erzeugt in Laravel mit Intervention Image (bereits installiert): OSM-Kacheln (`tile.openstreetmap.org`) laden, zu einem Bild zusammensetzen, als WebP speichern. Zoomstufe und Ausschnitt so, dass alle Orte mit Rand hineinpassen; Seitenverhältnis wie im Design (ca. 4:3, Breite 800 px, 2× für Retina).
- Pin-Positionen (x/y in %) werden aus Koordinaten und Ausschnitt berechnet und ins HTML geschrieben; die Pins selbst sind HTML/SVG, nicht ins Bild gemalt.
- Pflichthinweis „© OpenStreetMap-Mitwirkende“ als Text im HTML unten rechts.
- OSM-Kachelregeln: eigener User-Agent mit Anwendungsname (ohne persönliche Daten), Kacheln lokal cachen, nur neu erzeugen, wenn sich Orte oder Koordinaten ändern (`map_changed_at`). In Queue-Job auslagern.
- Orte ohne Koordinaten: kein Pin; fehlen alle, entfällt die Karte.
- Übertragung: wie hochgeladene Fotos in Schritt 0 des Syncs (4.6); die ID landet in `map_wp_{lang}_id`.
- Pin-Positionen: Das Plugin filtert Widget-HTML mit `wp_kses()` beim Speichern und Ausgeben. Inline-`style` mit `left`/`top` kann dabei entfernt werden. Builder prüft das und wählt einen Weg, der den Filter übersteht (z. B. eigene erlaubte Attribute im kses-Filter für das Listicle oder Positionen über `data-x`/`data-y` plus CSS-Variablen/kleines JS).

### 4.5 Admin (Filament, `ListicleResource`)

- Allgemein: interner Titel DE/EN, Kicker (optional), „Kurz gesagt“ DE/EN, Einleitung DE/EN, „Mehr über“-Beiträge DE/EN (Suche über die WordPress-REST-API der jeweiligen Site, max. 3).
- Orte: ein Repeater (sortierbar), pro Ort Attraktion (Pflicht, durchsuchbar), Top-Pick-Häkchen (max. 3, Validierung), dann DE- und EN-Felder nebeneinander oder in Tabs.
- Foto pro Ort: Upload-Feld (wie das bisherige Beitragsbild-Feld: JPEG/PNG/WebP, mind. 1200 px breit, Disk `public`, Ordner `listicle-images`) **und** je Sprache die Mediathek-Auswahl. Beim Upload ist der Alt-Text Pflicht.
- Mediathek-Auswahl: Feld mit Suche über `GET /wp-json/wp/v2/media?search=…&media_type=image` der jeweiligen Site (Zugangsdaten aus `config/wordpress.php`), Vorschau-Thumbnail, gespeichert wird die ID. Alt-Text und Bildunterschrift werden als Platzhalter aus der Mediathek angezeigt.
- Vorschau: wie bei `AttractionResource` mit CSS-Kopie aus dem Plugin; Platzhalter-Shortcodes werden in der Vorschau durch Laravel-seitig erzeugtes Ersatz-Markup (Fakten-HTML aus der Attraktion, Bild-URL aus der Mediathek bzw. die lokale Upload-Datei) ersetzt.
- Aktionen wie bei Attraktionen: „Sync now“ auf der Bearbeiten-Seite; Shortcode `[listicle id=…]` zum Kopieren je Sprache anzeigen, sobald eine WP-ID existiert.
- Bestehende KI-Aktion „Intro generieren“ bleibt.
- Berechtigungen: bestehende `view/create/edit/delete listicles`. (Hinweis: `canEdit` prüft `$record->user_id`, die Spalte existiert in `listicles` nicht — Builder klärt, ob `user_id` ergänzt oder die Autorenregel entfernt wird.)

### 4.6 Sync

- Neuer `ListicleSyncService` analog `AttractionSyncService`, gleiche `WordPressApiService`-Konfiguration je Sprache, neue Endpunkte (siehe 5).
- **Schritt 0, Medien:** Je Sprache werden zuerst alle Uploads übertragen, deren Datei neu oder geändert ist (`upload_hash` weicht vom übertragenen Stand ab bzw. `upload_wp_{lang}_id` fehlt), ebenso das Kartenbild. Endpunkt siehe 5; Rückgabe ist die Attachment-ID, die gespeichert wird. Alt-Text und Bildunterschrift der Sprache werden mitgeschickt. Ersetzte Bilder bleiben in der Mediathek (nichts wird gelöscht). Schlägt ein Upload fehl, bricht der Sync dieser Sprache ab.
- **Schritt 1:** Listicle-HTML der Sprache mit den nun bekannten IDs erzeugen.
- **Schritt 2,** Gesendet: `html`, `html_changed_at` (nur bei echter Änderung), `attraction_ids`, `title` (intern).
- Ein Listicle wird nur synchronisiert, wenn alle enthaltenen Attraktionen in dieser Sprache eine WordPress-ID haben; sonst Fehlermeldung mit den fehlenden Attraktionen.
- Nächtlicher Lauf: in den bestehenden Sync-Befehl aufnehmen oder eigener Befehl `listicles:sync-wordpress` im Scheduler (Builder-Entscheidung).

---

## 5. WordPress-Plugin

- **Fakten-Widget:** Spalte/Feld `widget_facts`, Shortcode `[attraction_facts id=… label=…]`, in der Datumslogik (`date_tags`/`cache_tags`) wie die anderen Widgets. `label` ersetzt die Preis-Überschrift.
- **Listicle-Datensätze:** eigene Tabelle (analog Attraktionen) mit `html`, `attraction_ids`, Zeitstempeln. REST-Endpunkte create/update/delete/get mit denselben Rechten wie die Attraktions-Endpunkte.
- **Medien-Upload:** Endpunkt `POST /attraction-manager/v1/media` (Datei + `alt` + `caption` + `title`), legt per `media_handle_sideload()` ein Attachment an, setzt Alt-Text und Bildunterschrift, gibt die ID zurück. Gleiche Rechte wie die übrigen Endpunkte. Alternativ der WordPress-Standard `POST /wp/v2/media`, wenn der API-Benutzer die Rechte `upload_files` hat (Builder prüft und wählt den einfacheren Weg).
- **Shortcodes:**
  - `[listicle id=…]` gibt das gespeicherte HTML aus und führt `do_shortcode()` darauf aus.
  - `[am_image id=… alt=… caption=… size=…]` → `wp_get_attachment_image()` mit srcset, `figure`/`figcaption`; leerer `alt`/`caption` = Werte aus der Mediathek. Unbekannte ID → nichts ausgeben.
  - `[am_post_card id=…]` → Karte mit Beitragsbild, Hauptkategorie (Yoast-Primärkategorie, falls vorhanden, sonst erste), Titel, Link; nur veröffentlichte Beiträge.
- **Post-Refresher:** zusätzlich Beiträge berücksichtigen, die `[listicle id=L]` enthalten, wenn L die geänderte Attraktion enthält; bei Listicle-Änderung (`html_changed_at`) die einbindenden Beiträge datieren und deren Cache leeren.
- **CSS:** Listicle- und Fakten-Stile in `widgets.scss` nach der Vorlage (Farben `#186b29` usw., Schriften vom Theme bzw. bereits selbst gehostet — keine Google-Fonts-Einbindung). Mobil wie die Mobil-Vorlage. Die CSS-Kopie in der Admin-Vorschau wird angeglichen.
- **JSON-LD:** `[attraction_facts]` setzt wie die anderen Widget-Shortcodes `$attraction_structured_data_used`, auch innerhalb eines Listicles. Eine Listicle-Seite gibt also das JSON-LD jeder enthaltenen Attraktion aus (die Fakten sind sichtbar auf der Seite, das passt). `attraction_facts` und `listicle` kommen in `Widget_Changes::JSON_LD_TAGS`, damit eine JSON-LD-Änderung auch den Cache von Listicle-Beiträgen leert.
- **`ItemList` (Vorschlag):** zusätzlich ein `ItemList` mit den Orten, URL je Ort = `article_url`, sonst Beitrags-URL mit `#platz-N`. Builder darf es weglassen, wenn es den Umfang sprengt.
- Plugin-Doku (`README-LARAVEL.md`) ergänzen.

---

## 6. Tests

- Laravel (PHPUnit): Fakten-Widget (Zeiten-Zusammenfassung inkl. Saison, geschlossene Tage, Preisregel, fehlende Daten, EN), Listicle-HTML (Reihenfolge, Top-Picks, optionale Teile, Escaping), Lesezeit, Pin-Berechnung, Sync-Payload und Delta-Regeln, Filament-Formular (Validierung max. 3 Top-Picks, Attraktion Pflicht). HTTP zu WordPress und OSM per `Http::fake()`.
- Plugin: Shortcodes (verschachtelt, unbekannte IDs), Post-Refresher über Listicles, REST-Endpunkte.

## 7. Offen für den Builder

- Konkrete Tabellen-/Spaltennamen, Aufteilung in Klassen.
- Ob alte Block-Tabellen gelöscht werden.
- Exakte Zoom-/Ausschnittberechnung der Karte.
- Ob die Meta-Zeile (Orte/Lesezeit) ins Listicle-HTML gehört oder das Theme sie ausgibt.
- Reihenfolge der Umsetzung (sinnvoll: Fakten-Widget zuerst, da einzeln nutzbar).
