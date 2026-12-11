# Reisezeit-Seiten, Teil C: Touren

Stand: 11.12.2026, Entwurf vor Plan-Review. Grundlagen: [Spec Teil A](2026-12-09-reisezeit-design.md) (Travelworker, Datenvertrag), [Spec Teil B](2026-12-10-reisezeit-plugin-design.md) (WordPress, D40 und D46).

## Absicht

Jede Reisezeit-Seite (Übersicht und vier Jahreszeiten, DE und EN) zeigt bis zu drei passende Touren von Viator oder GetYourGuide. Die Auswahl trifft Patrick in Travelworker, nicht WordPress. Travelworker prüft täglich, ob die Touren noch angeboten werden, rückt bei Bedarf Ersatztouren nach, erzeugt das HTML je Sprache und pusht es mit dem Ort an WordPress. WordPress speichert das HTML und gibt es im reservierten Platz aus (Teil B, Baustein „Touren“). Es fragt die Anbieter nie selbst ab.

## Entscheidungen von Patrick (11.12.2026)

- **Zugänge:** Es gibt einen Viator-Partner-API-Key und einen Zugang zur GetYourGuide Partner-API (Access-Token).
- **Auswahl:** Travelworker sucht per API mit den Suchparametern des Orts. Patrick wählt Touren aus der Trefferliste und legt die Reihenfolge fest.
- **Umfang:** eine eigene Liste je Saison-Seite (Übersicht, Frühling, Sommer, Herbst, Winter). Die ersten drei verfügbaren Touren werden gezeigt, die übrigen sind Ersatztouren.
- **Prüfung:** täglich. Fällt eine Tour weg, rückt die nächste nach und das HTML wird neu gepusht. Werden die Ersatztouren knapp, kommt eine Meldung in die Glocke.
- Aus Teil B gilt weiter: Touren-HTML kommt aus Travelworker (D40). Kampagnen-ID aus Ort-Key und Saison-Slug, die Redaktion kann sie überschreiben (D41). Release gemeinsam mit Teil B (D46). Kein Anbieter-Code und keine Anbieter-Schlüssel in WordPress.

## Bestand (geprüft 11.12.2026)

| Thema | Befund |
| --- | --- |
| Travelworker | Am Ort gibt es nur Suchparameter: `viator_destination_id`, `viator_tags` (JSON), `gyg_radius_km` (`PlaceResource.php:126–131`). Es gibt keinen Viator- oder GYG-Client und keine Tourentabelle |
| Payload | `PlacePayloadBuilder` schickt unter `providers` `viator_destination_id`, `viator_tags`, `gyg_location` und `stay22`. Das war für die verworfenen Live-Abfragen in WordPress gedacht |
| Attraction Manager | Teil B1 ist noch nicht gebaut. Tabellen und Prüfung für `tours` lassen sich deshalb gleich in 1.8.0 aufnehmen |
| eniky-travel | Teil B4 reserviert den Baustein „Touren“. Kampagnen-ID-Funktion aus B5 (D41) |
| Muster | Travelworker erzeugt HTML, WordPress speichert und gibt aus: so laufen schon die Attraktions-Widgets (`Attraction::generate*Html()`, `*_html`-Spalten, Projekt-CLAUDE.md) |
| GYG Partner-API | `GET https://api.getyourguide.com/1/tours` mit `coordinates[]=lat,lon,radius` oder `q`; `GET /1/tours/{id}`; Header `X-ACCESS-TOKEN` und `Accept: application/json`; jede Anfrage mit `cnt_language` und `currency` (Doku `getyourguide/partner-api-spec`, geprüft per Context7) |
| Viator Partner-API v2 | Suche über Ziel-ID und Tags, Abruf eines Produkts mit Status, Header `exp-api-key`, Sprache über `Accept-Language`, Produkt-URL mit Partner-Parametern. **Nicht verifiziert** (Context7 hatte keine passende Doku); wird in C1 am echten Zugang geprüft, bevor der Client entsteht |

## C1 Travelworker: Anbieter-Clients

- `ViatorClient` und `GetYourGuideClient` in `app/Services`, gebaut wie `CdsClient` (Laravel `Http`, Timeout, Retry nur bei 429 und 5xx).
- Jeder Client hat zwei Methoden: `search(Place $place, string $language): array` und `fetch(string $productCode, string $language): ?TourOffer`. `TourOffer` ist ein kleines Wertobjekt: Code, Titel, Bild-URL, Bewertung, Anzahl Bewertungen, Preis ab und Währung, Dauer, Ziel-URL, Status `active` oder `unavailable`.
- Sprache: DE → `de` bzw. `de-DE`, EN → `en` bzw. `en-US`. Währung immer EUR.
- Zugangsdaten nur in `.env`, gelesen über `config/services.php`: `VIATOR_API_KEY`, `GYG_ACCESS_TOKEN`, `GYG_PARTNER_ID`. Fehlt ein Schlüssel, ist der Anbieter in Suche und Prüfung aus. Die anderen Funktionen laufen weiter.
- **Erster Schritt:** Testabruf Korfu mit beiden Zugängen (wie T3 in Teil A). Er klärt Endpunkte, Status-Werte, Affiliate-Parameter der URLs, Bildformate und Bild-Domains, Rate-Limits, die Preisquelle je Anbieter (O3), Datumsfilter der Suche (D54) und ob die APIs bei fehlender Übersetzung in eine andere Sprache ausweichen (O8; dann gilt die Tour in dieser Sprache als `unavailable`). Ob Bilder kopiert werden dürfen, prüft Patrick in den Partnerbedingungen (O11). Danach werden die Clients gegen aufgezeichnete Antworten (`Http::fake`) gebaut.

## C2 Travelworker: Daten

Neue Tabelle `place_tours`:

| Spalte | Inhalt |
| --- | --- |
| `place_id` | Fremdschlüssel, `cascadeOnDelete` |
| `season` | `overview`, `spring`, `summer`, `autumn`, `winter` (Enum wie die Saison-Werte in Teil B) |
| `provider` | `viator` oder `gyg` (Enum) |
| `product_code` | Code beim Anbieter |
| `position` | Reihenfolge innerhalb der Saison |
| `status_de`, `status_en` | je Sprache `active`, `unavailable`, `unknown` (noch nie geprüft), D50 |
| `content` | JSON je Sprache: Titel, Bild-URL, Bewertung, Anzahl, Preis ab, Dauer, Ziel-URL. Wird bei jeder Prüfung ganz ersetzt |
| `checked_at_de/_en`, `unavailable_since_de/_en` | letzte erfolgreiche Prüfung, Zeitpunkt des Wegfalls, je Sprache (D50) |

Unique (`place_id`, `season`, `provider`, `product_code`). Status und `position` sind eigene Spalten, weil die Auswahl der gezeigten Touren danach filtert und sortiert. Der Inhalt je Sprache wird immer ganz gelesen und geschrieben, deshalb JSON.

**Gezeigt** werden je Saison und Sprache die ersten drei Touren, die in dieser Sprache `active` sind, sortiert nach `position` (D50). `unknown` zählt nicht als aktiv.

## C3 Travelworker: Auswahl in Filament

- Relation Manager „Touren“ an der `PlaceResource`, Tabs oder Filter je Saison, Reihenfolge per Drag-and-drop (`reorderable('position')`), Spalten: Anbieter, Titel (DE), Status, zuletzt geprüft, „gezeigt“ (ja/nein).
- Aktion „Touren suchen“ je Saison: Modal mit den Treffern beider Anbieter (Suchparameter des Orts, Sprache DE; Schalter „nur in dieser Saison“, Standard an, schickt den nächsten Zeitraum der Saison mit, Winter über den Jahreswechsel, Übersicht ohne Datum; nur bei Anbietern, deren Datumsfilter C1 belegt, D54), Mehrfachauswahl (ohne `gyg_radius_km` ist die GYG-Suche aus, mit Hinweis, A7), „Hinzufügen“ hängt die gewählten Touren ans Ende. Schon gewählte Touren sind markiert.
- Nach dem Hinzufügen wird jede neue Tour sofort einmal in DE und EN abgerufen (`fetch`). So stehen Status und Inhalte für beide Sprachen fest.
- Löschen und Umsortieren lösen das Neuerzeugen und den Push aus (C5).
- Berechtigung wie bei den Orten (`edit places`).

## C4 Travelworker: HTML

- `TourHtmlRenderer::render(Place $place, string $season, string $language): ?string`. Ohne aktive Tour gibt er `null` zurück, dann erscheint der Baustein nicht.
- Markup mit Klassenpräfix `et-rz-tour`, damit es zum CSS in eniky-travel passt. Je Tour eine Karte: Bild (Anbieter-URL, der AM ersetzt sie durch eine lokale Kopie, D51), Titel, Bewertung, Dauer, „ab … € p. P.“ (EN „from €… pp“, ganze Euro, ohne Preis keine Zeile, D53), Anbieter, Link mit `rel="sponsored nofollow noopener"` und `target="_blank"`. Darüber der Werbehinweis aus Teil B5 in der Sprache der Seite. Texte DE fest, EN über Übersetzungsschlüssel (`lang/en`).
- **Kampagnen-ID:** Die URLs enthalten den Platzhalter `{et_campaign}`. eniky-travel ersetzt ihn beim Ausgeben durch die Kampagnen-ID der Seite (D41, mit Überschreibung durch die Redaktion). So bleibt die Kampagnen-Logik an einer Stelle.
- Vertragstest (D56): `tests/fixtures/tours-contract.html` ist die erwartete Ausgabe für einen festen Korfu-Fall; dieselbe Datei liegt im AM.
- Alle Texte aus den APIs werden escaped (`e()`). Bild- und Ziel-URLs nur mit `https` und nur von den Domains der Anbieter.

## C5 Travelworker: Prüfung und Push

- Command `tours:check` läuft täglich (`app/Console/Kernel.php`, nachts, `withoutOverlapping`). Es stößt je Ort und Sprache einen Job `CheckPlaceTours` an (`tries = 1`, `timeout = 85`, O1). Gepusht wird über den Queue-Job `PushPlaceToWordPress` je Ort und Sprache (`ShouldBeUnique`, 30 s verzögert), auch nach Änderungen in Filament (O7).
- Der Job ruft je gewählter Tour `fetch` in DE und EN auf; jede Antwort setzt nur den Status ihrer Sprache (D50):
  - Antwort „aktiv“ → `status = active`, Inhalt ersetzen, `checked_at` setzen.
  - Antwort „nicht mehr angeboten“ (Status inaktiv oder 404) → `status = unavailable`, `unavailable_since` setzen.
  - Netzwerkfehler, 429, 5xx → nichts ändern. Ein Ausfall beim Anbieter tauscht keine Touren aus.
  - Wird eine Tour wieder aktiv, rückt sie an ihre alte Position zurück.
