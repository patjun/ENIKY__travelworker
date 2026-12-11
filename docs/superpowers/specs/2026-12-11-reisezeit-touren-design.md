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
- **Erster Schritt:** Testabruf Korfu mit beiden Zugängen (wie T3 in Teil A). Er klärt Endpunkte, Status-Werte, Affiliate-Parameter der URLs, Bildformate und Rate-Limits. Danach werden die Clients gegen aufgezeichnete Antworten (`Http::fake`) gebaut.

## C2 Travelworker: Daten

Neue Tabelle `place_tours`:

| Spalte | Inhalt |
| --- | --- |
| `place_id` | Fremdschlüssel, `cascadeOnDelete` |
| `season` | `overview`, `spring`, `summer`, `autumn`, `winter` (Enum wie die Saison-Werte in Teil B) |
| `provider` | `viator` oder `gyg` (Enum) |
| `product_code` | Code beim Anbieter |
| `position` | Reihenfolge innerhalb der Saison |
| `status` | `active`, `unavailable`, `unknown` (noch nie geprüft) |
| `content` | JSON je Sprache: Titel, Bild-URL, Bewertung, Anzahl, Preis ab, Dauer, Ziel-URL. Wird bei jeder Prüfung ganz ersetzt |
| `checked_at`, `unavailable_since` | letzte erfolgreiche Prüfung, Zeitpunkt des Wegfalls |

Unique (`place_id`, `season`, `provider`, `product_code`). `status` und `position` sind eigene Spalten, weil die Auswahl der gezeigten Touren danach filtert und sortiert. Der Inhalt je Sprache wird immer ganz gelesen und geschrieben, deshalb JSON.

**Gezeigt** werden je Saison die ersten drei Touren mit `status = active`, sortiert nach `position`. `unknown` zählt nicht als aktiv.

## C3 Travelworker: Auswahl in Filament

- Relation Manager „Touren“ an der `PlaceResource`, Tabs oder Filter je Saison, Reihenfolge per Drag-and-drop (`reorderable('position')`), Spalten: Anbieter, Titel (DE), Status, zuletzt geprüft, „gezeigt“ (ja/nein).
- Aktion „Touren suchen“ je Saison: Modal mit den Treffern beider Anbieter (Suchparameter des Orts, Sprache DE), Mehrfachauswahl, „Hinzufügen“ hängt die gewählten Touren ans Ende. Schon gewählte Touren sind markiert.
- Nach dem Hinzufügen wird jede neue Tour sofort einmal in DE und EN abgerufen (`fetch`). So stehen Status und Inhalte für beide Sprachen fest.
- Löschen und Umsortieren lösen das Neuerzeugen und den Push aus (C5).
- Berechtigung wie bei den Orten (`edit places`).

## C4 Travelworker: HTML

- `TourHtmlRenderer::render(Place $place, string $season, string $language): ?string`. Ohne aktive Tour gibt er `null` zurück, dann erscheint der Baustein nicht.
- Markup mit Klassenpräfix `et-rz-tour`, damit es zum CSS in eniky-travel passt. Je Tour eine Karte: Bild, Titel, Bewertung, Dauer, „ab … €“, Anbieter, Link mit `rel="sponsored nofollow noopener"` und `target="_blank"`. Darüber der Werbehinweis aus Teil B5 in der Sprache der Seite. Texte DE fest, EN über Übersetzungsschlüssel (`lang/en`).
- **Kampagnen-ID:** Die URLs enthalten den Platzhalter `{et_campaign}`. eniky-travel ersetzt ihn beim Ausgeben durch die Kampagnen-ID der Seite (D41, mit Überschreibung durch die Redaktion). So bleibt die Kampagnen-Logik an einer Stelle.
- Alle Texte aus den APIs werden escaped (`e()`). Bild- und Ziel-URLs nur mit `https` und nur von den Domains der Anbieter.

## C5 Travelworker: Prüfung und Push

- Command `tours:check` läuft täglich (`app/Console/Kernel.php`, nachts, `withoutOverlapping`). Es stößt je Ort einen Job `CheckPlaceTours` an.
- Der Job ruft je gewählter Tour `fetch` in DE und EN auf:
  - Antwort „aktiv“ → `status = active`, Inhalt ersetzen, `checked_at` setzen.
  - Antwort „nicht mehr angeboten“ (Status inaktiv oder 404) → `status = unavailable`, `unavailable_since` setzen.
  - Netzwerkfehler, 429, 5xx → nichts ändern. Ein Ausfall beim Anbieter tauscht keine Touren aus.
  - Wird eine Tour wieder aktiv, rückt sie an ihre alte Position zurück.
