# Reisezeit: Designs umsetzen und Formulare erweitern (Teil B9)

Stand: 13.12.2026, Entwurf zur Freigabe. Baut auf Teil B auf (`2026-12-10-reisezeit-plugin-design.md`) und berührt Teil C nur beim Kartenformat der Touren (`2026-12-11-reisezeit-touren-design.md`, C4).

Vorlagen von Patrick (13.12.2026):

- „Typ Beste Reisezeit – Korfu“ (Übersicht)
- „Typ Jahreszeiten – Korfu im Frühling“ (Jahreszeiten-Seite)

Beide Vorlagen sind gebündelte HTML-Exporte mit React-Laufzeit. Übernommen werden Aufbau, Abstände, Farben und Komponenten, nicht der Code.

## Ziel

Die Reisezeit-Seiten sollen so aussehen wie die Vorlagen. Alles, was die Vorlagen an redaktionellem Inhalt zeigen, pflegt die Redaktion in festen Feldern der Meta-Box, je Sprache getrennt. Klimawerte, Monatsampel, Navigation, Touren und Autorenbox kommen wie bisher aus den Daten.

Geändert wird nur **eniky-travel**. Travelworker und der Attraction Manager bleiben unverändert. Einzige Ausnahme ist das Kartenformat der Touren in C4, das hier festgelegt wird.

## Entscheidungen

- **D67: Feste Felder statt Blöcken.** Jeder Abschnitt der Vorlagen bekommt feste Felder in der Meta-Box, mit einklappbaren Gruppen und Wiederholungszeilen. Kein ACF, keine Gutenberg-Blöcke. Die Einleitung bleibt Editor-Inhalt.
- **D68: Temperaturen später.** Die ERA5-Werte für Korfu liegen weit unter den Stationswerten der Vorlage: Juli 26,3 °C am Tag statt 32,1 °C, nachts 22,4 °C. Das prüfen wir in B8 (QA), bevor es live geht. B9 zeigt die Werte, die Travelworker liefert.
- **D69: Sonnenstunden ausblenden.** Solange `sunshine_h` bei allen Monaten `null` ist, fehlen die Spalte „Sonne“ und jede Sonnen-Angabe. Liefert Travelworker später Werte, erscheinen sie ohne Codeänderung.
- **D70: Hotels von Hand mit Affiliate-Link.** Die Redaktion pflegt Hotel-Karten mit Bild aus der Mediathek, Text, Fakten, Preistext und Affiliate-Link. Gibt es keine Hotel-Karte, bleibt der Stay22-Link aus B6 stehen.

Aus dem Plan-Review (13.12.2026, Details im Decision ledger unten):

- **D71 Dateien:** `render.php` behält die Datenabschnitte, neu `render-editorial.php` (Redaktionsabschnitte) und `fields.php` (Feldschema). Die Aufteilung unter „Darstellung“ in sechs Dateien entfällt.
- **D72 Perioden (D20 bleibt):** Hauptwert sind die letzten 5 Jahre, 1991–2020 steht klein darunter, in allen Klimatabellen und an den Balken. Im Diagramm ist `recent` durchgezogen, der Tag 1991–2020 gestrichelt. Die Meta-Zeile lautet „Klimadaten <Spanne recent> · Mittel 1991–2020“.
- **D73 Ampel:** Wetter und Baden zeigen „gut/mittel/schwach“. Beim Andrang kommen Farbe und Text aus dem Enum; das neue Monatsfeld `crowds_note` ersetzt nur den Text.
- **D74 Feldschema:** Registrierung, Bereinigung und Formular entstehen aus `eniky_rz_field_schema()`. Die Felder aus B4 ziehen um.
- **D75 Abschnittsliste:** Ausgabe und Sprungmarken kommen aus `eniky_rz_sections( $page_type )`.
- **D76 Regressionsvertrag:** siehe R5. Kein bestehender Test wird gelöscht.
- **D77 Geschwister:** `eniky_rz_sibling_pages()` lädt einmal je Anfrage.
- **S3:** Die Quellenzeile unter der Klimatabelle nennt die Spanne `recent` je Saison und die Copernicus-Attribution (ersetzt den Methodik-Block, R4/D6 bleibt erfüllt).

Ohne Rückfrage festgelegt (Patrick kann widersprechen):

- **Platzhalter nur für die Redaktion:** Die Kästen „Platzhalter · Eigene Erfahrung“ und „Redaktionshinweis“ sieht nur, wer den Beitrag bearbeiten darf. Wird so ein Kasten ausgegeben, setzt das Plugin `DONOTCACHEPAGE`, damit er nie im WP-Rocket-Cache landet.
- **Klimadiagramm als SVG:** Der Server erzeugt das Diagramm als SVG, ohne JavaScript-Bibliothek. Die Tabelle darunter bleibt die zugängliche Form der Daten.
- **Schrift für Kleinbeschriftung:** IBM Plex Mono (500) wird als WOFF2 im Plugin ausgeliefert, nicht von Google Fonts (DSGVO). Lora und Alegreya Sans kommen schon aus dem Theme (Essence Pro).
- **Quellenzeile:** Statt „Climates to Travel“ nennt sie die Copernicus-Quelle und die Attribution aus den Daten. Der Satz zur Regentag-Schwelle bleibt mit dem Wert aus `rain_day_threshold_mm`.
- **FAQ als Akkordeon:** `<details>`/`<summary>` ohne JavaScript, die erste Frage offen. Das FAQPage-JSON-LD aus B7 bleibt.

## Vom Design zur Datenquelle

Legende:

- **Daten** = `am_get_travel_place()` (Travelworker)
- **Feld** = neues oder bestehendes Meta-Feld
- **Auto** = vom Plugin berechnet

### Übersicht („Beste Reisezeit“)