- Danach erzeugt der Job das HTML aller fünf Seiten je Sprache neu. Hat sich etwas geändert (Hash wie in Teil A, `push_hash` je Sprache), pusht er den Ort über `PlacePushService`.
- **Meldungen (Glocke, über `ClimateNotifier`, D58):** je Ort, Saison und Sprache eine Meldung, sobald nur noch drei oder weniger Touren aktiv sind (keine Ersatztour mehr, z. B. „Korfu · Herbst · DE: keine Ersatztour mehr“), und eine zweite bei weniger als drei (Lücke auf der Seite). Saisons ohne Auswahl und noch ungeprüfte Touren lösen nichts aus. Eine weitere Meldung kommt erst, wenn sich die Stufe ändert; der gemeldete Stand steht in `places.tour_alerts` (JSON, A6).
- Ein Anbieter ohne Schlüssel wird übersprungen, seine Touren behalten ihren Status.

## C6 Datenvertrag (Erweiterung von Schema 1)

Der Ort im Push bekommt ein optionales Feld:

```json
"tours": {
  "overview": "<section class=\"et-rz-tours\">…</section>",
  "spring": null,
  "summer": "…",
  "autumn": "…",
  "winter": null
}
```

- Jeder Push geht an eine Sprache, deshalb enthält `tours` das HTML dieser Sprache. `null` heißt: keine Touren, der Baustein fällt weg.
- Fehlt `tours` ganz, bleiben die gespeicherten Touren (wie `climate`, R11 aus Teil A).
- `schema_version` bleibt 1, weil Teil B noch nicht live ist und der Vertrag erst mit Teil B und C zusammen erscheint.
- Regressionsvertrag (D55): Der Golden-Test `PlacePayloadBuilderTest` vergleicht weiter den ganzen Payload je Sprache; nur `providers` und `tours` ändern sich gewollt.
- `providers` verliert `viator_destination_id`, `viator_tags` und `gyg_location`, weil WordPress sie nicht mehr braucht. Es bleibt `stay22`. Die Felder bleiben am Ort in Travelworker, denn sie dienen dort der Suche.

## C7 Attraction Manager (in B1 1.8.0)

- Spalte `tours` (JSON, nullable) in `{prefix}eniky_places`. Der Inhalt wird immer ganz geschrieben und gelesen.
- Prüfung: Schlüssel nur aus den fünf Saisons, Werte String oder `null`. Das HTML wird mit `wp_kses` und einer festen Liste erlaubter Tags und Attribute gespeichert (section, div, article, h3, p, span jeweils mit `class`; a mit `href`/`rel`/`target`/`class`; img mit `src`/`alt`/`loading`/`width`/`height`/`class`, O10). Nur `https`-URLs.
- **Bilder (D51, D57):** Beim Speichern entfernt der AM `<img>` mit noch nicht vorhandenen Bildern merkt sich deren Quell-URLs (Spalte `tour_images_pending`, JSON) und plant einen einmaligen WP-Cron-Lauf (`wp_schedule_single_event`). Dieser lädt jedes noch nicht vorhandene Bild aus dem Tour-HTML einmal herunter (nur https, nur Anbieter-Domains, max. 2 MB, JPEG/PNG/WebP), legt es in den Uploads der Site ab (Schlüssel aus Anbieter, Code und Hash der Quell-URL ohne Query, O6; 5 s Timeout je Bild; Umschreiben mit `WP_HTML_Tag_Processor`, nicht `DOMDocument`, damit `{et_campaign}` erhalten bleibt, O4), ergänzt das HTML mit der lokalen URL und leert den Cache. Anbieter-URLs erscheinen nie im Frontend; der Push bleibt unter dem 20-s-Timeout von Travelworker. Bilder, die das Tour-HTML keines Orts der Site mehr nutzt, werden gelöscht (O6). Schlägt ein Download fehl, fällt das `<img>` weg, die Karte bleibt. Nur wenn C1 belegt, dass Kopien erlaubt sind; sonst schickt Travelworker keine Bild-URLs.
- **Änderungsdatum (D52):** `payload_hash` wird ohne `tours` berechnet. Ein Tourentausch ändert `changed_at` nicht, die Action `am_travel_place_saved` läuft trotzdem.
- `am_get_travel_place()` gibt `tours` mit zurück.
- Tests: Prüfung, kses-Filter (Skript wird entfernt), `tours` fehlt → alte Werte bleiben, Vertragstest mit `tours-contract.html` (D56).

## C8 eniky-travel (in B5)

- Der Baustein „Touren“ gibt `tours[season]` aus, nachdem `{et_campaign}` durch die URL-kodierte Kampagnen-ID ersetzt wurde. Ist der Wert leer, gibt es keinen Baustein.
- CSS für `et-rz-tour*` in der Bausteindatei aus Teil B.
- Tests: Platzhalter wird ersetzt, leer → kein Baustein, ohne AM → kein Baustein.

## Offene Fragen für das Review

- **Q1 Bilder:** entschieden (D51): Der AM legt die Bilder beim Push lokal ab, sofern C1 Kopien erlaubt; sonst Karten ohne Bild.
- **Q2 dateModified:** entschieden (D52): `tours` geht nicht in `payload_hash` ein; Tourentausch ändert `changed_at` nicht, leert aber den Cache.
- **Q3 Preis:** entschieden (D53): „ab … € p. P.“, ganze Euro, ohne Preis keine Zeile.
- **Q4 Saisonfilter bei der Suche:** entschieden (D54): Schalter „nur in dieser Saison“, Standard an, sofern C1 die Datumsfilter belegt.
- **Q5 EN-Verfügbarkeit:** entschieden (D50): Status je Sprache, jede Sprache rückt getrennt nach.

## Reihenfolge

(R10/D59: nach C1 sieben Tage Änderungsrate messen, dann Rundung entscheiden.)

0. Voraussetzung: B0 aus Teil B (Push je Sprache, `PlacePayloadBuilder` mit Sprache), S2
1. C1 Testabruf Korfu mit beiden Zugängen, Antworten aufzeichnen
2. C2 Tabelle, Modell, Enum; C1 Clients gegen die Aufzeichnungen
3. C3 Filament-Auswahl; Korfu-Touren für alle fünf Seiten wählen
4. C4 HTML, C5 Prüfung und Push, C6 Payload
5. C7 im Attraction Manager: B1 ist früh gebaut, wird aber erst mit C7 als 1.8.0 abgeschlossen (D60); C8 in eniky-travel zusammen mit B5
6. Abnahme lokal DE und EN, dann gemeinsames Release mit Teil B

## Abnahme

- Korfu: jede der fünf Seiten zeigt in DE und EN drei Touren mit funktionierenden Affiliate-Links und Kampagnen-ID.
- Eine Tour wird im Test auf „nicht mehr angeboten“ gesetzt: Nach `tours:check` steht die Ersatztour auf der Seite, ohne Handarbeit.
- Viator-Schlüssel entfernt: GYG-Touren laufen weiter, keine Fehler auf der Seite.
- Anbieter nicht erreichbar: Die Touren bleiben unverändert.
- Weniger als drei aktive Touren: Meldung in der Glocke.

## Plan-Review Teil C (gstack /plan-eng-review, 11.12.2026)

Target: docs/superpowers/specs/2026-12-11-reisezeit-touren-design.md (diese Datei, Stand b4a68fc). Report-Datei: diese Datei.

Scope record: feature answers: keine Kürzungen vorgeschlagen (Umfang laut Patricks Antworten vom 11.12.2026: beide APIs, Suche + Auswahl, 3 je Saison-Seite, täglich); structure: A Original arrangement (D49); accepted scope: C1–C8 wie oben, 11 neue Klassen in Travelworker (ViatorClient, GetYourGuideClient, TourOffer, TourHtmlRenderer, CheckPlaceTours, tours:check, ToursRelationManager, PlaceTour, TourProvider, TourStatus, TravelSeason); pending remedies: Q1–Q5.

### Scope Challenge
- S1 [INFORMATIONAL] (confidence: 8/10) Bestand, Zeile „Viator Partner-API v2“ — Endpunkte nur teilweise belegt: `POST /partner/products/search` mit `Accept: application/json;version=2.0` und `productUrl` nur für Affiliates belegt (partnerresources.viator.com, v1→v2-Upgrade und Search-API); Basic Access hat keine `*/modified-since`-Endpunkte. Inaktiv-Signal, Partner-Parameter der URL und Bildregeln unbelegt. Disposition: bleibt beim Testabruf C1 (schon geplant), keine Änderung.
- S2 [INFORMATIONAL] (confidence: 9/10) `app/Services/PlacePushService.php:12` `private const LANGUAGE = 'de';` und `PlacePayloadBuilder::build(Place $place)` ohne Sprache — Teil C braucht den Push je Sprache aus B0 (Teil B). Korrektur ohne Verhaltensänderung: Reihenfolge nennt B0 als Voraussetzung.
- Prior learning applied: travelworker-explicit-over-auto (confidence 10/10, from 2026-12-03) — DE und EN getrennt, kein Sprach-Rückfall; betrifft Q5.
Scope Challenge result: scope accepted as-is.

## Decision ledger

