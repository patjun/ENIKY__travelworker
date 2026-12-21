# Reisezeit: Recherche importieren (Teil D)

Stand: 15.12.2026, Entwurf zur Freigabe. Baut auf dem Recherche-Prompt auf
(`resources/views/prompts/travel-season-research.blade.php`, `ResearchPromptBuilder`)
und auf dem Feldschema der Reisezeit-Seiten (eniky-travel, `inc/reisezeit/fields.php`,
D74).

## Ziel

Das Ergebnis der KI-Recherche soll ohne Abtippen in die Formulare kommen:

- Teil A, also Monatsbewertungen und Events, nach Travelworker zum Reisezeit-Ort.
- Teil B und C, die Redaktionsfelder, in die Meta-Box der jeweiligen Reisezeit-Seite.

Die Redaktion prüft weiter alles, bevor eine Seite veröffentlicht wird.

Anlass war die erste Recherche für Korfu am 15.12.2026. Das Material war gut, aber Fließtext
und Tabellen. Allein für die fünf deutschen Seiten wären mehrere hundert Werte abzutippen gewesen.

## Entscheidungen

- **D78 JSON neben dem Bericht** (Review D6: Texte stehen nur im JSON, der Bericht nennt je
  Feldschlüssel Quellen und Hinweise). Die KI liefert weiter den lesbaren Bericht mit Quellen und
  Hinweisen. Am Ende kommt ein Abschnitt „E. Import“ mit einem JSON-Block je Ziel dazu: einer
  für Travelworker (Teil A) und einer je Seite. Quellen stehen nur im Bericht, nie im JSON.
- **D79 Nur leere Felder füllen** (Patrick, 15.12.2026). Beide Importe überschreiben nichts,
  was schon Inhalt hat. Ein zweiter Import, etwa nach dem Nachliefern der Wassertemperatur,
  ergänzt nur, was fehlt. Soll ein Feld neu kommen, leert die Redaktion es vorher.
- **D80 Import in Travelworker für Teil A** (Patrick, 15.12.2026).
- **D81 Redaktionsfelder sind tabu** (ergänzt im Review: Schema-Kennzeichen `'import' => false`,
  dazu `et_hotels.rows` und Link-Beschriftungen, siehe R5-Nachtrag). Der Import schreibt nie:
  - Felder vom Typ `image`, `url` und `user`;
  - `experience` und `travel_date` an jeder Stelle;
  - `et_intro_experience`, `et_author_visits` und `et_campaign_id`.

  `et_further_reading` wird ebenfalls nicht importiert, weil jede Zeile eine URL braucht. Die
  Vorschläge der KI bleiben im Bericht. Die Regel wird aus dem Schema abgeleitet, nicht als
  zweite Liste gepflegt.
- **D82 Standardregeln mit begründeter Ausnahme** (Patrick, 19.12.2026, Review R1). Die
  Ampelregeln stehen im Prompt und gelten als Standard für alle Orte. Die KI darf für einen Monat
  abweichen, wenn der Ort es nahelegt (Ski-, Tropen-, Städteziel), und begründet jede Abweichung
  unter „Hinweise an die Redaktion“: Monat, Wert nach Regel, gewählter Wert, Grund. Die Regeln:
  - Wetter grün: Tag 18–30 °C, höchstens 6 Regentage und höchstens 80 mm.
  - Wetter rot: Tag unter 14 °C oder über 33 °C, mindestens 12 Regentage oder mindestens 150 mm.
  - Wetter gelb: alles dazwischen.
  - Baden: grün ab 23 °C Wasser, gelb 20–22,9 °C, rot unter 20 °C. Ohne Wasserwert bleibt
    das Feld offen.
  - Andrang: Anteil am Spitzenmonat einer belegten Monatsreihe (Passagiere oder
    Übernachtungen). Ruhig unter 25 %, mittel 25–74 %, voll ab 75 %.