| Abschnitt der Vorlage | Quelle |
|---|---|
| Brotkrumen | bestehend (B7) |
| Navigation Überblick + 4 Jahreszeiten mit Monatsspanne | Auto, Geschwister-Seiten. Bisher steht sie am Ende, jetzt oben als Pill-Leiste. |
| Titel H1 | Beitragstitel |
| Meta-Zeile „Von … · Zuletzt geprüft … · Klimadaten 1991–2020“ | Autor + Feld `et_coauthor`. Datum: Feld `et_reviewed_at`, sonst Änderungsdatum. Periode: Daten. |
| „Unser Urteil“ | Feld `et_verdict` (besteht; erlaubt jetzt `<strong>`) |
| 4 Kennzahl-Kacheln (Baden, Wandern, Regenzeit, Hauptsaison) | Feld `et_key_facts`: bis 4 Zeilen mit Etikett, Wert, Zusatz |
| „Springe zu“ | Auto, aus den Abschnitten, die tatsächlich ausgegeben werden |
| Platzhalter Eigene Erfahrung (oben) | Feld `et_intro_experience`; leer → Platzhalter nur für die Redaktion |
| Einleitungstext | Editor-Inhalt |
| Titelbild | Beitragsbild + Bildunterschrift der Mediathek |
| „Monat für Monat auf einen Blick“: Wetter, Baden, Andrang, Kommentar, Marke „Beste Zeit“/„ab Ende Mai“, Zeile hervorgehoben | Ampel: Daten (`months`). Kommentar, Marke und Hervorhebung: Feld `et_months[m]` (`comment`, `badge`, `highlight`). |
| Klimadiagramm | Auto (SVG) aus Daten |
| Klimatabelle (Tag, Nacht, Wasser, Regen, Regentage, Sonne) | Daten. Sonne nach D69, hervorgehobene Monate wie in der Ampel. |
| „Korfu nach Jahreszeiten“: 4 Karten | Überschrift und Text: Feld `et_season_cards[season]` (`headline`, `text`). Spannen Tag/Meer: Auto. Link: Auto (Geschwister-Seite; ohne veröffentlichte Seite keine Karte). Symbol: Auto je Jahreszeit. |
| „Nach Reiseart“: Karten | Feld `et_travel_types`: Zeilen mit Etikett, Monate, Text |
| „Wo ist das Wetter am besten?“ | Feld `et_regions`: Überschrift, Einleitung, Zeilen (Etikett, Titel, Text), eigene Erfahrung |
| „Plan B bei Regen“: nummerierte Liste mit Ticket-Knopf | Feld `et_plan_b`: Überschrift, Einleitung, Zeilen (Titel, Text mit Links, Knopf-Text, Affiliate-URL), eigene Erfahrung |
| FAQ mit Redaktionshinweis | Feld `et_faq` (besteht). Hinweis: fester Text, nur für die Redaktion. |
| „Über uns“ mit Besuchen | Autorenbox (besteht) + `et_coauthor` + `et_author_visits` |
| „Weiterlesen auf vonortzuort.reisen“ | Feld `et_further_reading`: Zeilen (Beitrag aus der Suche oder URL, Linktext) |
| Affiliate-Hinweis | Auto, sobald die Seite einen Affiliate-Link enthält |
| Methodik (bisher eigener Block) | entfällt als Block. Erklärung und Vergleich mit den letzten Jahren wandern in die Quellenzeile unter der Klimatabelle. |

### Jahreszeiten-Seite

| Abschnitt der Vorlage | Quelle |
|---|---|
| Brotkrumen bis „Beste Reisezeit › Frühling“ | bestehend (B7) |
| Navigation 4 Jahreszeiten | Auto. Wie in der Vorlage ohne Überblick-Reiter; die Übersicht erreicht man über Brotkrumen und „Weiterlesen“. |
| Titel, Meta-Zeile | wie Übersicht |
| Satz „Frühling auf Korfu: März, April und Mai (Nordhalbkugel).“ | Auto |
| Urteil, 4 Kennzahl-Kacheln | `et_verdict`, `et_key_facts`. In der Meta-Box stehen die Spannen aus den Klimadaten als Hilfe neben den Feldern. |
| Springe zu | Auto |
| Platzhalter, Einleitung, Titelbild mit Bildunterschrift | wie Übersicht |
| „Das Wetter … im Frühling“: Tabelle mit Balken für Tag und Wasser, Strich bei 20 °C | Daten. Die Balken skaliert das Plugin; der 20-°C-Strich ist eine Konstante mit Filter `eniky_rz_swim_threshold`. |
| Monatsabschnitte (Nummer, H2, Tags, Text, Faktentabelle, Infokasten mit Tour-Tipp, eigene Erfahrung) | Feld `et_months[m]`: `title`, `tags` (Text + Ton ja/nein/teils), `text`, `facts` (Etikett + Wert), `aside` (Titel, Text, Tipp-Zeile, Tipp-Titel, Tipp-URL), `experience` + `travel_date` (bestehen). Nummer = Monatszahl wie in der Vorlage. |
| „Unsere Empfehlungen für Hotels“ | Feld `et_hotels`: Einleitung, Zeilen (Bild, Gegend, Marke, Name, Text, Fakten, Preistext, Affiliate-URL), Hinweiszeile. Ohne Zeilen → Stay22-Link (D70). |
| Themenabschnitt („Wandern auf Korfu im Frühling“) | Feld `et_topic`: Überschrift, Text, eigene Erfahrung. Je Saison frei (Sommer z. B. Baden). |
| „Unsere Empfehlungen für Touren“ | Einleitung: Feld `et_tours_intro`. Karten: Teil C über Filter `eniky_rz_tours_html`. Das Kartenformat ist unten festgelegt. |
| „Was packen?“ | Feld `et_packing`: Zeilen (Gegenstand, Zusatz) |
| Plan B (kurz) + Link zur Übersicht | Feld `et_plan_b` (nur Überschrift und Einleitung); Link: Auto zur Übersicht |
| FAQ | `et_faq` |
| „Weiterlesen“: 4 Karten | Auto: Übersicht + die 3 anderen Jahreszeiten (veröffentlicht) |
| Affiliate-Hinweis, Autorenbox | wie Übersicht |

Ein leeres Feld lässt den Abschnitt weg. Die Sprungmarken folgen den ausgegebenen Abschnitten. Die Felder sind auf beiden Seitentypen gleich; die Meta-Box zeigt je Seitentyp nur die Gruppen, die er ausgibt (Umschalten per JS wie bei den Monaten in B4).

## Datenmodell der Felder

Alle Felder sind registrierte Post-Meta mit `show_in_rest` und dem Auth-Callback aus B4. Listen werden als Arrays gespeichert, wie `et_faq`.

- **Bereinigung:**
  - Klartextfelder mit `sanitize_text_field`.
  - Textfelder mit `wp_kses` und Liste erlaubter Tags: `a[href,title,rel,target]`, `strong`, `em`, `br`.
  - URLs mit `esc_url_raw`, nur `http`/`https`.
  - Bild-IDs mit `absint` und Prüfung auf Anhang.
- **Grenzen:**
  - Kacheln 4
  - Reiseart 9
  - Regionen 6
  - Plan B 8
  - Hotels 6
  - Packliste 15
  - Weiterlesen 8
  - Tags je Monat 4
  - Fakten je Monat oder Hotel 6

  Was darüber hinausgeht, wird beim Speichern abgeschnitten.
- **Affiliate-Links:** Die Ausgabe setzt `rel="sponsored nofollow noopener"` und ein Sternchen. Gibt es mindestens einen solchen Link, erscheint der Affiliate-Hinweis. Die Kampagnen-ID aus B6 wird nicht in fremde Links eingesetzt; die Redaktion fügt sie selbst ein.
- **Bestehende Felder:**
  - `et_months[m][comment]` ist künftig der kurze Kommentar der Monatstabelle.
  - Der lange Monatstext ist neu (`text`).

  Es gibt noch keine veröffentlichten Seiten, eine Migration entfällt.
- **Neue Einzelfelder:**
  - `et_coauthor`: Benutzer-ID
  - `et_reviewed_at`: Datum `YYYY-MM-DD`
  - `et_intro_experience`
  - `et_tours_intro`

## Formular (Meta-Box)

- **Aufbau:** Gruppen als `<details>`. Offen sind nur „Ort und Saison“ und „Urteil“. Alle anderen Gruppen sind zu und zeigen in der Zusammenfassung, wie viele Zeilen sie haben.
- **Reihenfolge wie auf der Seite:**
  1. Ort/Saison
  2. Autoren und Prüfdatum
  3. Urteil und Kacheln
  4. Eigene Erfahrung oben
  5. Monate
  6. Jahreszeiten-Karten
  7. Reiseart
  8. Regionen
  9. Hotels
  10. Thema
  11. Touren-Einleitung
  12. Packliste
  13. Plan B
  14. FAQ
  15. Weiterlesen
  16. Besuche
  17. Kampagnen-ID