### R1: Verfügbarkeit je Sprache (Q5)
Finding: A1, INFORMATIONAL, confidence 8/10, Spec C2 Tabelle `status` (eine Spalte) und Q5, Reviewer Claude (Architektur); Prior learning applied: travelworker-explicit-over-auto
Plan baseline: eine Spalte `status` je Tour; Vorschlag in Q5 „Status je Sprache“, nicht freigegeben
Runtime evidence: kein Code; Viator/GYG liefern Inhalte je Sprache (`Accept-Language`, `cnt_language`, Context7 GYG-Doku); ob eine Tour nur in einer Sprache fehlt, ist unbekannt (C1)
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R1 Status | eine Spalte, pending | `status_de`, `status_en`, `checked_at`/`unavailable_since` je Sprache; jede Sprache rückt getrennt nach; Meldung je Sprache | eine Spalte: aktiv nur, wenn in DE und EN aktiv |
| Q1–Q4 | pending | pending | pending |
Question D50:
D50 — Teil C: Gilt die Verfügbarkeit einer Tour je Sprache oder für beide zusammen? Project: ENIKY__travelworker, Spec 2026-12-11-reisezeit-touren-design.md, C2 (Spalte `status`) und Q5. ELI10: Viator und GetYourGuide liefern jede Tour getrennt auf Deutsch und Englisch. Es kann vorkommen, dass eine Tour auf Englisch angeboten wird, auf Deutsch aber nicht (oder umgekehrt). (A) Travelworker merkt sich den Status je Sprache; auf der deutschen Seite rückt dann eine Ersatztour nach, auf der englischen bleibt die Tour. (B) Eine Tour gilt nur als verfügbar, wenn sie in beiden Sprachen läuft; fällt sie in einer weg, verschwindet sie auf beiden Seiten. Recommendation: A because du DE und EN immer getrennt pflegst und keinen Sprach-Rückfall willst (Learning vom 03.12.2026), und B würde eine gute Tour auch dort entfernen, wo sie läuft. Pros / cons: ✅ A: jede Seite zeigt, was in ihrer Sprache buchbar ist ❌ A: zwei Statusspalten, DE- und EN-Seite können verschiedene Touren zeigen ✅ B: eine Spalte, beide Seiten gleich ❌ B: Touren fallen unnötig weg, Ersatztouren werden schneller knapp. Net: A kostet etwa 5 Minuten mehr CC-Zeit und hält beide Sprachen unabhängig.
Header: Sprachstatus
Options:
A) Je Sprache (recommended)
Spalten status_de/status_en, checked_at und unavailable_since je Sprache; jede Sprache zeigt die ersten 3 in ihrer Sprache aktiven Touren; Meldung je Sprache. Aufwand: Mensch ~2 h / CC ~5 min mehr. Risiko gering; Tests je Sprache.
B) Beide zusammen
Eine Spalte status: aktiv nur, wenn DE und EN aktiv; beide Seiten zeigen dieselben Touren. Aufwand: wie Spec. Risiko: Tour fällt in beiden Sprachen weg, wenn eine fehlt.

State: approved
Actual answer: A) Je Sprache (D50, 11.12.2026)
Accepted scope: Spalten `status_de`, `status_en`, `checked_at_de`, `checked_at_en`, `unavailable_since_de`, `unavailable_since_en` statt `status`/`checked_at`/`unavailable_since`; jede Sprache zeigt die ersten 3 in ihrer Sprache aktiven Touren und rückt getrennt nach; Meldung je Sprache; Tests je Sprache. Spec C2, C5, Q5 angepasst.
History: —

### R2: Tour-Bilder (Q1)
Finding: A2, INFORMATIONAL, confidence 7/10, Spec C4 „Je Tour eine Karte: Bild, …“ und Q1, Reviewer Claude (Architektur, Sicherheit/Datenschutz)
Plan baseline: Bild-URL vom Anbieter im HTML (C4), Q1 offen
Runtime evidence: Bildregeln von Viator/GYG unbelegt (S1, Websuche ohne Treffer); Consent-Lösung der Sites nicht geprüft; ein `<img>` vom Anbieter-CDN schickt beim Seitenaufruf die IP des Besuchers an Viator/GYG
Comparison grid:
| Choice | Current | A | B | C |
|---|---|---|---|---|
| R2 Bilder | CDN-URL, pending | Attraction Manager lädt beim Push jedes Bild einmal und legt es lokal ab (Uploads je Site, Dateiname aus Anbieter+Code; nur https, nur Anbieter-Domains, max. 2 MB, JPEG/PNG/WebP), HTML zeigt die lokale URL, verwaiste Bilder werden beim nächsten Push gelöscht; nur wenn C1 ergibt, dass Kopien erlaubt sind, sonst gilt C | `<img>` direkt vom Anbieter-CDN, `loading="lazy"` | Karten ohne Bild |
| R1 Sprachstatus | D50 approved | gleich | gleich | gleich |
| Q2–Q4 | pending | pending | pending | pending |
Question D51:
D51 — Teil C: Woher kommen die Bilder der Tour-Karten? Project: ENIKY__travelworker, Spec 2026-12-11-reisezeit-touren-design.md, C4 und Q1. ELI10: Jede Tour-Karte soll ein Foto zeigen. Lädt die Seite das Foto direkt vom Server von Viator oder GetYourGuide, erfährt der Anbieter bei jedem Besuch die IP-Adresse des Lesers, auch wenn niemand klickt; das ist ein DSGVO-Thema und braucht oft Einwilligung. (A) Der Attraction Manager lädt jedes Bild beim Push einmal herunter und speichert es in WordPress; die Seite zeigt nur noch eigene Bilder. Ob die Anbieter Kopien erlauben, klärt der Testabruf C1; verbieten sie es, gibt es Karten ohne Bild. (B) Bild direkt vom Anbieter. (C) Karten ohne Bild. Recommendation: A because es keine Anfragen an Dritte beim Seitenaufruf gibt und die Karten trotzdem Fotos haben; die Rechtefrage ist durch die Bedingung abgesichert. Pros / cons: ✅ A: datenschutzfreundlich, schnell (eigener Cache) ❌ A: mehr Code im Attraction Manager, Speicherplatz, hängt an den Bedingungen der Anbieter ✅ B: kein Zusatzcode ❌ B: Drittanbieter-Anfrage bei jedem Aufruf, evtl. Consent nötig ✅ C: einfach und sauber ❌ C: Karten ohne Foto klicken schlechter. Net: A kostet etwa 30 Minuten CC-Zeit mehr als B und vermeidet die Datenweitergabe.
Header: Tour-Bilder
Options:
A) Lokal ablegen (recommended)
AM lädt beim Push jedes neue Bild einmal herunter (nur https, nur Anbieter-Domains, max. 2 MB, nur JPEG/PNG/WebP), speichert es in den Uploads der Site und ersetzt die URL im HTML; verwaiste Bilder werden beim nächsten Push gelöscht. Gilt nur, wenn C1 Kopien erlaubt, sonst Karten ohne Bild. Aufwand: Mensch ~1 Tag / CC ~30 min. Risiko mittel (Download-Fehler → Karte ohne Bild); Tests für Download, Ablehnung, Aufräumen.
B) Direkt vom CDN
<img> mit Anbieter-URL und loading="lazy". Aufwand: wie Spec. Risiko: Drittanbieter-Anfrage bei jedem Seitenaufruf, Consent prüfen.
C) Ohne Bilder
Karten mit Titel, Bewertung, Dauer, Preis, kein Foto. Aufwand: etwas weniger als Spec. Risiko gering; weniger attraktive Karten.

State: approved
Actual answer: A) Lokal ablegen (D51, 11.12.2026)
Accepted scope: AM lädt beim Push jedes neue Tour-Bild einmal herunter (nur https, nur Anbieter-Domains, max. 2 MB, JPEG/PNG/WebP), speichert es in den Uploads der Site (Dateiname aus Anbieter+Code), ersetzt die URL im HTML und löscht verwaiste Bilder beim nächsten Push; Download-Fehler → Karte ohne Bild. Bedingung: C1 belegt, dass Kopien erlaubt sind; sonst Karten ohne Bild. Tests: Download, Ablehnung (Domain, Größe, Typ), Aufräumen. Spec C4, C7, Q1 angepasst.
History: —

### R3: Tourentausch und Änderungsdatum (Q2)
Finding: A3, INFORMATIONAL, confidence 8/10, Spec Teil B B1 `changed_at` „nur bei geändertem `payload_hash`, D42“ und B6 `dateModified`; Spec C6 `tours` im Ort-Payload; Reviewer Claude (Architektur)
Plan baseline: Q2-Vorschlag „tours nicht in payload_hash“, nicht freigegeben; D42 (Teil B) approved: dateModified und Sitemap-lastmod aus changed_at
Runtime evidence: AM noch nicht gebaut; `PlacePushService.php:40–45` hasht den ganzen Payload in Travelworker (Push-Entscheidung, unabhängig vom AM-Hash)
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R3 AM payload_hash | pending | ohne `tours`: Tourentausch ändert `changed_at`/dateModified/lastmod nicht; Cache-Löschung (`am_travel_place_saved`) läuft trotzdem | mit `tours`: jeder Tourentausch setzt `changed_at` neu |
| Travelworker push_hash | ganzer Payload | unverändert (Tourentausch löst Push aus) | unverändert |
| R1, R2 | approved (D50, D51) | gleich | gleich |
| Q3, Q4 | pending | pending | pending |
Question D52:
D52 — Teil C: Soll ein Tourentausch das Änderungsdatum der Seite ändern? Project: ENIKY__travelworker, Spec 2026-12-11-reisezeit-touren-design.md, C6/C7 und Q2; Teil B D42 (dateModified und Sitemap-lastmod aus `changed_at`). ELI10: Google sieht im Änderungsdatum, wann sich der Inhalt einer Seite zuletzt geändert hat. Fällt nachts eine Tour weg und eine Ersatztour rückt nach, ist das kaum eine inhaltliche Änderung. (A) Der Attraction Manager zählt die Touren nicht zum Inhalt; das Datum bleibt, nur der Seiten-Cache wird geleert. (B) Jeder Tourentausch setzt das Datum neu. Recommendation: A because ein Datum, das wegen Werbekarten springt, das Signal für echte Klima- oder Textänderungen verwässert. Pros / cons: ✅ A: Datum zeigt nur echte Inhaltsänderungen ❌ A: Hash-Berechnung im AM muss `tours` ausnehmen (eine Zeile, ein Test) ✅ B: nichts auszunehmen ❌ B: Datum springt bei jedem Tausch. Net: A kostet etwa 2 Minuten CC-Zeit.
Header: Änderungsdatum
Options:
A) Touren ausnehmen (recommended)
AM berechnet payload_hash ohne tours; Tourentausch ändert changed_at, dateModified und Sitemap-lastmod nicht, leert aber den Cache. Travelworker pusht weiter bei jeder Änderung. Aufwand: Mensch ~30 min / CC ~2 min, ein Test. Risiko gering.
B) Touren zählen mit
payload_hash enthält tours; jeder Tourentausch setzt changed_at und damit dateModified/lastmod neu. Aufwand: keiner. Risiko: Datum springt ohne inhaltliche Änderung.

State: approved
Actual answer: A) Touren ausnehmen (D52, 11.12.2026)
Accepted scope: AM berechnet `payload_hash` ohne `tours`; ein Tourentausch ändert `changed_at`, dateModified und Sitemap-lastmod nicht, `am_travel_place_saved` (Cache leeren) läuft trotzdem; Travelworker pusht weiter bei jeder Änderung. Ein Test im AM. Spec C7, Q2 angepasst.
History: —