- **D83 Lesertexte ohne Rohzahlen.** Passagier- und Übernachtungszahlen dienen der
  Begründung im Bericht. In Texte für Leser kommen sie nur als Verhältnis („rund halb so
  voll wie im August“) oder gar nicht.
  Weitere Regeln:
  - Höchstens 10 Events; eine Festwoche ist ein Event, nicht einer je Tag.
  - FAQ nur mit Fragen, die Reisende stellen.
  - HTML-Felder enthalten echtes `<strong>`, ohne Backslash.

## Formate

### Travelworker (Teil A)

```json
{
  "target": "travelworker",
  "place": "korfu",
  "year": 2027,
  "months": [
    { "month": 1, "weather": "red", "swim": "red", "crowds": "ruhig" }
  ],
  "events": [
    { "title_de": "Ostern auf Korfu", "title_en": "Orthodox Easter in Corfu",
      "start": "2027-04-24", "end": "2027-05-03" }
  ]
}
```

- `weather` und `swim` nehmen die Werte aus `TrafficLight` (`green`, `yellow`, `red`).
  `crowds` nimmt die Werte aus `Crowds` (`ruhig`, `mittel`, `voll`). Ein fehlender Wert
  bedeutet „offen“.
- Seit 1.5.0 hat jeder Ort alle 12 Monate, die drei Werte dürfen leer sein. Der Import setzt
  jeden Wert einzeln und nur, wo er noch leer ist (D79). An WordPress gehen nur Monate mit allen
  drei Werten. Kommt die Wassertemperatur später, füllt ein zweiter Import die offenen Baden-Werte.

### Reisezeit-Seite (Teil B oder C)

```json
{
  "target": "wordpress",
  "place": "korfu",
  "language": "de",
  "season": "autumn",
  "title": "Korfu im Herbst",
  "intro": "<p>…</p>",
  "fields": {
    "et_verdict": "…",
    "et_key_facts": [ { "label": "…", "value": "…", "note": "…" } ],
    "et_months": { "9": { "title": "…", "tags": [ { "text": "Baden", "tone": "yes" } ] } }
  }
}
```

- `season` ist `overview`, `spring`, `summer`, `autumn` oder `winter`. Das sind dieselben
  Werte wie `et_season`.
- `fields` folgt genau `eniky_rz_field_schema()`: dieselben Schlüssel, dieselbe Verschachtelung.
  Die Feldliste im Prompt bleibt von Hand gepflegt (Blade-Vorlage), weil das Schema im Plugin liegt.
  Abweichungen fallen beim Import auf: unbekannte Schlüssel stehen in der Meldung. Ändert sich das
  Schema, zieht der Prompt mit (siehe CLAUDE.md).
- `title` ist der Seitentitel; er wird nur beim Anlegen einer neuen Seite verwendet.
- `intro` ist der Editor-Inhalt, also die Einleitung.

## Umsetzung

### D1 Prompt (Travelworker)

- Der Abschnitt „E. Import“ verlangt die JSON-Blöcke im Format oben, je einen in einem eigenen
  Codeblock.
- Die Regeln D82 und D83 kommen in die Regeln des Prompts.
- Im Modal gibt es eine neue Checkbox „Teil A (Bewertungen und Events) abfragen“: bei Deutsch
  standardmäßig an, bei Englisch aus. So entsteht Teil A nicht doppelt.
- Tests in `ResearchPromptBuilderTest`: Import-Abschnitt mit und ohne Teil A, Regeln stehen drin,
  die Feldschlüssel je Seitentyp stimmen.

### D2 Import Teil A (Travelworker)

- Neue Aktion „Recherche importieren“ in der Gruppe „WordPress“ auf der Bearbeitungsseite des Orts.
  Die Gruppe heißt künftig „Recherche & WordPress“, weil Patrick die Benennung bemängelt hat.