- **Wiederholungszeilen:** Das JS aus B4 (`reisezeit-meta-box.js`) wird für verschachtelte Zeilen verallgemeinert (Fakten in Hotels, Tags in Monaten): Zeile hinzufügen, entfernen, nach oben/unten.
- **Bilder:** Hotel-Bilder wählt die Redaktion über `wp.media`, wie beim Beitragsbild.
- **Hilfe aus den Daten:** Neben Kacheln und Jahreszeiten-Karten zeigt die Meta-Box die Spannen aus den Klimadaten, damit Text und Tabelle zusammenpassen.

## Darstellung

- **Aufteilung von `render.php` in Dateien je Abschnitt:**
  - `render/page-header.php`: Navigation, Meta-Zeile, Urteil, Kacheln, Springe zu
  - `render/climate.php`: Monatsübersicht, Diagramm, Tabelle, Saison-Wettertabelle
  - `render/editorial.php`: Jahreszeiten-Karten, Reiseart, Regionen, Plan B, Thema, Packliste, Weiterlesen
  - `render/months.php`: Monatsabschnitte
  - `render/offers.php`: Hotels, Touren-Rahmen, Affiliate-Hinweis
  - `render/faq.php`

  Jede Funktion gibt einen String zurück und ist einzeln testbar.
- **Einhängen in Genesis:**
  - Navigation, Meta-Zeile, Urteil, Kacheln, Springe zu und Platzhalter kommen vor den Editor-Inhalt (`genesis_entry_content` Priorität 8).
  - Titelbild und alle weiteren Abschnitte kommen danach (Priorität 12).
  - Die Meta-Zeile des Themes (`genesis_post_info`) wird auf Reisezeit-Seiten ausgeblendet, damit Autor und Datum nicht doppelt stehen.
  - Ob Essence Pro das Beitragsbild schon selbst oben ausgibt, prüfe ich am Anfang von B9.3. Wenn ja, wird es auf Reisezeit-Seiten abgeschaltet.
- **CSS:**
  - `assets/css/reisezeit.css` wird nach den Vorlagen neu geschrieben.
  - Farben als CSS-Variablen unter `.et-rz-page`, z. B. Grün `#186b29`, Rahmen `#ddd7ce`, Text `#2b2724`.
  - Inhaltsbreite 800 px wie in der Vorlage.
  - Klassen weiter mit Präfix `et-rz-`.
  - Mobil: Kacheln 2×2, Karten einspaltig, Tabellen scrollbar.
- **Mobile Ansicht:** In den Vorlagen ist sie nur angedeutet (`hide-mobile`). Ich setze sie nach den üblichen Umbrüchen um und zeige Screenshots zur Abnahme.
- **Symbole:** Jahreszeiten-Symbole und Fünfeck-Nummern als Inline-SVG aus den Vorlagen.
- **Übersetzung:** Alle festen Texte (Etiketten, „Springe zu“, „Lohnt sich das?“-Vorschläge, Platzhalter-Fragen) sind englische Strings mit deutscher Übersetzung in `languages/` (de_DE, en_GB).

## Kartenformat der Touren (Ergänzung zu C4)

Die Tour-Karten aus Travelworker bekommen dasselbe Markup wie die Hotel-Karten, damit beide gleich aussehen:

- Bild
- Kategorie
- Marke
- Titel
- Text
- Fakten: Dauer, Treffpunkt, Sprache, Niveau. Felder ohne Wert entfallen.
- „ab … pro Person“
- Knopf „Tour ansehen*“

Die Klassen lauten `et-rz-card`, `et-rz-card__media`, `et-rz-card__facts` usw. Die Vertragsdatei aus C4 übernimmt diese Liste; der Golden-Test in C6 prüft sie. Ohne Bilderlaubnis (O11) entfällt `__media`, die Karte bleibt sonst gleich.

## Tests (PHPUnit mit Stubs, wie bisher)

- **Bereinigung:**
  - jedes neue Feld: Grenzen, erlaubte Tags, URL-Schema, Bild-ID ohne Anhang
  - verschachtelte Listen mit fehlenden Schlüsseln
- **Abschnitte:**
  - leeres Feld → kein HTML
  - gefülltes Feld → erwartetes Markup (Golden-Strings für Kacheln, Monatsabschnitt, Hotel-Karte, Plan B)
- **Springe zu:** enthält genau die ausgegebenen Abschnitte, in Reihenfolge.
- **D69:** Spalte „Sonne“ fehlt bei `null`, erscheint bei Werten.
- **Diagramm:** Punkte und Balken für 12 Monate. Fehlt ein Wert, fehlt dieser Punkt, und das SVG bleibt gültig.
- **Platzhalter:**
  - ohne Bearbeitungsrecht nie im HTML
  - mit Recht sichtbar und `DONOTCACHEPAGE` gesetzt
- **Affiliate-Links:** `rel` gesetzt, Hinweis erscheint nur mit Link.
- **Weiterlesen und Jahreszeiten-Karten:** nur veröffentlichte Geschwister.
- **Hotels:** ohne Zeilen → Stay22-Filter wird aufgerufen; mit Zeilen nicht.
- **Regression:** Die bestehenden 178 Tests laufen weiter.

Abnahme:

- Screenshots der lokalen Korfu-Entwürfe (DE und EN, Desktop und Mobil) neben den Vorlagen.
- Ich fülle die Felder lokal mit den Texten aus den Vorlagen.

## Aufgaben

1. **B9.1 Felder:** Registrierung, Bereinigung, Tests.
2. **B9.2 Meta-Box:** Gruppen, verschachtelte Zeilen, `wp.media`, Hilfe aus den Daten.
3. **B9.3 Kopf:** Navigation oben, Meta-Zeile, Urteil, Kacheln, Springe zu, Platzhalter, Titelbild.
4. **B9.4 Klima:** Monatsübersicht, SVG-Diagramm, Tabellen, Saison-Wettertabelle, D69.
5. **B9.5 Monatsabschnitte.**
6. **B9.6 Redaktionelle Abschnitte und Angebote:** Jahreszeiten-Karten, Reiseart, Regionen, Plan B, Thema, Packliste, Hotels, Touren-Rahmen, Weiterlesen, Affiliate-Hinweis.
7. **B9.7 CSS, Schrift, Übersetzungen.**
8. **B9.8 Abnahme:** Testinhalte lokal, Screenshots, Vergleich mit den Vorlagen.

Danach geht es weiter mit Teil C (C2 ff.). C4 baut die Karten im Format oben.

## Nicht im Umfang

- Temperaturkorrektur (D68, B8)
- Quelle für Sonnenstunden (T2)
- Englische Vorlagen: Das Layout gilt für beide Sprachen. Die Texte pflegt die Redaktion je Blog.
- Header und Navigation des Themes: Die Vorlage zeigt sie nur zur Orientierung.

## Offene Punkte

- **O12:** Ein Mitautor (`et_coauthor`) reicht für „Susanne und Patrick“. Mehr als zwei Autoren sind nicht vorgesehen.
- **O13:** Soll „Zuletzt geprüft“ ohne `et_reviewed_at` das Änderungsdatum zeigen, oder die Zeile weglassen? Vorschlag: Änderungsdatum.