### R4: Preis auf der Karte (Q3)
Finding: A4, INFORMATIONAL, confidence 7/10, Spec C4 „„ab … €““ und Q3, Reviewer Claude (Architektur)
Plan baseline: C4 zeigt „ab … €“, Q3 offen
Runtime evidence: Preise kommen bei der täglichen Prüfung (C5) und werden je Sprache gespeichert; Stand höchstens etwa einen Tag alt; Währung EUR (C1)
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R4 Preis | „ab … €“, pending | „ab … € p. P.“ (bzw. „from €…“), gerundet auf ganze Euro, aus der letzten Prüfung; fehlt der Preis, entfällt die Zeile | kein Preis auf der Karte |
| R1–R3 | approved (D50–D52) | gleich | gleich |
| Q4 | pending | pending | pending |
Question D53:
D53 — Teil C: Soll die Tour-Karte einen Preis zeigen? Project: ENIKY__travelworker, Spec 2026-12-11-reisezeit-touren-design.md, C4 und Q3. ELI10: Viator und GetYourGuide liefern einen Ab-Preis. Travelworker holt ihn jede Nacht neu, er kann also bis zu einem Tag alt sein. (A) Die Karte zeigt „ab 35 € p. P.“; fehlt der Preis, fällt die Zeile weg. (B) Die Karte zeigt keinen Preis, der Leser sieht ihn erst beim Anbieter. Recommendation: A because ein Preis Lesern bei der Auswahl hilft und „ab“ mit täglicher Aktualisierung kaum falsch sein kann. Pros / cons: ✅ A: hilfreicher, mehr qualifizierte Klicks ❌ A: kleiner Unterschied zum Anbieterpreis möglich ✅ B: nie veraltet ❌ B: weniger Information auf der Karte. Net: beide etwa gleicher Aufwand.
Header: Preis
Options:
A) Preis zeigen (recommended)
„ab … € p. P.“ (EN „from €… pp“), ganze Euro, aus der letzten Prüfung; ohne Preis keine Zeile. Aufwand: wie Spec (Mensch ~1 h / CC ~3 min). Risiko gering: bis 1 Tag alter Preis; Test für fehlenden Preis.
B) Kein Preis
Karte ohne Preiszeile. Aufwand: etwas weniger. Risiko gering; weniger Information.

State: approved
Actual answer: A) Preis zeigen (D53, 11.12.2026)
Accepted scope: Karte zeigt „ab … € p. P.“ (EN „from €… pp“), ganze Euro, aus der letzten Prüfung; ohne Preis keine Zeile; Test für fehlenden Preis. Spec C4, Q3 angepasst.
History: —

### R5: Saisonfilter bei der Suche (Q4)
Finding: A5, INFORMATIONAL, confidence 6/10 (Medium confidence, verify this is actually an issue), Spec C3 „Aktion „Touren suchen“ je Saison“ und Q4, Reviewer Claude (Architektur)
Plan baseline: Suche mit den Suchparametern des Orts, ohne Datum; Q4 offen
Runtime evidence: ob Viator-Suche und GYG-Suche einen Datumsbereich filtern, ist unbelegt (S1); Auswahl trifft Patrick ohnehin von Hand
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R5 Suche | ohne Datum, pending | ohne Datum; Patrick wählt passende Touren von Hand | Schalter „nur in dieser Saison“ im Suchdialog (Standard an), nächster Saisonzeitraum als Datumsbereich; nur wenn C1 belegt, dass beide APIs danach filtern |
| R1–R4 | approved (D50–D53) | gleich | gleich |
Question D54:
D54 — Teil C: Soll die Tour-Suche nach der Saison filtern? Project: ENIKY__travelworker, Spec 2026-12-11-reisezeit-touren-design.md, C3 und Q4. ELI10: Manche Touren gibt es nur im Sommer, etwa Bootsausflüge. Sucht Travelworker für die Winterseite ohne Datum, stehen solche Touren mit in der Trefferliste und du musst sie selbst aussortieren. (A) Suche ohne Datum, du wählst von Hand. (B) Ein Schalter „nur in dieser Saison“ im Suchdialog schickt den Zeitraum der nächsten Saison mit, sofern beide APIs das können (klärt C1). Recommendation: A because du jede Tour ohnehin selbst auswählst und der Filter von noch unbelegten API-Funktionen abhängt; nachrüsten geht später ohne Umbau. Pros / cons: ✅ A: einfach, keine Abhängigkeit von unbelegten Parametern ❌ A: Trefferliste enthält unpassende Touren ✅ B: passendere Treffer ❌ B: mehr Code, hängt an C1. Net: B kostet etwa 15 Minuten CC-Zeit mehr.
Header: Saisonfilter
Options:
A) Ohne Datum (recommended)
Suche nur mit den Suchparametern des Orts; Auswahl passender Touren von Hand. Aufwand: wie Spec. Risiko gering.
B) Saisonfilter
Schalter „nur in dieser Saison“ (Standard an) schickt den nächsten Saisonzeitraum mit; nur wenn C1 belegt, dass beide APIs danach filtern, sonst wie A. Aufwand: Mensch ~3 h / CC ~15 min mehr. Risiko gering; Tests für den Datumsbereich.

State: approved
Actual answer: B) Saisonfilter (D54, 11.12.2026)
Accepted scope: Schalter „nur in dieser Saison“ im Suchdialog (Standard an) schickt den nächsten Zeitraum der Saison (Übersicht: kein Datum) als Datumsbereich mit; gilt nur für Anbieter, bei denen C1 belegt, dass die Suche danach filtert, sonst Suche ohne Datum. Tests für den Datumsbereich (Saisonmonate, Jahreswechsel Winter). Spec C3, Q4 angepasst.
History: —

### Architektur-Korrekturen ohne neue Entscheidung
- A6 [INFORMATIONAL] (confidence: 8/10) Spec C5 „Eine weitere Meldung kommt erst, wenn sich der Stand wieder ändert.“ — dafür fehlt ein gespeicherter Stand. Notwendige Umsetzung des freigegebenen Verhaltens: Spalte `tour_alerts` (JSON, je Saison und Sprache die zuletzt gemeldete Anzahl aktiver Touren) an `places`, ganz gelesen und geschrieben. Spec C5 ergänzt.
- A7 [INFORMATIONAL] (confidence: 8/10) Spec C3 „Suchparameter des Orts“ mit `places.gyg_radius_km` nullable (`database/migrations/2026_12_09_193533_create_places_table.php:27`) — ohne Umkreis ist die GYG-Suche für den Ort aus, mit Hinweis im Dialog (gleiche Regel wie „Anbieter ohne Schlüssel“ in C1). Spec C3 ergänzt.
- A8 [INFORMATIONAL] (confidence: 9/10) Fehlerpfad Push: `PlacePushService.php:28–30` setzt `push_hash` erst nach erfolgreichem Senden; schlägt der Push im Job fehl, sendet der nächste Lauf erneut. Keine Änderung, wird getestet.
- Wiederverwendung: Meldungen über `ClimateNotifier::notify()` (`app/Services/ClimateNotifier.php:16`), keine neue Klasse.

### Two shapes (design-twice)
- Shape 1 (Spec, Patricks Vorgabe D39/D40): Travelworker erzeugt das Tour-HTML, AM speichert es (kses), eniky-travel gibt es aus.
- Shape 2: Travelworker schickt strukturierte Tour-Daten (Titel, Bild, Preis, URL je Sprache), eniky-travel rendert sie.
- Tiefe: Shape 2 hält Markup und CSS in einem Repo und braucht keine kses-Liste; Shape 1 hält die Anbieterlogik und die Ersatzauswahl ganz in Travelworker und entspricht dem Widget-Muster (Projekt-CLAUDE.md). Pick: Shape 1, weil von Patrick so festgelegt und im Projekt etabliert; nicht neu geöffnet (keine neue Gefahr).
- Red flag 8 (hand-synced list): Klassen `et-rz-tour*` stehen in Travelworker (Markup), eniky-travel (CSS) und die erlaubten Tags/Attribute im AM (kses). Fix siehe Test-Entscheidung R7.
- Übrige Red Flags: keine (Anbieterformat nur im Client → TourOffer, D49).

Architecture Review: 7 Befunde (A1–A5 entschieden D50–D54, A6–A7 Korrekturen), A8 ohne Änderung.
Code Quality Review: keine Befunde (ClimateNotifier wird wiederverwendet; Fehlerpfad A8 bereits abgedeckt).

### R6: Regressionsvertrag Payload (Regression rule)
Finding: T1, CRITICAL (Regression), confidence 9/10, `tests/Feature/PlacePayloadBuilderTest.php:85–90` (`assertSame` auf den ganzen Payload inkl. `providers.viator_destination_id`, `viator_tags`, `gyg_location`); Spec C6 entfernt diese Felder und ergänzt `tours`; Reviewer Claude (Tests)
Plan baseline: C6 (nicht separat freigegeben): `providers` nur noch `stay22`, neues Feld `tours`, `schema_version` 1
Runtime evidence: Golden-Test vergleicht den kompletten Payload; `PlaceResourceTest.php:53–55, 239–241` prüft die Suchfelder am Ort (bleiben)
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R6 Regression | Golden-Test, pending | Golden-Test bleibt `assertSame` auf den ganzen Payload je Sprache: `place`, `climate`, `months`, `events` unverändert; beabsichtigte Unterschiede nur `providers` = `{stay22}` und `tours` (5 Saisons, HTML oder null); Zusatztest: `tours` je Sprache unterschiedlich; `PlaceResourceTest` unverändert | nur Teilprüfungen (`assertArrayHasKey`) für die geänderten Felder, Golden-Test fällt weg |
| R1–R5 | approved (D50–D54) | gleich | gleich |
Question D55:
D55 — Teil C: Wie schützen wir den bestehenden Payload, wenn Teil C ihn ändert? Project: ENIKY__travelworker, `tests/Feature/PlacePayloadBuilderTest.php:85–90` vergleicht den ganzen Payload, Spec C6 nimmt drei Anbieterfelder heraus und fügt `tours` hinzu. ELI10: Der Test vergleicht heute das komplette JSON, das an WordPress geht. Teil C ändert zwei Stellen darin. (A) Der Test vergleicht weiter alles; nur die zwei beabsichtigten Änderungen werden eingetragen, alles andere (Ort, Klima, Monate, Events) muss gleich bleiben, dazu ein Test, dass DE und EN eigenes Tour-HTML bekommen. (B) Wir prüfen nur noch einzelne Felder. Recommendation: A because der Payload der Vertrag mit zwei WordPress-Plugins ist und ein Gesamtvergleich jede ungewollte Änderung sofort zeigt. Pros / cons: ✅ A: jede ungewollte Vertragsänderung fällt auf ❌ A: Test muss bei jeder gewollten Änderung angepasst werden ✅ B: weniger Pflege ❌ B: ungewollte Änderungen rutschen durch. Net: gleicher Aufwand, A schützt mehr.
Header: Regression
Options:
A) Golden-Test behalten (recommended)
assertSame auf den ganzen Payload je Sprache; unverändert: place, climate, months, events; gewollt geändert: providers nur stay22, tours mit 5 Saisons; plus Test „DE und EN bekommen eigenes Tour-HTML“; PlaceResourceTest bleibt. Aufwand: Mensch ~1 h / CC ~5 min. Risiko gering.
B) Teilprüfungen
Golden-Test durch assertArrayHasKey-Prüfungen für providers und tours ersetzen. Aufwand: ähnlich. Risiko: ungewollte Vertragsänderungen bleiben unbemerkt.