- Das Modal hat ein Textfeld. Es nimmt den ganzen Abschnitt „E. Import“ oder einen einzelnen Block
  (Review R2). Eine Klasse `ResearchImporter` sucht den Block mit `target: travelworker` (keiner oder
  zwei: Fehler, nichts gespeichert), prüft und übernimmt:
  - `target` muss `travelworker` sein und `place` muss zum Ort passen, sonst Fehler, und es wird
    nichts gespeichert.
  - Monate: Jeder der drei Werte wird einzeln gesetzt, nur wenn er noch leer ist (D79). Alle 12
    Monate gibt es seit 1.5.0 schon.
  - Events: Es wird nur angelegt, was es mit gleichem Beginn und gleichem Titel (DE) noch nicht gibt.
  - Danach kommt eine Meldung mit den Zahlen: „8 Monate neu, 4 übersprungen (schon vorhanden),
    9 Events neu“.
- Das Senden an WordPress bleibt ein eigener Schritt, wie bisher.
- Tests:
  - Ein JSON mit Treffern wird übernommen.
  - Vorhandene Monate bleiben unverändert.
  - Doppelte Events werden nicht angelegt.
  - Falscher Ort, falsches Ziel und kaputtes JSON führen zu einer Fehlermeldung, und nichts wird
    gespeichert.
  - Ungültige Enum-Werte und Daten werden übersprungen und gemeldet.

### D3 Import Teil B/C (eniky-travel), Sammel-Import (Review D1, 19.12.2026)

- Neue Admin-Unterseite „Recherche importieren“ unter „Reisezeit“, je Site. Neues Modul
  `inc/reisezeit/import.php`. Rechte: `edit_posts` für den Post Type und Nonce.
- Ein Textfeld nimmt den ganzen Abschnitt „E. Import“. Das Plugin sucht alle Codeblöcke und
  verarbeitet nur die mit `target: wordpress` und der Sprache der Site (`eniky_rz_language()`).
  Andere Blöcke werden übersprungen und in der Meldung genannt.
- Ist kein Block lesbar, kommt ein Fehler und nichts wird gespeichert. Danach gilt jeder Block für sich:
  ein kaputter oder unpassender Block (Ort unbekannt, `season` ungültig) wird gemeldet, die anderen
  laufen weiter.
- Jeder Seitenblock bekommt zusätzlich `title` (Seitentitel, z. B. „Beste Reisezeit für Korfu“).
- Je Block die Seite finden: gleiche `et_place_key` und `et_season`, `post_status` beliebig außer
  Papierkorb. Gibt es eine veröffentlichte, wird diese genommen, sonst der neueste Entwurf.
- Gibt es keine Seite: `wp_insert_post` als Entwurf, mit `post_title` aus `title` (fehlt er:
  Standardtitel aus Ortsname und Jahreszeit), `post_content` aus `intro` und Ort und Jahreszeit
  über `meta_input`. So sehen Kategorie-Sync und Prüfung auf eine Seite je Jahreszeit die Werte
  schon beim ersten `save_post`. Der Meta-Box-Speicher bricht ohne Nonce ab und überschreibt nichts.
- Danach je Feld aus `fields`:
     - Nur Felder, die es im Schema gibt und die für diesen Seitentyp gelten (`pages`), dazu
       nicht nach D81 gesperrt sind.
     - Die Werte laufen durch `eniky_rz_sanitize_field()`. Das sind dieselben Regeln wie beim
       Formular.
     - „Leer“ (D79), je nach Feldtyp:

       | Feldtyp | Gilt als leer, wenn … | Was der Import tut |
       |---|---|---|
       | Texte | der Text leer ist | Text setzen |
       | `rows` | keine Zeile da ist | alle Zeilen übernehmen |
       | `map`, etwa die Monate | ein einzelnes Teilfeld leer ist | dieses Teilfeld füllen; vorhandene Teilfelder und gesperrte Felder bleiben |
       | `group` | ein einzelnes Teilfeld leer ist | dieses Teilfeld füllen |
  4. `intro` kommt in den Editor-Inhalt, nur wenn der leer ist.
  5. Danach erscheint eine Meldung: „Importiert: 14 Felder. Übersprungen, weil schon gefüllt:
     3. Unbekannt oder gesperrt: 1 (et_further_reading).“
- Danach erscheint eine Ergebnisliste je Seite: neu angelegt oder ergänzt, mit Link zum Bearbeiten,
  dazu die Zahlen wie oben. Der eingefügte Text wird nicht gespeichert.