## Plan-Review B9 (/plan-eng-review, 13.12.2026)

Ziel des Reviews: dieser Plan (`docs/superpowers/specs/2026-12-13-reisezeit-design-umsetzung.md`), Auswahl B. /office-hours übersprungen (Antwort Patrick).

**Scope record:** feature answers: keine Kürzung vorgeschlagen; structure: B Smaller arrangement (D71, Antwort Patrick 13.12.2026); accepted scope: Umfang wie im Plan, Dateien: `render.php` behält die Datenabschnitte (Klimatabellen, Diagramm, Ampel, Navigation, FAQ), neu `inc/reisezeit/render-editorial.php` (alle Redaktionsabschnitte), neu `inc/reisezeit/fields.php` (Registrierung und Bereinigung aus `meta-box.php`); pending remedies: S1, S2.

### Scope-Befunde

1. S1 [CRITICAL] (confidence: 9/10) `docs/superpowers/specs/2026-12-09-reisezeit-design.md:151` — „**Anzeige der Perioden (D20, Patrick 10.12.2026):** Hauptwerte auf den Seiten sind die letzten 5 Jahre (`recent`), 1991–2020 steht als „langjähriges Mittel“ zum Vergleich daneben“. Die Vorlagen und dieser Plan („Meta-Zeile … Klimadaten 1991–2020“, Tabellen mit einem Wert je Zelle) zeigen nur 1991–2020. Der Plan widerspricht D20. Reviewer Claude.
2. S2 [INFORMATIONAL] (confidence: 8/10) `inc/reisezeit/render.php:216-245` (`eniky_rz_rating`: Wetter „Good/Changeable/Poor“, Baden „Good/Cool/Too cold“, Andrang aus `ruhig/mittel/voll`) und `app/Enums/Crowds.php`. Die Vorlage zeigt Wetter und Baden als „gut/mittel/schwach“ und den Andrang als freien Text („sehr ruhig“, „ruhig, Ostern voller“, „sehr voll“). Reviewer Claude.
3. S3 [INFORMATIONAL] (confidence: 8/10) `docs/superpowers/specs/2026-12-09-reisezeit-design.md:358` — „Plugin zeigt die Spanne pro Saison im Methodik-Block“ (R4/D6). Der Plan löst den Methodik-Block auf. Faktische Korrektur ohne Verhaltensänderung: Die Quellenzeile unter der Klimatabelle übernimmt die Spanne `recent` je Saison (z. B. „letzte 5 Jahre: 2021–2025, Herbst 2022–2026“) und die Copernicus-Attribution. Kein neuer Entscheid nötig, Text im Plan unter „Darstellung“ ergänzt.
4. S4 Kein Befund: WP Rocket cacht angemeldete Nutzer nicht (`cache_logged_user=0`, gemessen lokal 13.12.2026). `DONOTCACHEPAGE` bleibt als zweite Sicherung.

## Decision ledger

### R1: Perioden in Tabellen, Diagramm und Meta-Zeile (S1)
Finding: S1, CRITICAL, confidence 9/10, `2026-12-09-reisezeit-design.md:151`, Reviewer Claude
Plan baseline: D20 (Patrick 10.12.2026): Hauptwerte `recent` (letzte 5 Jahre), 1991–2020 als „langjähriges Mittel“ daneben. Plan B9 (Entwurf): nur 1991–2020 wie in den Vorlagen.
Runtime evidence: Die bestehende Klimatabelle gibt beide Werte aus (`et-rz-climate__recent` und `et-rz-climate__normal` je Zelle, 60× in der Übersicht, lokal gerendert 13.12.2026).
Comparison grid:
| Choice | Current | A | B | C |
|---|---|---|---|---|
| R1 Hauptwert | D20: recent, 1991–2020 daneben | recent groß, 1991–2020 klein darunter in Tabellen; Diagramm: recent durchgezogen, Tag 1991–2020 gestrichelt; Meta-Zeile „Klimadaten 2021–2025 · Mittel 1991–2020“ | nur 1991–2020 wie Vorlage; recent nur in der Quellenzeile (D20 wird aufgehoben) | 1991–2020 groß, recent klein darunter (D20 umgedreht) |
| Struktur D71 | B approved | unverändert | unverändert | unverändert |
| R2 Ampel-Texte | pending | pending | pending | pending |
Question D72:
D72 — Welche Klimawerte zeigen die neuen Tabellen und das Diagramm? Project: eniky-travel, Plan B9 „Vom Design zur Datenquelle“. ELI10: Du hast am 10.12. entschieden (D20): Hauptwert sind die letzten 5 Jahre, das Mittel 1991–2020 steht klein daneben. Die neuen Vorlagen zeigen nur 1991–2020 mit einem Wert je Zelle. Stakes: Was Leser als „typisches Wetter“ sehen; die letzten Jahre sind auf Korfu z. B. im November deutlich nasser (2025: 532 mm). Recommendation: A because D20 deine ausdrückliche Entscheidung ist und das Design sie mit einer zweiten kleinen Zeile je Zelle tragen kann. Pros / cons: ✅ A: aktuell für Reisende, D20 bleibt ❌ A: Tabellen etwas voller als in der Vorlage. ✅ B: exakt wie die Vorlage ❌ B: hebt D20 auf, Ausreißer der letzten Jahre fallen weg. ✅ C: Vorlage plus Vergleich ❌ C: dreht D20 um. Net: A. Completeness: A 10/10, B 7/10, C 9/10.
Header: Perioden
Options:
A) D20 behalten (recommended)
Hauptwert letzte 5 Jahre, 1991–2020 klein darunter; Diagramm recent durchgezogen, 1991–2020 gestrichelt; Meta-Zeile nennt beide. CC ca. 20 min mehr, Risiko gering.
B) Wie Vorlage
Nur 1991–2020 in Tabellen, Diagramm und Meta-Zeile; recent nur in der Quellenzeile. Hebt D20 auf. CC kleiner, Tests für recent entfallen.
C) Umgedreht
1991–2020 groß, letzte 5 Jahre klein darunter. Ändert D20. CC wie A.

State: approved
Actual answer: A) D20 behalten (recommended), Antwort Patrick 13.12.2026 (D72)
Accepted scope: Hauptwert letzte 5 Jahre (`recent`), 1991–2020 klein darunter in allen Klimatabellen (Übersicht und Saison-Wettertabelle, auch an den Balken); Diagramm: recent durchgezogen, Tag 1991–2020 gestrichelt; Meta-Zeile „Klimadaten <Spanne recent> · Mittel 1991–2020“; Tests: beide Werte je Zelle, Monat ohne recent-Wert zeigt nur das Mittel.
History: —