State: approved
Actual answer: A) Golden-Test behalten (D55, 11.12.2026; im Chat bestätigt)
Accepted scope: `PlacePayloadBuilderTest` bleibt `assertSame` auf den ganzen Payload je Sprache; unverändert: `place`, `climate`, `months`, `events`; gewollt geändert: `providers` nur `stay22`, `tours` mit 5 Saisons (HTML oder null); zusätzlicher Test „DE und EN bekommen eigenes Tour-HTML“; `PlaceResourceTest` bleibt unverändert. Spec C6 ergänzt.
History: —

### R7: Vertragstest für das Tour-HTML (Red flag 8)
Finding: T2, INFORMATIONAL, confidence 8/10, Spec C4 (Markup `et-rz-tour` in Travelworker), C7 (kses-Liste im AM), C8 (CSS in eniky-travel); Reviewer Claude (Architektur/Tests)
Plan baseline: je Repo eigene Tests, keine gemeinsame Prüfung
Runtime evidence: drei getrennte Repos; gleiches Muster bei den Attraktions-Widgets ohne gemeinsamen Test (Projekt-CLAUDE.md)
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R7 Vertragstest | keiner, pending | Beispieldatei `tours-contract.html` (Korfu, 2 Karten, mit Bild, Preis, `{et_campaign}`): Travelworker-Test vergleicht `TourHtmlRenderer`-Ausgabe damit; AM-Test prüft, dass kses sie unverändert lässt (inkl. Platzhalter); Datei als Kopie in beiden Repos, Abweichung = roter Test | kein Vertragstest; Abgleich beim Review/QA |
| R1–R6 | approved (D50–D55) | gleich | gleich |
Question D56:
D56 — Teil C: Wie sichern wir, dass Tour-HTML, kses-Liste und CSS zusammenpassen? Project: ENIKY__travelworker, Spec C4/C7/C8: Travelworker baut das HTML mit Klassen `et-rz-tour*`, der Attraction Manager filtert es mit einer Liste erlaubter Tags (kses), eniky-travel stylt es. ELI10: Drei Repos müssen dieselben Tags und Klassen kennen. Fügt jemand in Travelworker ein neues Element hinzu und vergisst die kses-Liste, löscht WordPress es still. (A) Eine feste Beispieldatei liegt in Travelworker und im AM; Travelworker prüft, dass es genau dieses HTML erzeugt, der AM prüft, dass kses es unverändert lässt. (B) Kein gemeinsamer Test, Abgleich bei Review und QA. Recommendation: A because ein vergessenes Attribut sonst erst auf der Live-Seite auffällt (z. B. Bild weg oder Platzhalter kaputt) und der Test wenig kostet. Pros / cons: ✅ A: stille Verluste fallen im Test auf ❌ A: Beispieldatei liegt zweimal und muss bei Änderungen in beiden Repos ersetzt werden ✅ B: nichts zu pflegen ❌ B: Fehler erst live sichtbar. Net: A kostet etwa 10 Minuten CC-Zeit.
Header: Vertragstest
Options:
A) Beispieldatei (recommended)
tours-contract.html in Travelworker (tests/fixtures) und AM (src/tests/fixtures); Travelworker: Renderer-Ausgabe == Datei; AM: kses lässt Datei unverändert, {et_campaign} bleibt. Aufwand: Mensch ~2 h / CC ~10 min. Risiko gering; Pflege: Datei bei Markup-Änderung in beiden Repos ersetzen.
B) Kein Vertragstest
Je Repo eigene Tests, Abgleich bei /review und /qa. Aufwand: keiner. Risiko: still entfernte Tags/Attribute erst live sichtbar.

State: approved
Actual answer: A) Beispieldatei (D56, 11.12.2026)
Accepted scope: `tours-contract.html` (Korfu, 2 Karten mit Bild, Preis, `{et_campaign}`) in Travelworker `tests/fixtures` und AM `src/tests/fixtures`; Travelworker-Test: `TourHtmlRenderer`-Ausgabe gleich Datei; AM-Test: kses lässt Datei unverändert, Platzhalter bleibt. Bei Markup-Änderung Datei in beiden Repos ersetzen. Spec C4, C7 ergänzt.
History: —

### R8: Bild-Download und Push-Timeout (Performance)
Finding: P1, INFORMATIONAL, confidence 8/10, `app/Services/WordPressApiService.php:27` `private const PLACE_PUSH_TIMEOUT = 20;` und Spec C7 Bilder (D51: Download beim Push); Reviewer Claude (Performance)
Plan baseline: D51 approved: AM lädt neue Bilder beim Push herunter; Zeitpunkt im Request nicht festgelegt
Runtime evidence: je Push und Sprache höchstens 15 gezeigte Touren (5 Saisons × 3) [measured: Spec C2]; Downloadzeit je Bild unbekannt; bei Überschreitung bricht Travelworker nach 20 s ab, `push_hash` bleibt alt (`PlacePushService.php:28–30`), der AM hat aber evtl. schon gespeichert
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R8 Download-Zeitpunkt | im Push-Request, pending | AM speichert das HTML ohne `<img>` für noch fehlende Bilder und plant einen einmaligen WP-Cron-Lauf (`wp_schedule_single_event`), der die Bilder lädt (5 s Timeout je Bild) und das HTML ergänzt, danach Cache leeren; nie CDN-URLs im Frontend | Download im Request, 5 s je Bild, Push-Timeout in Travelworker für Orte auf 90 s |
| R1–R7 | approved (D50–D56) | gleich | gleich |
Question D57:
D57 — Teil C: Wann lädt der Attraction Manager die Tour-Bilder herunter? Project: ENIKY__travelworker und Attraction Manager, `app/Services/WordPressApiService.php:27` (Push-Timeout 20 s) und Spec C7 (D51 Bilder lokal). ELI10: Beim ersten Push eines Orts können bis zu 15 neue Bilder je Sprache anstehen. Lädt WordPress sie sofort, während Travelworker wartet, dauert das womöglich länger als die 20 Sekunden, die Travelworker wartet; dann meldet Travelworker einen Fehler, obwohl WordPress weiterarbeitet. (A) WordPress speichert die Touren sofort (vorerst ohne Bild) und lädt die Bilder kurz danach im Hintergrund nach. (B) WordPress lädt sofort, Travelworker wartet dafür bis zu 90 Sekunden. Recommendation: A because der Push schnell und zuverlässig bleibt und kurzzeitig fehlende Bilder kein Problem sind; Fremd-URLs erscheinen in beiden Fällen nie. Pros / cons: ✅ A: Push bleibt schnell, keine falschen Fehlermeldungen ❌ A: Bilder erscheinen erst nach dem Hintergrundlauf (WP-Cron braucht einen Seitenaufruf) ✅ B: Bilder sofort da ❌ B: lange Requests, Timeout-Risiko bleibt bei langsamen Anbietern. Net: A kostet etwa 15 Minuten CC-Zeit mehr.
Header: Bild-Download
Options:
A) Im Hintergrund (recommended)
AM speichert HTML ohne <img> für fehlende Bilder, plant wp_schedule_single_event; der Lauf lädt die Bilder (5 s je Bild), ergänzt das HTML, leert den Cache; nie CDN-URLs im Frontend. Push-Timeout bleibt 20 s. Aufwand: Mensch ~4 h / CC ~15 min mehr. Risiko gering; Tests für Planung, Nachladen, Fehlschlag.
B) Im Request
Download sofort, 5 s je Bild; Travelworker wartet bei Orten bis 90 s. Aufwand: Mensch ~1 h / CC ~3 min. Risiko: lange Requests, Timeout bei langsamen Anbietern bleibt möglich.

State: approved
Actual answer: A) Im Hintergrund (D57, 11.12.2026)
Accepted scope: AM speichert das Tour-HTML ohne `<img>` für noch fehlende Bilder und plant `wp_schedule_single_event`; der Lauf lädt die Bilder (5 s je Bild, Regeln aus D51), ergänzt das HTML und leert den Cache; nie Anbieter-URLs im Frontend; Push-Timeout bleibt 20 s. Tests: Planung, Nachladen, Fehlschlag. Spec C7 ergänzt.
History: —

### Test review
Framework: Travelworker PHPUnit 11 (`php artisan test`, `phpunit.xml`); AM PHPUnit 9.6 mit Stubs/SQLite; eniky-travel Stubs aus B2 (Teil B, D32).