- Danach erzeugt der Job das HTML aller fünf Seiten je Sprache neu. Hat sich etwas geändert (Hash wie in Teil A, `push_hash` je Sprache), pusht er den Ort über `PlacePushService`.
- **Meldungen (Glocke, wie `ClimateNotifier`):** Hat eine Saison weniger als drei aktive Touren, gibt es eine Meldung „Korfu · Herbst: nur noch 2 Touren“. Eine weitere Meldung kommt erst, wenn sich der Stand wieder ändert.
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
- `providers` verliert `viator_destination_id`, `viator_tags` und `gyg_location`, weil WordPress sie nicht mehr braucht. Es bleibt `stay22`. Die Felder bleiben am Ort in Travelworker, denn sie dienen dort der Suche.

## C7 Attraction Manager (in B1 1.8.0)

- Spalte `tours` (JSON, nullable) in `{prefix}eniky_places`. Der Inhalt wird immer ganz geschrieben und gelesen.
- Prüfung: Schlüssel nur aus den fünf Saisons, Werte String oder `null`. Das HTML wird mit `wp_kses` und einer festen Liste erlaubter Tags und Attribute gespeichert (section, div, article, h3, p, span, a mit `href`/`rel`/`target`/`class`, img mit `src`/`alt`/`loading`/`width`/`height`/`class`). Nur `https`-URLs.
- `am_get_travel_place()` gibt `tours` mit zurück.
- Tests: Prüfung, kses-Filter (Skript wird entfernt), `tours` fehlt → alte Werte bleiben.

## C8 eniky-travel (in B5)

- Der Baustein „Touren“ gibt `tours[season]` aus, nachdem `{et_campaign}` durch die URL-kodierte Kampagnen-ID ersetzt wurde. Ist der Wert leer, gibt es keinen Baustein.
- CSS für `et-rz-tour*` in der Bausteindatei aus Teil B.
- Tests: Platzhalter wird ersetzt, leer → kein Baustein, ohne AM → kein Baustein.

## Offene Fragen für das Review

- **Q1 Bilder:** Bilder direkt vom CDN der Anbieter laden (Drittanbieter-Anfrage beim Seitenaufruf, DSGVO und Consent) oder in Travelworker herunterladen und mitschicken bzw. in WordPress ablegen? Oder Karten ohne Bilder?
- **Q2 dateModified:** Soll ein Tourentausch `changed_at` (und damit `dateModified` und Sitemap-`lastmod`, D42) ändern? Vorschlag: nein, `tours` geht nicht in `payload_hash` ein, löst aber den Cache-Löschlauf aus.
- **Q3 Preis:** „ab … €“ anzeigen? Preise ändern sich, der Stand ist höchstens einen Tag alt.
- **Q4 Saisonfilter bei der Suche:** Suche je Saison mit Datumsbereich (nur Touren, die in den Monaten angeboten werden) oder ohne Datum?
- **Q5 EN-Verfügbarkeit:** Was passiert, wenn eine Tour nur in einer Sprache angeboten wird? Vorschlag: Der Status gilt je Sprache, die Liste je Sprache rückt getrennt nach.

## Reihenfolge

1. C1 Testabruf Korfu mit beiden Zugängen, Antworten aufzeichnen
2. C2 Tabelle, Modell, Enum; C1 Clients gegen die Aufzeichnungen
3. C3 Filament-Auswahl; Korfu-Touren für alle fünf Seiten wählen
4. C4 HTML, C5 Prüfung und Push, C6 Payload
5. C7 im Attraction Manager zusammen mit B1, C8 in eniky-travel zusammen mit B5
6. Abnahme lokal DE und EN, dann gemeinsames Release mit Teil B

## Abnahme

- Korfu: jede der fünf Seiten zeigt in DE und EN drei Touren mit funktionierenden Affiliate-Links und Kampagnen-ID.
- Eine Tour wird im Test auf „nicht mehr angeboten“ gesetzt: Nach `tours:check` steht die Ersatztour auf der Seite, ohne Handarbeit.
- Viator-Schlüssel entfernt: GYG-Touren laufen weiter, keine Fehler auf der Seite.
- Anbieter nicht erreichbar: Die Touren bleiben unverändert.
- Weniger als drei aktive Touren: Meldung in der Glocke.