### R2: Texte der Monatsampel und Andrang (S2)
Finding: S2, INFORMATIONAL, confidence 8/10, `inc/reisezeit/render.php:216-245`, `app/Enums/Crowds.php`, Reviewer Claude
Plan baseline: Plan B9: Ampel aus den Daten (`months`), Texte unverändert. Bestehend: Wetter „Gut/Wechselhaft/Schlecht“, Baden „Gut/Frisch/Zu kalt“, Andrang aus Enum `ruhig/mittel/voll`.
Runtime evidence: Korfu hat lokal noch keine Monatswerte (`months` leer, 13.12.2026); Texte aus `eniky_rz_rating`.
Comparison grid:
| Choice | Current | A | B | C |
|---|---|---|---|---|
| R2 Ampel-Texte | Gut/Wechselhaft/Schlecht, Gut/Frisch/Zu kalt, ruhig/mittel/voll | Wetter und Baden „gut/mittel/schwach“ (EN good/fair/poor); Andrang: Farbe und Text aus dem Enum, neues Monatsfeld `crowds_note` ersetzt nur den Text (z. B. „ruhig, Ostern voller“) | unverändert | Andrang nur als freier Text aus WordPress, Enum aus Travelworker wird nicht angezeigt |
| R1 Perioden | approved A (D72) | unverändert | unverändert | unverändert |
| D71 Struktur | approved B | unverändert | unverändert | unverändert |
Question D73:
D73 — Welche Texte zeigt die Monatsampel? Project: eniky-travel, `inc/reisezeit/render.php:216`. ELI10: Die Ampel kommt aus Travelworker (grün/gelb/rot je Monat für Wetter und Baden, Andrang ruhig/mittel/voll). Heute steht dort „Gut/Wechselhaft/Schlecht“ und „Gut/Frisch/Zu kalt“. Die Vorlage schreibt überall „gut/mittel/schwach“ und beim Andrang freie Texte wie „ruhig, Ostern voller“. Stakes: Lesbarkeit der Tabelle; keine Datenänderung. Recommendation: A because es die Vorlage trifft und die Farbe weiter aus den Daten kommt, nur der Text wird präziser. Pros / cons: ✅ A: wie Vorlage, Sonderfälle wie Ostern möglich ❌ A: ein Feld mehr je Monat. ✅ B: keine Arbeit ❌ B: weicht von der Vorlage ab. ✅ C: volle Freiheit ❌ C: Andrang aus Travelworker liegt brach, zwei Quellen für dasselbe. Net: A. Completeness: A 10/10, B 6/10, C 7/10.
Header: Ampel-Texte
Options:
A) Wie Vorlage + Notiz (recommended)
Wetter/Baden „gut/mittel/schwach“; Andrang aus Enum, optionales Monatsfeld `crowds_note` ersetzt nur den Text, Farbe bleibt. Tests für beide Fälle. CC ca. 10 min, Risiko gering.
B) Unverändert
Bisherige Texte bleiben, kein neues Feld. Weicht von der Vorlage ab.
C) Andrang frei
Andrang nur als Text aus WordPress, Enum aus Travelworker wird ignoriert. Zwei Quellen für denselben Wert.

State: approved
Actual answer: A) Wie Vorlage + Notiz (recommended), Antwort Patrick 13.12.2026 (D73)
Accepted scope: Wetter und Baden „gut/mittel/schwach“ (EN „good/fair/poor“) aus green/yellow/red; Andrang: Farbe und Text aus dem Enum, neues Monatsfeld `et_months[m][crowds_note]` ersetzt nur den Text; Tests: Text aus Enum ohne Notiz, Notiz statt Text mit gleicher Farbe, unbekannter Wert „–“.
History: —

### Section 1–4 Befunde

Architektur:
- A1 [INFORMATIONAL] (confidence: 8/10) Plan „Darstellung“: Ein Abschnitt hat vier Stellen, die zusammenpassen müssen: Feldregistrierung (`fields.php`), Formular (`meta-box.php`), Ausgabe-Reihenfolge und Sprungmarken. Wer eine Stelle ändert, sieht die anderen nicht (Red Flag 8, hand-synced list). Heute schon doppelt: `meta-box.php:54-90` registriert Felder, `meta-box.php:226-335` baut das Formular von Hand. → R3 (Feldschema), R4 (Abschnittsliste).
- A2 [INFORMATIONAL] (confidence: 7/10) Kartenformat Touren: Markup entsteht in Travelworker (C4), CSS in eniky-travel. Absicherung über die Vertragsdatei aus C4 und den Golden-Test in C6 ist im Plan genannt; kein weiterer Entscheid.
- A3 Kein Befund Sicherheit: Textfelder mit `wp_kses` (Liste), URLs `esc_url_raw` nur http/https, Platzhalter nur mit `edit_post`, Auth-Callback aus B4.
- Zwei Formen (design-twice): Form 1 = Plan (Funktionen je Feld und Abschnitt, von Hand verdrahtet). Form 2 = ein Feldschema und eine Abschnittsliste je Seitentyp, aus denen Registrierung, Bereinigung, Formular, Ausgabe und Sprungmarken abgeleitet werden. Form 2 verbirgt mehr hinter weniger (eine Liste statt vier), Wahl über R3/R4.

Codequalität:
- Q1 [INFORMATIONAL] (confidence: 9/10) `render.php:317` gibt `et_months[m][comment]` heute in den Monatsabschnitten aus; der Plan macht daraus den kurzen Tabellenkommentar. Faktische Korrektur, keine veröffentlichten Inhalte; Test der Monatsabschnitte wird angepasst (R5).

Tests:
- T1 [CRITICAL] (confidence: 9/10) Umbau bestehender Ausgaben (Reihenfolge, Navigation oben, Methodik-Block aufgelöst, Ampel-Texte, Monatsabschnitte) ohne festgelegten Regressionsvertrag. → R5.

Performance:
- P1 [INFORMATIONAL] (confidence: 8/10) `render.php:593` lädt die Geschwister-Seiten in `eniky_rz_render_navigation`. Der Plan braucht sie dreimal (Navigation oben, Jahreszeiten-Karten, Weiterlesen): drei gleiche `get_posts` je Seitenaufruf ohne Cache-Treffer [geschätzt: 3 Abfragen statt 1, nur bei Cache-Miss von WP Rocket]. → R6.

### R3: Feldschema für Registrierung, Bereinigung und Formular (A1)
Finding: A1, INFORMATIONAL, confidence 8/10, `meta-box.php:54-90`/`226-335`, Reviewer Claude
Plan baseline: Plan B9: `fields.php` mit Registrierung und Bereinigung je Feld, `meta-box.php` mit Formular je Feld (D71 B).
Runtime evidence: B4 hat Registrierung und Formular getrennt von Hand (8 Felder); B9 bringt 13 neue Felder dazu.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R3 Feldschema | je Feld von Hand | ein Array `eniky_rz_field_schema()` beschreibt jedes Feld (Typ, Zeilen, Unterfelder, Grenze, Seitentyp, Etikett); Registrierung, eine generische Bereinigung `eniky_rz_sanitize_rows()` und das Formular werden daraus erzeugt; bestehende 8 Felder ziehen um | je Feld eigene Bereinigung und eigenes Formular-Markup wie in B4 |
| D71 Struktur | B approved | unverändert (Schema in `fields.php`) | unverändert |
| R4 Abschnittsliste | pending | pending | pending |
Question D74:
D74 — Sollen alle Redaktionsfelder aus einem Feldschema entstehen? Project: eniky-travel, `inc/reisezeit/meta-box.php:54`. ELI10: Heute ist jedes Feld zweimal von Hand geschrieben: einmal für das Speichern, einmal für das Formular. Mit 13 neuen Feldern (Listen mit Unterfeldern) würde das rund 20 Stellen ergeben, die zusammenpassen müssen. Ein Schema beschreibt jedes Feld einmal; Speichern, Bereinigen und Formular folgen daraus. Stakes: Fehler wie „Feld im Formular, aber beim Speichern verworfen“ werden unmöglich. Recommendation: A because ein Feld dann an genau einer Stelle steht und die Bereinigung einmal gut getestet wird statt 13-mal. Pros / cons: ✅ A: eine Stelle je Feld, ein Bereinigungstest für alle Typen ❌ A: die 8 bestehenden Felder ziehen um (Tests aus B4 laufen weiter). ✅ B: nichts Neues zu lernen ❌ B: ca. 13 Bereiniger und 13 Formularteile von Hand [geschätzt]. Net: A, geschätzt −300 bis −500 Zeilen gegenüber B. Completeness: A 10/10, B 8/10.
Header: Feldschema
Options:
A) Feldschema (recommended)
Ein Schema in fields.php; Registrierung, generische Bereinigung und Formular daraus; bestehende Felder ziehen um. CC ca. 30 min mehr am Anfang, weniger danach; Risiko gering, B4-Tests bleiben.
B) Von Hand je Feld
Wie B4 weiter: eigene Bereinigung und eigenes Formular je Feld. Mehr Code, mehr Stellen zum Abgleichen.