```
CODE PATHS                                              USER FLOWS
[+] ViatorClient / GetYourGuideClient                   [+] Touren auswählen (Filament)
  ├── [GAP] search: Treffer → TourOffer, je Sprache       ├── [GAP] Suche je Saison, Saisonfilter an/aus (D54)
  ├── [GAP] fetch: aktiv / inaktiv / 404                  ├── [GAP] ohne Schlüssel bzw. ohne GYG-Umkreis → Anbieter aus + Hinweis
  ├── [GAP] 429/5xx/Timeout → Exception, kein Statuswechsel├── [GAP] Hinzufügen → fetch DE+EN sofort
  └── [GAP] Saisonzeitraum inkl. Winter-Jahreswechsel     └── [GAP] Löschen/Umsortieren → Push
[+] CheckPlaceTours (Job) / tours:check                 [+] Nacht-Prüfung
  ├── [GAP] Status je Sprache setzen (D50)                ├── [GAP] [→E2E] (headless) Tour fällt weg → Ersatz → Push DE+EN
  ├── [GAP] Anbieterfehler → nichts ändern                └── [GAP] < 3 aktiv → eine Meldung, keine Wiederholung (tour_alerts)
  ├── [GAP] wieder aktiv → alte Position
  └── [GAP] Push-Fehler → push_hash alt, nächster Lauf sendet
[+] TourHtmlRenderer                                    [+] Besuch (WordPress)
  ├── [GAP] 0 aktive → null                               ├── [GAP] [→E2E] (browser) Korfu DE/EN: 3 Karten, Links mit Kampagnen-ID
  ├── [GAP] Preis fehlt → keine Zeile (D53)               └── [GAP] Bilder erst nach Cron-Lauf, nie Anbieter-URL
  ├── [GAP] Escaping, nur https/Anbieter-Domains
  └── [GAP] Vertragsdatei tours-contract.html (D56)
[+] PlacePayloadBuilder (Golden, D55)                   [+] AM
  └── [★★★ TESTED → wird angepasst] PlacePayloadBuilderTest:85  ├── [GAP] tours-Prüfung, kses, Vertragsdatei, Platzhalter
                                                          ├── [GAP] tours fehlt → alte Werte; Hash ohne tours (D52)
                                                          └── [GAP] Bilder: planen, laden, ablehnen, aufräumen (D51, D57)
[+] eniky-travel: {et_campaign} ersetzt, leer → kein Baustein, ohne AM → kein Baustein  [GAP]
COVERAGE: 1/27 (Plan, Code entsteht erst) | QUALITY: ★★★:1 | GAPS: 26 (1 headless E2E, 1 browser E2E) — alle mit Testvorgaben
```
Test Review: 2 Befunde (T1 Regression → D55, T2 Vertragstest → D56). Tests made obsolete: keine (Golden-Test wird angepasst, nicht entfernt).

Performance Review: 1 Befund (P1 → D57). Skala: tägliche Prüfung ≈ Orte × Touren × 2 Sprachen Anfragen; bei 5 Orten, 5 Seiten und ~6 Touren je Seite ≈ 300 Anfragen/Tag [estimated]. Suche im Filament-Dialog läuft synchron mit Timeout wie `CdsClient` (30 s) [estimated, C1 misst].

### Outside Voice (Claude-Plan-Agent, native fallback, Codex nicht installiert; 115 s, 11 Funde, VERDICT: FINDINGS)
Belege geprüft: `app/Jobs/ComputeClimateNormals.php:22–24` (`tries = 1`, `timeout = 85`), `app/Services/WordPressApiService.php:25–27`, `app/Filament/Resources/PlaceResource/Pages/EditPlace.php:70–72` (synchroner Push), `.env:19` `QUEUE_CONNECTION=database`.
Pflichtarbeit (notwendig für freigegebenes Verhalten bzw. sachliche Korrektur, keine neue Entscheidung):
- O1 + O7 (High/Medium): Nacht-Prüfung als Job `CheckPlaceTours` je Ort **und Sprache** (`tries = 1`, `timeout = 85` wie `ComputeClimateNormals`); Push als eigener Queue-Job `PushPlaceToWordPress` je Ort und Sprache (`ShouldBeUnique`, 30 s Verzögerung zum Entprellen), auch für Löschen/Umsortieren/Hinzufügen in Filament. Der manuelle Button „An WordPress senden“ bleibt synchron wie bisher.
- O3 (High): C1 klärt die Preisquelle je Anbieter (Viator evtl. nur über `/products/search` oder `/availability/schedules`); fehlt der Preis in der Prüfung, gilt D53 (keine Zeile).
- O4 (Medium): Bild-Umschreiben im AM ohne `DOMDocument`, mit `WP_HTML_Tag_Processor`; Test: `{et_campaign}` übersteht den Bildschritt.
- O6 (Medium): Bild-Schlüssel = Anbieter + Code + Hash der Quell-URL ohne Query; neue URL → neue Datei; Aufräumen prüft die Tour-HTML aller Orte der Site.
- O8 (Medium): C1 prüft Sprach-Rückfall; eine Antwort in falscher Sprache (Sprachfeld der API) gilt als `unavailable` für diese Sprache (D50).
- O10 (Low): kses-Liste erlaubt `class` an allen gelisteten Tags.
- O11 (Low): Domain-Liste nur als Konstante im AM (Sicherheitsprüfung) und im Travelworker-Client; die Vertragsdatei (D56) enthält je erlaubter Domain eine Bild-URL; Domains ermittelt C1. Ob Kopien erlaubt sind, klärt Patrick in den Partnerbedingungen (nicht der Testabruf).
Offen zur Entscheidung: O2 (R9), O5 (R10), O9 (R11).

### R9: Schwelle der Meldung (O2)
Finding: O2, High, confidence 8/10, Spec Zeile 14 („Werden die Ersatztouren knapp, kommt eine Meldung“) gegen C5 („weniger als drei aktive Touren“), Reviewer Claude-Plan-Agent (Outside Voice)
Plan baseline: Patricks Entscheidung 11.12.2026 „Meldung, wenn die Ersatztouren knapp werden“; C5-Umsetzung „< 3 aktive“ (nicht separat freigegeben); A6 (`tour_alerts`)
Runtime evidence: kein Code; Lärm beim ersten Lauf (Saisons ohne Auswahl, `unknown`) folgt aus der C5-Regel
Comparison grid:
| Choice | Current | A Apply | B Keep | C Investigate | D Defer |
|---|---|---|---|---|---|
| R9 Schwelle | < 3 aktiv, pending | Meldung, sobald in einer Sprache nur noch 3 oder weniger Touren aktiv sind (keine Ersatztour mehr); zweite Meldung, wenn weniger als 3 (Lücke auf der Seite); Saisons ohne Auswahl und noch ungeprüfte (`unknown`) Touren lösen nichts aus | < 3 aktiv, wie C5 | Schwelle nach C1 mit echten Daten festlegen; bis dahin unverändert pending | Vorschlag zurückstellen, C5 bleibt |
| R1–R8 | approved (D50–D57) | gleich | gleich | gleich | gleich |
Question D58:
D58 — Teil C: Ab wann soll Travelworker melden, dass Touren knapp werden? Project: ENIKY__travelworker, Spec Zeile 14 (deine Vorgabe „wenn die Ersatztouren knapp werden“) gegen C5 („weniger als drei aktive Touren“); Fund O2 der Zweitprüfung. ELI10: So wie die Spec es jetzt beschreibt, klingelt die Glocke erst, wenn auf der Seite schon eine Tour fehlt, also zu spät. Und beim ersten Lauf würde sie für jede Saison ohne Touren klingeln. (A) Erste Meldung, wenn keine Ersatztour mehr übrig ist (die Seite ist noch voll); zweite Meldung, wenn eine Lücke entsteht; leere oder ungeprüfte Saisons melden nichts. (B) Wie in der Spec: erst bei der Lücke. (C) Schwelle nach dem Testabruf festlegen. (D) Zurückstellen. Recommendation: A because es deiner Vorgabe entspricht, rechtzeitig vor einer Lücke zu warnen, und den Lärm beim ersten Lauf vermeidet. Pros / cons: ✅ A: Zeit zum Nachlegen, kein Lärm ❌ A: zwei Meldungsstufen ✅ B: eine Regel ❌ B: Warnung erst, wenn die Seite schon lückenhaft ist ✅ C: datenbasiert ❌ C: bleibt offen ✅ D: nichts zu tun ❌ D: Widerspruch zur Vorgabe bleibt. Net: A kostet etwa 5 Minuten CC-Zeit.
Header: Meldung
Options:
A) Apply (recommended)
Meldung, sobald in einer Sprache nur noch ≤ 3 Touren aktiv sind (keine Ersatztour), zweite bei < 3 (Lücke); Saisons ohne Auswahl und unknown-Touren melden nichts; Stand in tour_alerts. Aufwand: Mensch ~1 h / CC ~5 min. Risiko gering; Tests je Stufe.
B) Keep
Meldung erst bei < 3 aktiven Touren wie in C5. Aufwand: keiner. Risiko: Warnung erst bei Lücke, Lärm beim ersten Lauf.
C) Investigate
Schwelle nach C1 mit echten Daten festlegen; bis dahin pending. Aufwand: später. Risiko: offen.
D) Defer
Vorschlag zurückstellen, C5 bleibt vorerst. Aufwand: keiner. Risiko: Widerspruch zur Vorgabe bleibt.

State: approved
Actual answer: A) Apply (D58, 11.12.2026)
Accepted scope: Meldung je Ort, Saison und Sprache, sobald nur noch ≤ 3 Touren aktiv sind (keine Ersatztour), zweite Meldung bei < 3 (Lücke); Saisons ohne Auswahl und `unknown`-Touren lösen nichts aus; Stand in `tour_alerts` (A6). Tests je Stufe. Spec C5 angepasst.
History: —

### R10: Nächtliche Pushes durch kleine Wertänderungen (O5)
Finding: O5, Medium, confidence 7/10, `app/Services/PlacePushService.php:40–45` (Hash über den ganzen Payload) und Spec C4 (Bewertung, Anzahl, Preis im HTML); Reviewer Claude-Plan-Agent (Outside Voice)
Plan baseline: C5 „Hat sich etwas geändert (Hash), pusht er“; D53 Preis in ganzen Euro
Runtime evidence: Hash umfasst `tours`-HTML; wie oft sich Bewertungsanzahlen ändern, ist unbekannt (C1)
Comparison grid:
| Choice | Current | A Apply | B Keep | C Investigate | D Defer |
|---|---|---|---|---|---|
| R10 Werte im HTML | exakt, pending | Bewertung mit einer Nachkommastelle, Anzahl gerundet (unter 100 auf Zehner, darüber auf Hunderter, „1.200+ Bewertungen“), Preis ganze Euro (D53), Bild-URL ohne Query; Hash bleibt über den ganzen Payload | exakte Werte, Push bei jeder Änderung | Änderungsrate nach C1 messen, dann entscheiden; bis dahin pending | zurückstellen |
| R1–R9 | approved (D50–D58) | gleich | gleich | gleich | gleich |
Question D59:
D59 — Teil C: Sollen Bewertungszahlen gerundet werden, damit nicht jede Nacht gepusht wird? Project: ENIKY__travelworker, `app/Services/PlacePushService.php:40–45` (Push nur bei geändertem Hash) und Spec C4 (Bewertung, Anzahl, Preis auf der Karte); Fund O5 der Zweitprüfung. ELI10: Die Zahl der Bewertungen einer Tour steigt fast jeden Tag um ein paar. Steht sie genau im HTML, sieht Travelworker jede Nacht eine Änderung, pusht beide Sprachen und WordPress leert den Seiten-Cache. (A) Gerundete Werte: „4,8“ und „1.200+ Bewertungen“; dann wird nur gepusht, wenn sich wirklich etwas Sichtbares ändert. (B) Exakte Werte, Push jede Nacht. (C) Erst nach dem Testabruf messen. (D) Zurückstellen. Recommendation: A because gerundete Zahlen für Leser genauso hilfreich sind und Pushes und Cache-Leerungen auf echte Änderungen beschränkt bleiben. Pros / cons: ✅ A: wenige Pushes, Cache bleibt warm ❌ A: Anzahl nicht exakt ✅ B: exakt ❌ B: jede Nacht Push und Cache leer ✅ C: datenbasiert ❌ C: bleibt offen ✅ D: nichts zu tun ❌ D: Push-Lärm bleibt. Net: A kostet etwa 5 Minuten CC-Zeit.
Header: Rundung
Options:
A) Apply (recommended)
Bewertung 1 Nachkommastelle, Anzahl gerundet (< 100 auf Zehner, sonst Hunderter, „1.200+“), Preis ganze Euro, Bild-URL ohne Query; Hash unverändert über den ganzen Payload. Aufwand: Mensch ~1 h / CC ~5 min. Risiko gering; Tests für Rundung.
B) Keep
Exakte Werte; Push und Cache-Leerung, sobald sich eine Zahl ändert. Aufwand: keiner. Risiko: fast jede Nacht Pushes für alle Orte.
C) Investigate
Änderungsrate nach C1 messen, dann entscheiden; bis dahin pending. Aufwand: später. Risiko: offen.
D) Defer
Zurückstellen. Aufwand: keiner. Risiko: Push-Lärm bleibt.