- Für vorhandene Seiten gilt zusätzlich `edit_post`.
- Tests (PHPUnit wie die übrigen Plugin-Tests):
  - Ganzer Abschnitt mit 5 Seiten auf leerer Site: 5 Entwürfe mit Titel, Ort, Jahreszeit, Feldern.
  - Blöcke der anderen Sprache und der Travelworker-Block werden übersprungen.
  - Ein kaputter Block stoppt die anderen nicht.
  - Vorhandene veröffentlichte Seite wird ergänzt, nicht dupliziert.
  - Ohne Recht oder Nonce: nichts passiert.
  - Volles JSON auf einer leeren Seite.
  - Vorhandene Felder bleiben.
  - Monats-Teilfelder werden einzeln ergänzt.
  - Gesperrte Felder werden ignoriert.
  - Falsche Seite, falsche Sprache, falscher Ort: keine Änderung.
  - HTML wird bereinigt (`<script>` fällt raus).
  - Die Einleitung wird nur gesetzt, wenn sie leer ist.

### D4 Doku

`docs/REISEZEIT_ABLAUF.md`: Die Schritte 3, 4 und 6 bekommen den Import.

## Reihenfolge und Repos

1. Travelworker: D1, D2, D4. Ein Branch, ein PR.
2. eniky-travel: D3. Eigener Branch und Commit im Plugin-Repo.
3. Lokal mit dem Korfu-Material von 15.12.2026 testen: Prompt neu erzeugen und die JSON-Blöcke
   importieren.
4. Release-Check, dann eine Upload-Liste. Plugin-Upload und Deploy macht Patrick.

## Nicht Teil davon

- Kein direkter Versand von der KI nach WordPress und keine API-Anbindung an Claude.
- Keine automatische Ampel aus den Klimadaten in Travelworker. Das ginge später, weil die Regeln
  aus D82 dann feststehen.
- Kein Import der Touren. Die wählt die Redaktion in Travelworker aus.

## Plan-Eng-Review (19.12.2026)

Ziel des Reviews: dieser Entwurf (Teil A und B/C), Stand 15.12.2026.

### Scope-Record

- feature answers: D1 = Sammel-Import in WordPress (Patrick, 19.12.2026);
- structure: A, ursprüngliche Aufteilung bestätigt (D2, Patrick, 19.12.2026);
- accepted scope: Travelworker D1, D2, D4 wie oben. eniky-travel: statt des Textfelds in der
  Meta-Box (D3) eine Admin-Unterseite „Recherche importieren“ unter „Reisezeit“ je Site. Sie
  nimmt den ganzen Abschnitt „E. Import“, verarbeitet die Blöcke mit `target: wordpress` und der
  Sprache der Site, legt fehlende Seiten (Ort + Jahreszeit) als Entwurf an und füllt bei
  vorhandenen nur leere Felder (D79, D81). Modul `inc/reisezeit/import.php`.
- pending remedies: R1 (Ampelregeln).

### Korrekturen ohne Verhaltensänderung

- D2 „Es werden nur Monate angelegt, die noch keine Bewertung haben“ ist überholt. Seit 1.5.0
  hat jeder Ort alle 12 Monate (`b321cd4`). Der Import setzt `rating_weather`, `rating_swim` und
  `crowds` einzeln, nur wenn der Wert `null` ist, wie im Abschnitt „Formate“ beschrieben.

## Decision ledger