State: approved
Actual answer: A) Feldschema (recommended), Antwort Patrick 13.12.2026 (D74)
Accepted scope: `eniky_rz_field_schema()` in `fields.php` beschreibt jedes Feld (Typ, Zeilen, Unterfelder, Grenze, Seitentyp, Etikett); Registrierung, generische Bereinigung `eniky_rz_sanitize_rows()` und Formular werden daraus erzeugt; die 8 Felder aus B4 ziehen um; Tests: Bereinigung je Feldtyp und Grenze, Schema-Felder = registrierte Meta = Formularnamen.
History: —

### R4: Abschnittsliste für Ausgabe und Sprungmarken (A1)
Finding: A1, INFORMATIONAL, confidence 8/10, Plan „Springe zu: Auto, aus den Abschnitten, die tatsächlich ausgegeben werden“, Reviewer Claude
Plan baseline: Plan B9: Sprungmarken aus den ausgegebenen Abschnitten; Umsetzung offen.
Runtime evidence: `render.php:40-56` verkettet Abschnitte von Hand in fester Reihenfolge.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R4 Abschnittsliste | Verkettung von Hand | `eniky_rz_sections( $page_type )` liefert je Seitentyp geordnet: ID (Anker), Sprungmarken-Text oder leer, Render-Funktion; Ausgabe läuft die Liste ab, Sprungmarken aus den nicht leeren Ergebnissen | Verkettung von Hand je Seitentyp, Sprungmarken als zweite Liste von Hand |
| R3 Feldschema | pending | pending | pending |
Question D75:
D75 — Sollen Reihenfolge und Sprungmarken aus einer Abschnittsliste kommen? Project: eniky-travel, `inc/reisezeit/render.php:40`. ELI10: „Springe zu“ soll nur Abschnitte zeigen, die wirklich auf der Seite stehen. Steht die Reihenfolge an zwei Stellen (Ausgabe und Sprungmarken), zeigt ein Link irgendwann ins Leere. Eine Liste je Seitentyp legt beides fest. Stakes: tote Sprungmarken bei leeren Feldern. Recommendation: A because Anker und Ausgabe dann nie auseinanderlaufen können. Pros / cons: ✅ A: eine Liste, testbar (Sprungmarken = ausgegebene Abschnitte) ❌ A: kleine Umstellung von render.php. ✅ B: direkter Code ❌ B: zwei Listen von Hand. Net: A. Completeness: A 10/10, B 7/10.
Header: Abschnitte
Options:
A) Abschnittsliste (recommended)
Eine Liste je Seitentyp (ID, Sprungtext, Render-Funktion); Ausgabe und Sprungmarken daraus; Test, dass jede Sprungmarke einen Anker hat. CC ca. 15 min, Risiko gering.
B) Von Hand
Reihenfolge und Sprungmarken getrennt von Hand. Weniger Umbau, Risiko toter Links.

State: approved
Actual answer: A) Abschnittsliste (recommended), Antwort Patrick 13.12.2026 (D75)
Accepted scope: `eniky_rz_sections( $page_type )` liefert geordnet ID, Sprungtext, Render-Funktion; Ausgabe und Sprungmarken daraus; Test: jede Sprungmarke hat einen Anker, leere Abschnitte erscheinen in keiner der beiden.
History: —

### R5: Regressionsvertrag für den Umbau (T1)
Finding: T1, CRITICAL, confidence 9/10, `render.php:40-56`, Tests `tests/` (178 Tests, B2–B7), Reviewer Claude
Plan baseline: Plan B9 „Tests“: „Die bestehenden 178 Tests laufen weiter.“ Ohne Liste, was bleiben muss und was sich bewusst ändert.
Runtime evidence: B7-Tests decken FAQPage-JSON-LD, Breadcrumb, hreflang, Stay22-Link, Navigation (nur veröffentlichte Geschwister) und Autorenbox-Besuche ab (Ledger B6+B7, 178 Tests grün).
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R5 Regressionsvertrag | keiner | Bleibt gleich (Tests unverändert grün): FAQPage-JSON-LD aus `et_faq`, Breadcrumb, hreflang, Permalinks, Stay22-Link-Aufbau und Kampagnen-ID, nur veröffentlichte Geschwister, Autorenbox mit Besuchen, Cache-Purge, Seiten ohne Ort/Saison zeigen nichts. Bewusst geändert (Tests angepasst, alte Erwartung im Commit genannt): Reihenfolge/Navigation oben, Methodik-Block → Quellenzeile, Ampel-Texte (D73), `comment` → Tabellenkommentar. Abnahme: kein bestehender Test wird gelöscht, nur angepasst. | nur „alle Tests grün“ ohne Liste |
Question D76:
D76 — Was muss beim Umbau gleich bleiben, und was darf sich bewusst ändern? Project: eniky-travel, Tests aus B2–B7. ELI10: Der Umbau verschiebt viele bestehende Ausgaben. Damit dabei nichts nebenbei kaputtgeht (z. B. FAQ-Daten für Google oder der Stay22-Link), lege ich vorher fest, welche Tests unverändert grün bleiben müssen und welche ich bewusst anpasse. Stakes: unbemerkte SEO- oder Affiliate-Verluste. Recommendation: A because ein ausdrücklicher Vertrag jede Testanpassung begründbar macht. Pros / cons: ✅ A: klare Grenze, jede Änderung erklärt ❌ A: etwas Schreibarbeit. ✅ B: weniger Text ❌ B: angepasste Tests können Verluste verdecken. Net: A. Completeness: A 10/10, B 6/10.
Header: Regression
Options:
A) Vertrag wie Liste (recommended)
Bleibt-gleich-Liste mit unveränderten Tests; Bewusst-geändert-Liste mit angepassten Tests und Begründung im Commit; kein Test wird gelöscht. CC ca. 10 min, Risiko gering.
B) Nur alles grün
Keine Liste; Tests werden nach Bedarf angepasst.