State: pending (Untersuchung freigegeben, Abhilfe offen)
Actual answer: C) Investigate (D59, 11.12.2026)
Accepted scope: nur Untersuchung: nach dem Testabruf C1 die Änderungsrate von Bewertung, Anzahl, Preis und Bild-URL über mindestens 7 Tage für Korfu messen (tägliche Abrufe, je Sprache), dann R10 neu entscheiden. Bis dahin stehen Bewertung, Anzahl und Bild-URL exakt im HTML (Preis bleibt ganze Euro, D53); die Rundung ist nicht freigegeben.
History: —

### R11: Reihenfolge Teil B1 und Teil C (O9)
Finding: O9, Medium, confidence 8/10, Spec C7 „(in B1 1.8.0)“ gegen Reihenfolge Schritt 5; Teil B Reihenfolge Schritt 1 (B1 früh); Reviewer Claude-Plan-Agent (Outside Voice)
Plan baseline: C7 in AM 1.8.0 zusammen mit B1; Release Teil B + C gemeinsam (D46, approved)
Runtime evidence: AM steht auf 1.7.0, B1 noch nicht gebaut; Live-Update macht Patrick erst beim gemeinsamen Release (D46)
Comparison grid:
| Choice | Current | A Apply | B Keep | C Investigate | D Defer |
|---|---|---|---|---|---|
| R11 Reihenfolge | C7 in 1.8.0, pending | B1 wird wie geplant früh gebaut, aber erst mit C7 zusammen als 1.8.0 versioniert und ausgeliefert; vor dem Release kein Live-Stand; Änderungen am Schema bis dahin ohne neue Version (lokale Tabellen neu anlegen) | C7 in 1.8.0 ohne festgelegte Reihenfolge | nach C1 entscheiden | zurückstellen |
| D46 gemeinsames Release | approved | gleich | gleich | gleich | gleich |
| R1–R9 | approved | gleich | gleich | gleich | gleich |
| R10 | pending (Untersuchung) | pending | pending | pending | pending |
Question D60:
D60 — Teil C: Wie passen der frühe Bau von B1 und die Tour-Felder aus Teil C zusammen? Project: Attraction Manager (`ENIKY__travelworker_wp_plugin`), Spec C7 „in B1 1.8.0“, Teil B baut B1 als ersten Schritt; Fund O9 der Zweitprüfung. ELI10: Der Attraction Manager bekommt in Teil B neue Tabellen (Version 1.8.0). Teil C braucht darin noch Felder für Touren und Bilder, deren genaue Form erst der Testabruf klärt. Würde B1 vorher live gehen, bräuchte es gleich wieder eine neue Version. Da Teil B und C ohnehin zusammen live gehen (D46): (A) B1 wird früh gebaut, aber erst zusammen mit den Tour-Feldern als 1.8.0 abgeschlossen; bis dahin dürfen sich die Tabellen lokal noch ändern. (B) Nichts festlegen. (C) Nach dem Testabruf entscheiden. (D) Zurückstellen. Recommendation: A because es ohne Mehraufwand zum gemeinsamen Release passt und eine zusätzliche Schema-Version vermeidet. Pros / cons: ✅ A: eine Version, klare Reihenfolge ❌ A: B1 bleibt bis Teil C „offen“ ✅ B: flexibel ❌ B: Gefahr einer Zwischenversion ✅ C: mehr Wissen ❌ C: verzögert B1-Planung ✅ D: nichts zu tun ❌ D: Konflikt bleibt. Net: kein Mehraufwand.
Header: Reihenfolge
Options:
A) Apply (recommended)
B1 früh bauen, aber erst mit C7 zusammen als 1.8.0 abschließen und ausliefern; bis zum Release lokale Schema-Änderungen ohne neue Version. Aufwand: keiner. Risiko gering.
B) Keep
C7 „in 1.8.0“ ohne festgelegte Reihenfolge. Aufwand: keiner. Risiko: evtl. Zwischenversion 1.8.1.
C) Investigate
Nach C1 entscheiden; bis dahin pending. Aufwand: später. Risiko: offen.
D) Defer
Zurückstellen. Aufwand: keiner. Risiko: Konflikt bleibt.

State: approved
Actual answer: A) Apply (D60, 11.12.2026)
Accepted scope: B1 wird früh gebaut, aber erst zusammen mit C7 als AM 1.8.0 abgeschlossen und ausgeliefert; bis zum gemeinsamen Release (D46) ändern sich die Tabellen lokal ohne neue Version. Spec C7, Reihenfolge angepasst.
History: —

### R12: TODO – dauerhaft weggefallene Touren
Finding: TODO-Vorschlag, INFORMATIONAL, confidence 6/10, Spec C2/C5 (`unavailable_since_*`, kein Aufräumen), Reviewer Claude
Plan baseline: weggefallene Touren bleiben in der Liste (rücken bei Rückkehr wieder an ihre Position)
Runtime evidence: kein Code; Menge unbekannt
Comparison grid:
| Choice | Current | A | B | C |
|---|---|---|---|---|
| R12 TODO | keins | Eintrag in TODOS.md (P3): Touren, die länger als 90 Tage in beiden Sprachen weg sind, in Filament als „dauerhaft weg“ markieren und löschbar machen | kein Eintrag | jetzt bauen |
Question D61:
D61 — Teil C: Soll das Aufräumen dauerhaft weggefallener Touren als TODO notiert werden? Project: ENIKY__travelworker, TODOS.md; Spec C2/C5. What: Touren, die länger als 90 Tage in DE und EN nicht mehr angeboten werden, in Filament kennzeichnen und löschbar machen. Why: Die Listen wachsen sonst mit toten Einträgen. Pros: übersichtliche Listen. Cons: kleiner Zusatzcode. Context: Teil C behält weggefallene Touren absichtlich, damit sie bei Rückkehr wieder an ihre Stelle rücken. Depends on: Teil C umgesetzt. ELI10: Es geht nur um eine Notiz für später. Recommendation: A because es erst nach einigen Monaten Betrieb relevant wird und jetzt nichts blockiert. Pros / cons: ✅ A: nicht vergessen ❌ A: ein Eintrag mehr ✅ B: nichts ❌ B: kann vergessen werden ✅ C: gleich erledigt ❌ C: Zusatzumfang ohne akuten Bedarf. Net: A kostet 1 Minute.
Header: TODO
Options:
A) Add to TODOS.md (recommended)
Eintrag P3 in TODOS.md unter „Reisezeit“: weggefallene Touren nach 90 Tagen kennzeichnen und löschbar machen. Aufwand: 1 min. Risiko keins.
B) Skip
Kein Eintrag. Risiko: tote Einträge sammeln sich unbemerkt.
C) Build it now
In Teil C mit umsetzen (Mensch ~3 h / CC ~10 min). Risiko gering, Umfang wächst.

State: approved
Actual answer: A) Add to TODOS.md (D61, 11.12.2026)
Accepted scope: TODOS.md-Eintrag „Dauerhaft weggefallene Touren aufräumen“ (P3, S) unter „Reisezeit / Klimadaten“.
History: —

Approval readiness: PASS. Geprüft: Scope D49; R1 (D50), R2 (D51), R3 (D52), R4 (D53), R5 (D54), R6 (D55, Regressionsvertrag), R7 (D56), R8 (D57), R9 (D58), R11 (D60), R12 (D61); Pflichtarbeit O1, O3, O4, O6, O7, O8, O10, O11 und A6–A7 als notwendige Umsetzung freigegebener Entscheidungen; R10 (D59) bewusst offen: nur Untersuchung freigegeben, Rundung pending.

## Review-Ergebnis Teil C

### Reality rows
| premise | claim | file:line receipt | verdict |
|---|---|---|---|
| Suchparameter am Ort | `viator_destination_id`, `viator_tags`, `gyg_radius_km` | `database/migrations/2026_12_09_193533_create_places_table.php:25–27` | true |
| Push nur DE | `LANGUAGE = 'de'` | `app/Services/PlacePushService.php:12` | true (B0 nötig) |
| Push-Timeout | 20 s, 3 Versuche in 85 s | `app/Services/WordPressApiService.php:25–27` | true |
| Golden-Test | `assertSame` ganzer Payload | `tests/Feature/PlacePayloadBuilderTest.php:85–90` | true |
| GYG-API | `coordinates[]`, `/1/tours/{id}`, `X-ACCESS-TOKEN`, `cnt_language`, `currency` | Context7 `getyourguide/partner-api-spec` | true |
| Viator Suche | `POST /partner/products/search`, `version=2.0` | partnerresources.viator.com (Search API) | true |
| Viator Inaktiv-Signal, Partner-Parameter, Bildregeln, Preisquelle | — | keine | unverified (C1, Partnerbedingungen) |
unverified=4