### R1: Ampelregeln für Wetter, Baden, Andrang (D82)
Finding: 1, INFORMATIONAL, confidence 9/10, resources/views/prompts/travel-season-research.blade.php
(„aus den Klimawerten ableiten und die Regel nennen, die du angewendet hast“), Reviewer: Claude
Plan baseline: D82-Vorschlag, feste Schwellen im Prompt, nicht freigegeben
Runtime evidence: Heute erfindet die KI je Ort eine Regel und nennt sie; keine festen Schwellen im Code
Comparison grid:
| Wahl | Aktuell | A | B | C |
|---|---|---|---|---|
| R1 Ampelregeln | KI wählt je Ort | Standardregeln, begründete Abweichung erlaubt | feste Regeln ohne Ausnahme | KI wählt je Ort, wie heute |
| Import nur leere Felder (D79) | freigegeben | unverändert | unverändert | unverändert |
| B/C-Import (D1) | freigegeben | unverändert | unverändert | unverändert |
State: approved
Actual answer: A „Standard + Ausnahme“ (Patrick, 19.12.2026, D3)
Accepted scope: D82-Standardregeln in die Regeln des Prompts; die KI darf je Monat abweichen, muss
jede Abweichung unter „Hinweise an die Redaktion“ begründen (Monat, Wert nach Regel, gewählter
Wert, Grund). Test in `ResearchPromptBuilderTest`, dass Regeln und Ausnahmeregel im Prompt stehen.
History: –

### R2: Was wird in Travelworker eingefügt?
Finding: 2, INFORMATIONAL, confidence 8/10, Entwurf D2 („Das Modal hat ein Textfeld für den JSON-Block“), Reviewer: Claude
Plan baseline: Nur der Travelworker-Block wird eingefügt (Entwurf 15.12.2026)
Runtime evidence: noch nicht gebaut; WordPress nimmt nach D1 den ganzen Abschnitt „E. Import“
Comparison grid:
| Wahl | Aktuell | A | B |
|---|---|---|---|
| R2 Eingabe Travelworker | nur der eine Block | ganzer Abschnitt „E. Import“ oder ein einzelner Block, Travelworker nimmt `target: travelworker` | nur der eine Block |
| R1 Ampelregeln | approved A | unverändert | unverändert |
| D1 Sammel-Import WP | approved | unverändert | unverändert |
State: approved
Actual answer: A „Ganzer Abschnitt“ (Patrick, 19.12.2026, D4)
Accepted scope: Das Textfeld in Travelworker nimmt den ganzen Abschnitt „E. Import“ oder einen einzelnen
Block. `ResearchImporter` sucht die Codeblöcke, nimmt genau den mit `target: travelworker`; keiner oder
mehr als einer ergibt einen Fehler ohne Speichern. Tests dafür in `ResearchImporterTest`.
History: –

## Review-Befunde (19.12.2026)

### 1. Architektur

- [INFORMATIONAL] (confidence: 9/10) `resources/views/prompts/travel-season-research.blade.php:1-2`:
  „The field list follows eniky_rz_field_schema() in the eniky-travel plugin; change both
  together.“ Die Felderliste ist eine von Hand gepflegte zweite Liste (Red Flag 8). Der Entwurf
  behauptete, der Prompt erzeuge sie aus dem Schema, was nicht stimmt. Die Korrektur steht
  unter „Formate“. Die Absicherung ist die Meldung „unbekannt“ beim Import. Eine automatische
  Ableitung über Repo-Grenzen lohnt sich nicht. Disposition: korrigiert, ohne Verhaltensänderung.
- [INFORMATIONAL] (confidence: 8/10) `inc/reisezeit/meta-box.php:467`:
  `add_action( 'save_post_' . ENIKY_RZ_POST_TYPE, 'eniky_rz_save_meta_box', 10, 2 );`. Neue
  Seiten werden mit `meta_input` angelegt, damit Kategorie-Sync und Prüfung auf eine Seite je
  Jahreszeit Ort und Jahreszeit beim ersten `save_post` sehen. Der Meta-Box-Speicher bricht ohne
  Nonce ab (`meta-box.php:483`). Disposition: als notwendige Umsetzung in D3 aufgenommen.
- [INFORMATIONAL] (confidence: 8/10) `inc/reisezeit/uniqueness.php`: Nur veröffentlichte Seiten
  werden auf Doppel geprüft, Entwürfe nicht. Gibt es zu Ort und Jahreszeit schon Entwürfe, nimmt
  der Import die veröffentlichte Seite, sonst den neuesten Entwurf. Disposition: in D3 aufgenommen.