State: approved
Actual answer: A) Vertrag wie Liste (recommended), Antwort Patrick 13.12.2026 (D76)
Accepted scope: Bleibt gleich (Tests unverändert grün): FAQPage-JSON-LD aus `et_faq`, Breadcrumb, hreflang, Permalinks, Stay22-Link und Kampagnen-ID, nur veröffentlichte Geschwister, Autorenbox mit Besuchen, Cache-Purge, Seiten ohne Ort/Saison zeigen nichts. Bewusst geändert (Tests angepasst, alte Erwartung im Commit genannt): Reihenfolge/Navigation oben, Methodik-Block → Quellenzeile, Ampel-Texte (D73), `comment` → Tabellenkommentar. Kein bestehender Test wird gelöscht.
History: —

### R6: Geschwister-Seiten einmal je Aufruf laden (P1)
Finding: P1, INFORMATIONAL, confidence 8/10, `render.php:593`, Reviewer Claude
Plan baseline: Plan B9: Navigation oben, Jahreszeiten-Karten und Weiterlesen nutzen die Geschwister; Laden nicht festgelegt.
Runtime evidence: eine `get_posts`-Abfrage je Aufruf heute (`render.php:593`).
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R6 Geschwister laden | 1 Abfrage (nur Navigation) | Hilfsfunktion `eniky_rz_sibling_pages( $post_id )` mit statischem Speicher je Anfrage, alle drei Abschnitte nutzen sie; Test: ein Aufruf liefert dieselbe Liste für alle drei | jede Funktion fragt selbst (3 Abfragen) |
Question D77:
D77 — Sollen Navigation, Jahreszeiten-Karten und Weiterlesen die Geschwister-Seiten gemeinsam laden? Project: eniky-travel, `inc/reisezeit/render.php:593`. ELI10: Drei Abschnitte brauchen dieselbe Liste der anderen Seiten desselben Orts. Statt dreimal die Datenbank zu fragen, fragt eine Hilfsfunktion einmal und merkt sich das Ergebnis für diesen Seitenaufruf. Stakes: gering, nur bei Aufrufen ohne Seiten-Cache. Recommendation: A because es zugleich garantiert, dass alle drei Abschnitte dieselben Seiten zeigen. Pros / cons: ✅ A: 1 statt 3 Abfragen, einheitliche Liste ❌ A: statischer Speicher muss in Tests zurückgesetzt werden. ✅ B: nichts Neues ❌ B: drei Abfragen, Listen können auseinanderlaufen. Net: A. Completeness: A 10/10, B 8/10.
Header: Geschwister
Options:
A) Einmal laden (recommended)
Eine Hilfsfunktion mit Speicher je Anfrage für alle drei Abschnitte; Test auf gleiche Liste. CC ca. 5 min, Risiko gering.
B) Je Abschnitt
Jede Funktion fragt selbst; 3 Abfragen je Aufruf ohne Seiten-Cache.

State: approved
Actual answer: A) Einmal laden (recommended), Antwort Patrick 13.12.2026 (D77)
Accepted scope: `eniky_rz_sibling_pages( $post_id )` mit statischem Speicher je Anfrage für Navigation, Jahreszeiten-Karten und Weiterlesen; Test: gleiche Liste für alle drei, Reset-Funktion für Tests.
History: —

Approval readiness: PASS (R1 D72, R2 D73, R3 D74, R4 D75, R5 D76, R6 D77; Struktur D71; jeweils Antwort Patrick 13.12.2026)

### Reality rows

| premise | claim | file:line receipt | verdict |
|---|---|---|---|
| render.php ist groß | 687 Zeilen | `wc -l inc/reisezeit/render.php` (13.12.2026) | true |
| Theme-Schriften passen | Lora, Alegreya Sans | `essence-pro/*.css` font-family (13.12.2026) | true |
| Beitragsbild doppelt? | Theme gibt es im Inhalt nicht aus | `essence-pro/functions.php:484` `remove_action('genesis_entry_content', 'genesis_do_post_image', 8)` | true, Prüfung in B9.3 entfällt; Titelbild gibt das Plugin aus |
| Sonnenstunden fehlen | `sunshine_h` null | `am_get_travel_place('korfu')` lokal | true |
| Temperaturabstand | Juli 26,3/22,4 °C | `am_get_travel_place('korfu')` lokal | true (D68) |
| WP Rocket cacht Angemeldete nicht | `cache_logged_user=0` | `wp option get wp_rocket_settings` lokal | true |
| render-editorial.php 600–800 Zeilen | Schätzung | — | unverified |

- REALITY: premise-table finding 6 belegt, unverified=1 (Zeilenschätzung) `inc/reisezeit/render.php:1`
- REALITY: already-done pass `git log origin/main --since=2026-12-12` in eniky-travel: 0 Treffer `inc/reisezeit/render.php:40`
- REALITY: surface-check pass `wp.media`, `DONOTCACHEPAGE`, `wp_kses`, `esc_url_raw`, `get_posts` sind WordPress/WP-Rocket-Kern `inc/reisezeit/render.php:593`
- REALITY: binding-decisions finding D20 widersprochen, per D72 beibehalten `docs/superpowers/specs/2026-12-09-reisezeit-design.md:151`
- REALITY: numbers pass Zeilen- und Abfragezahlen als [geschätzt] oder gemessen markiert `inc/reisezeit/render.php:593`
- REALITY: deferred-asks pass kein verlinktes Issue; Vorlagen vollständig abgebildet, Ausnahmen unter „Nicht im Umfang“ `docs/superpowers/specs/2026-12-13-reisezeit-design-umsetzung.md:1`
- REALITY: pr-count pass ein PR in eniky-travel (keine ship-policy, Standard 1) `docs/superpowers/specs/2026-12-13-reisezeit-design-umsetzung.md:1`

### Testabdeckung (Diagramm)

```
CODE PATHS                                              USER FLOWS
[+] fields.php                                          [+] Redaktion pflegt Seite
  ├── eniky_rz_field_schema()  [GAP] Schema=Meta=Form     ├── [GAP] Speichern → Ausgabe Ende zu Ende
  └── eniky_rz_sanitize_rows() [GAP] Typen, Grenzen,      ├── [GAP] [→E2E] (browser) Zeilen +/−/verschieben
                               URL-Schema, Bild-ID        └── [GAP] [→E2E] (browser) wp.media Bild wählen
[+] render.php (Daten)                                  [+] Besucher
  ├── Klimatabelle   [★★★ TESTED B5] → anpassen D72      ├── [GAP] Springe zu → Anker
  ├── Diagramm SVG   [GAP] 12 Monate, Lücken              ├── [GAP] FAQ-Akkordeon ohne JS
  ├── Ampel          [★★ TESTED B5] → anpassen D73        └── [GAP] [→E2E] (browser) Mobil 375 px
  ├── Sonne D69      [GAP] null/Werte                   [+] Fehler/Leer
  └── sibling_pages  [GAP] einmal, nur publish            ├── [GAP] alle Felder leer → keine Abschnitte
[+] render-editorial.php                                  ├── [GAP] Touren-Einleitung ohne Karten
  ├── sections()     [GAP] Anker = Sprungmarken           └── [GAP] Platzhalter nie für Besucher
  ├── Abschnitte     [GAP] leer → '', gefüllt → Golden
  ├── Hotels/Stay22  [GAP] Rückfall D70
  └── Affiliate      [GAP] rel + Hinweis
[+] Bestand B2–B7    [★★★ TESTED] Vertrag D76 unverändert

COVERAGE: 3/24 Pfade heute getestet | GAPS: 21 (3 Browser-Abnahme in B9.8/QA)
```