REALITY: premise-table finding 4 Viator-Annahmen unverifiziert, nach C1 verlegt docs/superpowers/specs/2026-12-11-reisezeit-touren-design.md:27
REALITY: already-done pass keine Tour-/Viator-/GYG-Commits auf origin/main seit 09.12. app/Services/PlacePayloadBuilder.php:64
REALITY: surface-check finding Viator-Endpunkte nur teilweise belegt, `tours:check` neu; `travel:push` existiert app/Console/Commands/PushPlacesToWordPress.php:16
REALITY: binding-decisions pass D39/D40/D41/D46 aus Teil B eingehalten (HTML aus Travelworker, Kampagnen-ID, gemeinsames Release) docs/superpowers/specs/2026-12-10-reisezeit-plugin-design.md:110
REALITY: numbers pass 15 Bilder je Sprache [measured: 5 Saisons × 3 gezeigte Touren, docs/superpowers/specs/2026-12-11-reisezeit-touren-design.md:54]; 300 Anfragen/Tag [estimated]
REALITY: deferred-asks pass kein verknüpftes Issue docs/superpowers/specs/2026-12-11-reisezeit-touren-design.md:1
REALITY: pr-count finding 3 PRs (Travelworker, AM, eniky-travel), gemeinsam mit Teil B; kein ship-policy.json docs/superpowers/specs/2026-12-11-reisezeit-touren-design.md:134

### NOT in scope
- Rundung von Bewertung/Anzahl (R10/D59): erst nach 7 Tagen Messung entscheiden.
- Aufräumen dauerhaft weggefallener Touren: TODO (D61).
- Weitere Anbieter (z. B. Klook, Tiqets): nicht angefragt.
- Buchung oder Verfügbarkeitskalender auf der Seite: nur Links zum Anbieter.

### What already exists
- `CdsClient` als Muster für die Anbieter-Clients (Http, Timeout, Fehlerklasse).
- `PlacePushService` und `WordPressApiService::pushPlace()` für den Push (nach B0 je Sprache).
- `ClimateNotifier::notify()` für die Glocke, wiederverwendet.
- `ComputeClimateNormals` als Muster für Jobs (`tries = 1`, `timeout = 85`).
- Relation Manager am `PlaceResource` (Monate, Events) als Muster für „Touren“; `reorderable()` wird im Projekt schon genutzt (`ListicleResource.php:130`).
- Widget-Muster „Travelworker erzeugt HTML, WP speichert“ (Projekt-CLAUDE.md).

### Ablauf
```
Filament: Suchen (Saisonfilter) ─▶ Viator/GYG ─▶ Auswahl ─▶ place_tours (Status je Sprache)
                                                     │ Änderung
tours:check (nachts) ─▶ CheckPlaceTours(Ort, Sprache) ─▶ fetch je Tour ─▶ Status/Inhalt
                                                     │                    └▶ Meldung (≤3 / <3)
                                                     ▼
                        TourHtmlRenderer(Ort, Saison, Sprache) ─▶ PlacePayloadBuilder(tours)
                                                     ▼ Hash geändert
                        PushPlaceToWordPress(Ort, Sprache, unique, +30 s) ─▶ AM POST places/{key}
AM: kses ─▶ <img> fehlender Bilder entfernen ─▶ speichern (Hash ohne tours) ─▶ am_travel_place_saved
    └▶ WP-Cron: Bilder laden ─▶ HTML ergänzen ─▶ Cache leeren
eniky-travel: tours[saison] ─▶ {et_campaign} ersetzen ─▶ Baustein „Touren“
```

### Failure modes
| Pfad | Realistischer Fehler | Test / Behandlung | Sichtbar? |
|---|---|---|---|
| Prüfung | Anbieter 5xx/429 | nichts ändern, Test | still, aber ohne Schaden |
| Prüfung | Tour weggefallen | Ersatz rückt nach, Meldung bei ≤ 3 | ja: Glocke |
| Prüfung | DE-Anfrage liefert EN-Text | gilt als unavailable (O8), Test | ja: Ersatz/Meldung |
| Push | WordPress nicht erreichbar | Job schlägt fehl, `push_hash` alt, nächster Lauf sendet (A8), Test | ja: failed job |
| AM | Bild-Download scheitert | Karte ohne Bild, Test | ja (sichtbar ohne Bild) |
| AM | Platzhalter zerstört | `WP_HTML_Tag_Processor`, Test (O4) | ja durch Test |
| Render | keine aktive Tour | `null`, kein Baustein, Test | ja |
Kritische Lücken: 0.

### Parallelisierung
| Step | Modules touched | Depends on |
|---|---|---|
| C1 Testabruf | config, tests/fixtures | — |
| C2–C6 Travelworker | app/, database/, tests/ | C1, B0 |
| C7 AM | attraction-manager/includes, src/tests | B1, C1 (Felder) |
| C8/B5 eniky-travel | inc/reisezeit | B2, C7-Vertrag |
| R10 Messung | — | C1 + 7 Tage |
Lane A: C1 → C2 → C3 → C4 → C5 → C6 (Travelworker, nach B0). Lane B: C7 (AM, nach B1). Lane C: C8 mit B5 (eniky-travel). Ausführung: C1 zuerst; dann A und B parallel; C nach dem C7-Vertrag. Konflikte: die Vertragsdatei `tours-contract.html` liegt in A und B, sie wird in A erzeugt und nach B kopiert.

## Implementation Tasks
Synthesized from this review's findings. Each task derives from a specific finding above. Run with Claude Code or Codex; checkbox as you ship. Teil-B-Aufgaben B0–B8 bleiben wie im Teil-B-Review (übernommen in die Aufgabenliste).

- [ ] **C1 (P1, human: ~4h / CC: ~20min)** — Travelworker — Testabruf Korfu Viator/GYG
  - Surfaced by: S1, O3, O8, O11, D54
  - Files: tests/fixtures, config/services.php
  - Verify: Aufzeichnungen vorhanden; offene Punkte (Inaktiv-Signal, Preisquelle, Sprach-Rückfall, Datumsfilter, Bild-Domains) beantwortet
- [ ] **C2 (P1, human: ~4h / CC: ~15min)** — Travelworker — Tabelle place_tours, Modell, Enums, tour_alerts
  - Surfaced by: R1/D50, A6, D49
  - Files: database/migrations, app/Models/PlaceTour.php, app/Enums
  - Verify: `php artisan test --compact --filter=PlaceTour`
- [ ] **C3 (P1, human: ~1 Tag / CC: ~30min)** — Travelworker — Clients und TourOffer
  - Surfaced by: D49, O8, D54
  - Files: app/Services/ViatorClient.php, GetYourGuideClient.php, TourOffer.php
  - Verify: `php artisan test --compact --filter=TourClient`
- [ ] **C4 (P1, human: ~1 Tag / CC: ~40min)** — Travelworker — Relation Manager „Touren“
  - Surfaced by: C3, D54, A7, O7
  - Files: app/Filament/Resources/PlaceResource/RelationManagers/ToursRelationManager.php
  - Verify: Livewire-Tests
- [ ] **C5 (P1, human: ~1 Tag / CC: ~30min)** — Travelworker — Renderer, Vertragsdatei, Payload, Golden-Test
  - Surfaced by: D53, D55, D56
  - Files: app/Services/TourHtmlRenderer.php, PlacePayloadBuilder.php, tests/fixtures/tours-contract.html, lang/en
  - Verify: `php artisan test --compact --filter=PlacePayloadBuilder`
- [ ] **C6 (P1, human: ~1 Tag / CC: ~40min)** — Travelworker — Prüfung, Jobs, Meldungen
  - Surfaced by: O1, O7, D58, A8
  - Files: app/Console/Commands, app/Jobs, app/Console/Kernel.php
  - Verify: `php artisan test --compact --filter=Tours`
- [ ] **C7 (P1, human: ~2 Tage / CC: ~1h)** — Attraction Manager — tours, kses, Hash, Bilder per Cron
  - Surfaced by: D51, D52, D56, D57, D60, O4, O6, O10, O11
  - Files: src/attraction-manager/includes, src/tests
  - Verify: `cd src && vendor/bin/phpunit`
- [ ] **C8 (P2, human: ~1h / CC: ~10min)** — Travelworker — Änderungsrate messen, R10 entscheiden
  - Surfaced by: O5, R10/D59
  - Files: —
  - Verify: Messwerte 7 Tage, neue Entscheidung im Ledger
- eniky-travel-Teil (C8 der Spec) läuft in Teil-B-Aufgabe B5.

### Unresolved decisions
Unresolved decisions that may bite you later:
- R10 (D59): Rundung von Bewertung und Anzahl im Tour-HTML. Nur die Untersuchung ist freigegeben; bis zur Entscheidung kann jede Nacht ein Push mit Cache-Leerung entstehen.

### Completion summary
- Step 0: Scope Challenge — scope accepted as-is (D49 Original arrangement)
- Reality rows: 7/7 applicable rows emitted, 4 unverified premises (Viator, nach C1 verlegt)
- Architecture Review: 7 issues found
- Code Quality Review: 0 issues found
- Test Review: diagram produced, 2 gaps identified
- Performance Review: 1 issue found
- NOT in scope: written
- What already exists: written
- TODOS.md updates: 1 item proposed to user (D61 added)
- Failure modes: 0 critical gaps flagged
- Unresolved decisions: 1 in this review (R10)
- Outside voice: Claude-Plan-Agent (native fallback, Codex nicht installiert), completed, 11 findings
- Parallelization: 3 lanes, 2 parallel / 1 sequential
- Lake Score: 0/0 → N/A (keine Completeness-Bewertungen)

## GSTACK REVIEW REPORT

| Review | Trigger | Why | Runs | Status | Findings |
|--------|---------|-----|------|--------|----------|
| CEO Review | `/plan-ceo-review` | Scope & strategy | 0 | — | — |
| Outside Review | Claude-Subagent (native fallback, Codex nicht installiert) via `/plan-eng-review` | Independent 2nd opinion | 3 | issues_found | 11 findings (Teil C): 8 als Pflichtarbeit übernommen, 3 entschieden (D58, D59 Untersuchung, D60) |
| Eng Review | `/plan-eng-review` | Architecture & tests (required) | 3 | ISSUES OPEN | 10 issues, 0 critical gaps |
| Design Review | `/plan-design-review` | UI/UX gaps | 0 | — | — |
| DX Review | `/plan-devex-review` | Developer experience gaps | 0 | — | — |

- **OUTSIDE COVERAGE:** Codex nicht installiert; native Fallback (Claude-Plan-Agent) im 5-Minuten-Limit abgeschlossen (115 s), Phase plan-review, 11 Funde. Zählt nicht als externe Abdeckung.
- **VERDICT:** keine Review CLEAR; eng review required (Status issues_open, 1 offene Entscheidung).

**UNRESOLVED DECISIONS:**
- R10 (D59): Rundung von Bewertung/Anzahl im Tour-HTML, nach 7-Tage-Messung entscheiden