- Design-twice: Zweite Form war „alles über Travelworker per REST“ (D1-Option C). Gewählt wurde
  die WordPress-Seite, weil Schema, Bereinigung und Rechte dort schon liegen. Die tiefere
  Schnittstelle ist ein Textfeld und eine Funktion `eniky_rz_import_research( $text )` mit
  Ergebnisliste. Kein neuer API-Endpunkt, keine neue Berechtigung für den API-Benutzer.

### 2. Codequalität

- [INFORMATIONAL] (confidence: 6/10) Doppelte Events nach einer zweiten Recherche: Der Abgleich
  nutzt gleichen Beginn und gleichen Titel (DE). Formuliert die KI den Titel anders, entsteht ein
  zweites Event. Die Meldung listet neue Events mit Datum, sodass die Redaktion sie löscht.
  Disposition: so belassen, im Handbuch erwähnen.
- Fehlerpfade je Ziel: Travelworker arbeitet alles oder nichts (Transaktion). WordPress prüft jeden
  Block für sich. Beides ist in D2 und D3 beschrieben.

### 3. Tests

```
CODE PATHS                                         USER FLOWS
[+] ResearchImporter (TW)                          [+] Teil A importieren
  ├── Block finden: 0 / 1 / 2 Treffer [GAP]          ├── [GAP] Abschnitt einfügen → Meldung mit Zahlen
  ├── target/place falsch → Fehler [GAP]             └── [GAP] Zweiter Import ergänzt nur Lücken
  ├── Monatswerte nur bei null [GAP]
  ├── Enum ungültig → übersprungen [GAP]
  └── Event-Dubletten, Datum ungültig [GAP]
[+] ResearchPromptBuilder                          [+] WordPress Sammel-Import
  ├── Abschnitt E mit/ohne Teil A [GAP]              ├── [GAP] 5 Blöcke → 5 Entwürfe
  ├── Regeln D82 + Ausnahme, D83 [GAP]               ├── [GAP] vorhandene Seite ergänzt
  └── Feldschlüssel je Seitentyp [GAP]               └── [GAP] fremde Sprache / kaputter Block
[+] eniky_rz_import_research (WP)
  ├── Seite finden/anlegen (meta_input) [GAP]
  ├── Leer-Regeln je Feldtyp, Sperren D81 [GAP]
  ├── Bereinigung (<script> fällt raus) [GAP]
  └── Rechte/Nonce [GAP]
LLM: [→EVAL] Prompt-Änderung: Probe mit dem Korfu-Material vom 15.12. (Schritt 3 der Reihenfolge)
```

Alle Lücken sind in den Testlisten von D1 bis D3 aufgeführt. Eine Prompt-Eval gibt es nicht
automatisiert; der manuelle Lauf mit dem Korfu-Material ist die Probe.

### 4. Performance

Keine Befunde. Ein Import betrifft bis zu 5 Seiten und 12 Monate; Ereignisse in einer Transaktion.

### Fehlerfälle im Betrieb

| Neuer Pfad | Realistischer Fehler | Abgedeckt? |
|---|---|---|
| TW-Import | KI liefert `crowds: "hoch"` | ja, übersprungen und gemeldet |
| TW-Import | Block für falschen Ort eingefügt | ja, Fehler, nichts gespeichert |
| WP-Import | EN-Abschnitt auf DE-Site eingefügt | ja, alle Blöcke übersprungen, Meldung |
| WP-Import | Seite existiert als Entwurf und veröffentlicht | ja, veröffentlichte wird ergänzt |
| WP-Import | KI-HTML mit `<script>` | ja, `eniky_rz_sanitize_field()` |

### NOT in scope

- Automatische Ampel aus den Klimadaten in Travelworker (später möglich, Regeln stehen jetzt).
- Import der Touren, Bilder, Links, eigenen Erfahrungen (D81).
- Direkter Versand von der KI oder API-Anbindung an Claude.
- Abgeleitete Felderliste über Repo-Grenzen.

### Was es schon gibt

- `eniky_rz_field_schema()`, `eniky_rz_sanitize_field()`, `eniky_rz_is_empty_value()` (fields.php),
  `eniky_rz_language()` (seasons.php), `TrafficLight`/`Crowds`-Enums, `PlaceMonth::isRated()`.