Testplan: `~/.gstack/projects/patjun-ENIKY__travelworker/patrick-feature-travel-seasons-eng-review-test-plan-20261213-113722.md`.

### NOT in scope
- Temperaturkorrektur (D68): kommt in B8, betrifft Travelworker.
- Quelle für Sonnenstunden: TODO in TODOS.md besteht.
- Gutenberg-Blöcke: durch D67 abgelehnt.
- Theme-Header/Navigation: nicht Teil der Seite.

### What already exists
- Wiederverwendet: `eniky_rz_render_climate_table`, `eniky_rz_render_month_ratings`, `eniky_rz_rating`, `eniky_rz_render_faq` + FAQPage aus B7, Autorenbox mit `eniky_author_box_extra`, Stay22-Filter `eniky_rz_hotel_html`, Touren-Filter `eniky_rz_tours_html`, Meta-Box-JS aus B4 (wird verallgemeinert), Cache-Purge aus B7.
- Neu gebaut: Feldschema, Abschnittsliste, Redaktionsabschnitte, SVG-Diagramm, CSS.

### Failure modes
| Pfad | Fehler in Produktion | Test | Fehlerbehandlung | sichtbar? |
|---|---|---|---|---|
| Platzhalter | Notiz erscheint öffentlich | ja (Rechte) | `edit_post` + `DONOTCACHEPAGE` | – |
| Affiliate-URL | `javascript:`-Link | ja | `esc_url_raw` http/https | – |
| Diagramm | fehlender Monatswert → kaputtes SVG | ja | Punkt auslassen | – |
| Touren | Teil C liefert nichts | ja | Abschnitt entfällt | ja, leer statt kaputt |
| Klimadaten fehlen (`am_get_travel_place` null) | Datenabschnitte leer | bestehend B5 | Abschnitte entfallen | ja |

Kritische Lücken: 0.

### Parallelisierung
Sequential implementation, no parallelization opportunity (ein Modul `eniky-travel/inc/reisezeit`, Aufgaben bauen aufeinander auf).

### Implementation Tasks
Synthesized from this review's findings. Each task derives from a specific finding above.

- [ ] **B9.1 (P1, human: ~1 Tag / CC: ~40min)** — eniky-travel — Feldschema, Registrierung, generische Bereinigung, B4-Felder umziehen
  - Surfaced by: Architektur A1 / D74, D73
  - Files: `inc/reisezeit/fields.php`, `inc/reisezeit/meta-box.php`, `tests/`
  - Verify: `vendor/bin/phpunit`
- [ ] **B9.2 (P1, human: ~1 Tag / CC: ~40min)** — eniky-travel — Meta-Box aus dem Schema
  - Surfaced by: D67, D74
  - Files: `inc/reisezeit/meta-box.php`, `assets/js/reisezeit-meta-box.js`
  - Verify: phpunit + Browser-Check in B9.8
- [ ] **B9.3 (P1, human: ~1 Tag / CC: ~40min)** — eniky-travel — Abschnittsliste, Kopf, Geschwister-Hilfe
  - Surfaced by: A1 / D75, P1 / D77, D72
  - Files: `inc/reisezeit/render.php`, `inc/reisezeit/render-editorial.php`, `inc/reisezeit/placement.php`
  - Verify: `vendor/bin/phpunit`
- [ ] **B9.4 (P1, human: ~1 Tag / CC: ~45min)** — eniky-travel — Klimaabschnitte nach D72/D73/D69, Quellenzeile S3
  - Surfaced by: S1, S2, S3
  - Files: `inc/reisezeit/render.php`
  - Verify: `vendor/bin/phpunit`
- [ ] **B9.5 (P1, human: ~4h / CC: ~20min)** — eniky-travel — Monatsabschnitte
  - Surfaced by: Q1
  - Files: `inc/reisezeit/render-editorial.php`
  - Verify: `vendor/bin/phpunit`
- [ ] **B9.6 (P1, human: ~1 Tag / CC: ~40min)** — eniky-travel — Redaktionsabschnitte, Hotels mit Stay22-Rückfall, Touren-Rahmen, Affiliate-Hinweis
  - Surfaced by: D70, Testplan Edge Cases
  - Files: `inc/reisezeit/render-editorial.php`
  - Verify: `vendor/bin/phpunit`
- [ ] **B9.7 (P1, human: ~1 Tag / CC: ~40min)** — eniky-travel — CSS, Schrift lokal, Übersetzungen
  - Surfaced by: Plan B9.7
  - Files: `assets/css/reisezeit.css`, `assets/fonts/`, `languages/`
  - Verify: Screenshots
- [ ] **B9.8 (P1, human: ~4h / CC: ~20min)** — eniky-travel — Regressionsvertrag, Testinhalte, Screenshots DE/EN Desktop/Mobil
  - Surfaced by: T1 / D76
  - Files: `tests/`
  - Verify: `vendor/bin/phpunit` + Screenshots neben den Vorlagen

Weiter offen aus früheren Reviews: B8, C2–C8 (mitgeführt in der Aufgabenliste).

### Completion summary
- Step 0: Scope Challenge — scope accepted as-is (Struktur kleiner per D71)
- Reality rows: 7/7 applicable rows emitted, 1 unverified premise
- Architecture Review: 2 issues found (A1, A2)
- Code Quality Review: 1 issue found (Q1)
- Test Review: diagram produced, 21 gaps identified (alle im Plan durch Tests abgedeckt)
- Performance Review: 1 issue found (P1)
- NOT in scope: written
- What already exists: written
- TODOS.md updates: 0 items proposed (Temperatur in B8, Sonnenstunden schon in TODOS.md)
- Failure modes: 0 critical gaps flagged
- Unresolved decisions: 0 in this review
- Outside voice: codex, unavailable (Codex-CLI nicht installiert; Hintergrund-Agent für den Ersatz ist in diesem Host nicht erlaubt)
- Parallelization: 1 lane, 0 parallel / 1 sequential
- Lake Score: 7/7 = answers picking a 10/10 option / answers scored for Completeness

## GSTACK REVIEW REPORT

| Review | Trigger | Why | Runs | Status | Findings |
|--------|---------|-----|------|--------|----------|
| CEO Review | `/plan-ceo-review` | Scope & strategy | 0 | — | — |
| Outside Review | codex (`/plan-eng-review` outside voice) | Independent 2nd opinion | 1 | unavailable | Codex nicht installiert, kein Ersatz-Agent |
| Eng Review | `/plan-eng-review` | Architecture & tests (required) | 5 | issues_open | 5 issues, 0 critical gaps (alle entschieden: D71–D77) |
| Design Review | `/plan-design-review` | UI/UX gaps | 0 | — | — |
| DX Review | `/plan-devex-review` | Developer experience gaps | 0 | — | — |

**OUTSIDE COVERAGE:** codex, plan-review, unavailable, keine Befunde (keine Zweitmeinung gelaufen).
**VERDICT:** Eng Review mit allen Befunden entschieden (issues_open = abgebildete Arbeit, keine offenen Fragen); bereit zur Umsetzung nach Freigabe durch Patrick.
NO UNRESOLVED DECISIONS