### Umsetzungsreihenfolge

1. Travelworker (ein Branch): Prompt (D1), `ResearchImporter` mit Tests, Aktion (D2), Doku (D4).
2. eniky-travel (eigener Branch): `import.php` mit Tests, Version und Changelog.
   Beide Stränge können parallel laufen; das gemeinsame Format steht oben.
3. Probe mit dem Korfu-Material, dann Release-Check und eine Upload-Liste.


## Outside Voice (Claude-Subagent, 19.12.2026)

15 Befunde, VERDICT: FINDINGS. Geprüft und bestätigt: 1 (kein Ortsschlüssel im Prompt,
`ResearchPromptBuilder.php:43` übergibt nur `placeName`), 3 (`PlacePayloadBuilder.php:57` sendet nur
Monate mit allen drei Werten), 7 (Hotels ersetzen den Stay22-Fallback, `render-editorial.php:713`),
13 (`highlight` ist `bool`, `fields.php:110`).

Notwendige Umsetzung ohne eigene Frage (gehört zu freigegebenem Verhalten):
- 1: Der Prompt gibt `place` (Ortsschlüssel) und `language` wörtlich vor; Test dafür.
- 5: Blöcke werden als JSON-Objekte gesucht (Codeblock oder nacktes `{…}`), gleiche Regel in beiden Repos.
- 8: `intro` läuft durch `wp_kses_post`; Test mit `<script>`.
- 9: Hinweis in Ergebnisliste und Handbuch: offene Bearbeitungsseite vor dem Import schließen.
- 10: `wp-stubs.php` um `wp_insert_post` mit `meta_input` und Hook-Reihenfolge erweitern.
- 11: Ohne Teil A verweist C auf die Travelworker-Daten im Prompt.
- 12: Handbuch und Probe: erst an WordPress senden, dann WP-Import.
- 14: Werte mit `wp_slash()` speichern wie die Meta-Box.
- 15: Events: Datum im Reisejahr und Ende ≥ Beginn, sonst übersprungen und gemeldet.

### R3: Import in veröffentlichte Seiten (Befund 2, Critical, confidence 9/10)
State: approved
Actual answer: A „Live-Seiten auslassen“ (Patrick, 19.12.2026, D5)
Accepted scope: Veröffentlichte Seiten werden nicht verändert; die Ergebnisliste zeigt, was gefüllt
worden wäre. Entwürfe werden ergänzt, fehlende Seiten angelegt. Test: veröffentlichte Seite bleibt unverändert.

### R4: Länge der KI-Antwort (Befund 4, High, confidence 7/10)
State: approved
Actual answer: A „Texte nur im JSON“ (Patrick, 19.12.2026, D6)
Accepted scope: Der Bericht nennt je Feldschlüssel nur Quellen, Begründungen und Hinweise; die Texte
stehen nur im JSON. Ausweg bei Überlänge: weniger Seiten je Durchlauf im Modal. Test im PromptBuilderTest.

### R5: Orte ohne Meer (Befund 3, High, confidence 9/10, vorbestehend)
State: approved
Actual answer: B „Als TODO“ (Patrick, 19.12.2026, D7)
Accepted scope: Eintrag in TODOS.md, nicht Teil dieses Vorhabens.

Weitere Befunde, als notwendige Umsetzung von D81 („aus dem Schema abgeleitet“) aufgenommen:
- 6/7: Neues Schema-Kennzeichen `'import' => false` statt Liste. Gesperrt: `image`, `url`, alle
  `experience`/`travel_date`, `et_intro_experience`, `et_author_visits`, `et_campaign_id`,
  `et_further_reading`, `et_hotels.rows` (Hotelauswahl ist Redaktion, sonst fällt Stay22 weg) und
  Beschriftungen, die nur mit Link Sinn haben (`tip_label`, `tip_title`, `link_label`).
- 13: `bool`-Felder (`highlight`) werden nur gesetzt, wenn der ganze Monatseintrag leer ist.
