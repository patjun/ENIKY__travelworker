# Reisezeit-Seiten: Klimadaten in Travelworker

Grundlage: Prompt „Reisezeit-Seiten mit Travelworker und eniky travel plugin“ vom 09.12.2026. Dieses Dokument hält fest, wo die Umsetzung davon abweicht, und beschreibt Teil A (Travelworker) im Detail. Teil B (WordPress) ist nur so weit beschrieben, wie Teil A davon abhängt; er bekommt vor der Umsetzung eine eigene Spec.

## Absicht

Pro Ort gibt es fünf Seiten auf vonortzuort.reisen: „Beste Reisezeit“ und je eine Seite für Frühling, Sommer, Herbst und Winter. Texte schreibt die Redaktion in WordPress, alle Zahlen kommen aus Travelworker. Travelworker holt Klimadaten von Copernicus (ERA5), berechnet Monatswerte, nimmt die Pflege von Monatsbewertungen und Events auf und schickt alles per HTTPS an das Plugin. WordPress fragt Travelworker nie ab.

Testorte: Korfu, Lissabon, Porto, Asturien. Weitere Orte nur über Daten.

## Entscheidungen von Patrick (09.12.2026)

- **Plugin:** Teil B wird ein Modul im bestehenden Plugin Attraction Manager, kein eigenes „eniky travel plugin“. Namespace der REST-API deshalb `attraction-manager/v1`.
- **Orte:** neue Tabelle `places`. `cities` hat keine Koordinaten, keiner der Testorte ist dort angelegt, und Asturien ist eine Region.
- **Zugang zu WordPress:** die vorhandenen Werte `WORDPRESS_DE_*` aus `config/wordpress.php` und der Benutzer `travelworker` mit der Rolle `attraction_api`. Keine neuen `WP_PUSH_*`-Variablen. Keine HMAC-Signatur in Version 1.
- **Andrang:** `ruhig`, `mittel`, `voll`.
- **Kein ACF** im Plugin. Redaktionsfelder über `register_post_meta` und eigene Meta-Boxen.
- **Travelworker läuft live** auf bloghelper.eniky.net (siehe [DEPLOYMENT.md](../../DEPLOYMENT.md)). Die Redaktion pflegt dort, und der Live-Travelworker pusht an das Live-WordPress. Lokal wird entwickelt und an `vonortzuort.test` gepusht. Python wird nicht gebraucht (Review R8).
- **Aktualisierung nach jeder Jahreszeit**, nicht einmal im Januar.

## Datenquelle: ERA5-Land und ERA5 als Zeitreihen

Zwei Datasets aus dem Copernicus Climate Data Store, beide CC-BY 4.0 (Review D19, nach dem Testabruf Korfu am 10.12.2026):

| Zweck | Dataset | Variablen | Raster | Koordinate |
| --- | --- | --- | --- | --- |
| Luft und Niederschlag | `reanalysis-era5-land-timeseries` | `2m_temperature` (K), `total_precipitation` (m) | 0,1°, nur Land | `land_lat`/`land_lon` |
| Wassertemperatur | `reanalysis-era5-single-levels-timeseries` | `sea_surface_temperature` (K) | 0,25° | `sea_lat`/`sea_lon` |

- Beide werden täglich aktualisiert, etwa **5 Tage hinter der Gegenwart** (laut CDS-Formular am 10.12.2026: Daten bis 04.12.). Die jüngsten Tage sind vorläufig und können später leicht korrigiert werden.
- ECMWF nennt die Zeitreihen „experimental“, das Format kann sich ändern. Ersatz wären die gerasterten Datasets (TODOS.md).
- Zugang: CDS-Account, Personal Access Token in `.env` (`CDSAPI_URL`, `CDSAPI_KEY`), Lizenz „CC-BY licence“ auf der CDS-Website akzeptieren (erledigt 10.12.2026). Quellenangabe auf den Seiten nötig (Teil B).

### Abruf (getestet 10.12.2026)

- **Abschicken:** `POST {CDSAPI_URL}/retrieve/v1/processes/{dataset}/execution`, Header `PRIVATE-TOKEN`, Body `{"inputs": {"variable": [...], "location": {"longitude": x, "latitude": y}, "date": ["YYYY-MM-DD/YYYY-MM-DD"], "data_format": "csv"}}`. Antwort `jobID`, `status: accepted`.
- **Status:** `GET .../retrieve/v1/jobs/{jobID}` → `status` `accepted`, `running`, `successful` oder `failed`. Beim Test fertig nach 15–20 Sekunden für ein Jahr.
- **Ergebnis:** `GET .../retrieve/v1/jobs/{jobID}/results` → `asset.value.href` (ZIP, ohne Token herunterladbar, Object Store), `file:size`, `file:checksum` (MD5).
- **Inhalt:** ZIP mit CSV-Dateien, Stundenwerte, `valid_time` als `YYYY-MM-DD HH:MM:SS` in **UTC**, Kopfzeile mit Spaltennamen.
  - ERA5-Land: **eine CSV je Variable**, `valid_time,t2m,latitude,longitude` und `valid_time,tp,latitude,longitude`. Koordinate ist der Rasterpunkt (Korfu 39,62/19,92 → 39,6/19,9).
  - ERA5: eine CSV mit allen Variablen, `valid_time,sst,latitude,longitude`. Korfu Meer → 39,5/20,0.
  - Spalten über die Kopfzeile zuordnen, nicht über die Position (die Reihenfolge wechselt, z. B. `t2m,sst,tp`).
- **Niederschlag** ist in beiden Zeitreihen schon stündlich (nicht aufsummiert): stündliche Werte summieren, der Wert zum Zeitpunkt t gehört zur Stunde t−1.

### Ergebnis Testabruf Korfu 2025 (R12)

| | Aug. Höchst | Aug. Tiefst | Jahresniederschlag |
| --- | --- | --- | --- |
| ERA5 0,25° (alle 3 geprüften Punkte sind Meer) | 27,0 °C | 24,5 °C | 1 478 mm |
| ERA5-Land 0,1° (39,6/19,9) | 28,0 °C | 23,0 °C | 1 443 mm |
| Referenz Station 1991–2020 (Prompt) | 32,6 °C | | |

Voller Abruf Korfu ERA5-Land 31.12.1990–01.12.2026 in einem Stück (10.12.2026): fertig nach 37 s, ZIP 4 MB, Einlesen 13 119 Tage in 1,9 s bei 87 MB Speicher. Eine Teilung in 10-Jahres-Blöcke ist damit vorerst nicht nötig. Ergebnis 1991–2020: August 27,1/23,2 °C, Dezember 201 mm (Referenz 195 mm).

ERA5 hat auf Korfu keinen Landpunkt, die „Lufttemperatur“ war Meeresluft. ERA5-Land trennt Tag und Nacht, bleibt aber etwa 4 °C unter den Stationshöchstwerten (Glättung der Rasterzelle an der Küste). Patrick hat entschieden: Werte unverändert veröffentlichen, mit Quellenangabe (D19). Die Plausibilitätsprüfung (D9) vergleicht ERA5-Land mit ERA5-Land und ist davon nicht betroffen. Stationswerte in `climate_references` würden dagegen dauerhaft anschlagen; nach D5 übernimmt die Freigabe die eigenen Werte 1991–2020 als Referenz.

## Teil A: Travelworker

### A1 Orte, Monatsbewertungen, Events

**`places`**

| Spalte | Inhalt |
| --- | --- |
| `key` | eindeutig, z. B. `korfu` |
| `name_de`, `name_en` | |
| `country_id` | optional |
| `timezone` | z. B. `Europe/Athens` |
| `land_lat`, `land_lon` | Luft und Regen; auch Koordinate für GetYourGuide und Stay22 |
| `sea_lat`, `sea_lon` | Wassertemperatur, optional |
| `viator_destination_id`, `viator_tags` (JSON) | |
| `gyg_radius_km` | |
| `wp_category_slug` | Hauptkategorie in WordPress, z. B. `korfu` |
| `climate_status` | `none`, `ok`, `review`, `released` |
| `climate_notes` (JSON), `climate_computed_at`, `pushed_at` | |

**`place_months`** (eindeutig je Ort und Monat): `rating_weather` und `rating_swim` als `green`/`yellow`/`red`, `crowds` als `ruhig`/`mittel`/`voll`.

**`place_events`**: `date_start`, `date_end`, `title_de`, `title_en`. Der Monat im JSON ergibt sich aus `date_start`.

**`climate_references`**: Referenzwerte für die Plausibilitätsprüfung je Ort, Monat und Kennzahl (`temp_max`, `temp_min`, `precip_mm`, `sea_temp`), mit Quelle als Text. Werte für Korfu 1991–2020 aus dem Prompt: August-Höchstwert 32,6 °C, Dezember-Niederschlag 195 mm, Oktober-Wassertemperatur 22 °C.

Enums in `app/Enums`, Pflege in Filament: `PlaceResource` mit Unterbereichen für Monate, Events und Referenzwerte. In der Ansicht des Orts: berechnete Monatswerte beider Perioden, Plausibilitätsstatus mit Hinweisen, Liste der Abrufe, Aktionen „Klimadaten abrufen“, „Neu berechnen“, „JSON ansehen“, „Freigeben“ (bei `review`) und „An WordPress senden“.

### A2 ERA5-Abruf

Der Live-Worker ist auf kurze Jobs ausgelegt (85 Sekunden, `retry_after` 90, eine Queue). Ein ERA5-Abruf kann aber Minuten bis Stunden in der Warteschlange von Copernicus liegen. Deshalb kein langer Job, sondern Abschicken und Nachfragen wie bei DataForSEO:

1. **Abschicken:** Job `SubmitEra5Request` schickt die Anfrage über einen kleinen `CdsClient` (Laravel `Http`) an die CDS-Retrieve-API und speichert die Job-ID. Eintrag in `climate_imports` mit Status `submitted` (Review R8: kein Python).
2. **Nachfragen:** Command `climate:check-pending`, im Scheduler alle 5 Minuten. Für jeden offenen Abruf fragt `CdsClient` den Job-Status ab. Bei `successful` startet der Job `ProcessEra5Result` (laden und einlesen, Review D2), bei `failed` wird der Fehler gespeichert. Abrufe, die nach 48 Stunden noch offen sind, werden `failed` mit „Zeitüberschreitung“ und lösen eine Benachrichtigung aus (Review R6).
3. **Laden und Einlesen:** `ProcessEra5Result` holt über `CdsClient` den Ergebnis-Link, lädt die Datei, legt sie unter `storage/app/climate/{key}/{target}/` ab, liest sie ein und schreibt Tageswerte (A3).
4. Sind alle Abrufe eines Durchlaufs fertig, startet `ComputeClimateNormals`.

- Alle Aufrufe mit Laravel `Http` und Timeout unter 85 Sekunden, auf der Queue `default` (Review R1). Der Live-Worker bleibt unverändert.
- `CDSAPI_URL` und `CDSAPI_KEY` stehen in `config/services.php`. Die REST-API des CDS wird direkt aus Laravel angesprochen (Review R8, Entscheidung gegen die ursprüngliche Prompt-Vorgabe); Endpunkte und Header werden beim Testabruf gegen `ecmwf-datastores-client` geprüft.
- **`climate_imports`:** Ort, Ziel (`land`/`sea`), Variablen, Zeitraum, Anfrage-ID, Status (`submitted`, `downloaded`, `imported`, `failed`), Dateipfad, Fehler, Zeitstempel.
- **Erster Abruf eines Orts:** 1991-01-01 bis zum letzten vollständig verfügbaren Monat, getrennt nach Land und Meer. Lehnt das CDS den Zeitraum ab, wird in Blöcke von 10 Jahren geteilt, notfalls in Jahre.
- **Abfrage je Zeitraum mit einem Tag Puffer** an beiden Enden, damit auch die Ortstage an den Rändern vollständig sind.

### A3 Berechnung

Zwei Stufen, jede einzeln neu startbar ohne erneuten Download:

**Tageswerte** (`climate_days`: Ort, Datum, `temp_max`, `temp_min`, `precip_mm`, `sea_temp`)

- Kelvin − 273,15 → °C, Meter × 1000 → mm.
- Stundenwerte in die Zeitzone des Orts umrechnen, dann pro Ortstag Max und Min der Temperatur, Summe Niederschlag, Mittel Wassertemperatur.
- Ein Tag zählt nur mit allen Stunden (23 oder 25 an Tagen mit Zeitumstellung). Unvollständige Tage werden nicht gespeichert.
- Ohne Meer-Koordinate oder ohne Werte (Rasterpunkt an Land) bleibt `sea_temp` leer.
- Command `climate:reimport {place}` liest alle gespeicherten Dateien erneut ein.

**Monatswerte und Perioden** (`climate_normals`: Ort, Periode, Monat, Kennzahlen, Jahre von–bis)

- Pro Monat eines Jahres: Mittel der Tagesmaxima und -minima, Summe Niederschlag, Regentage (Tagessumme ≥ 1,0 mm), Mittel Wassertemperatur. Ein Monat zählt nur, wenn alle Tage vorhanden sind.
- Pro Periode: Mittel über die Jahre. Temperaturen und Niederschlag auf eine Nachkommastelle, Regentage ganzzahlig. `sunshine_h` bleibt `null`.
- Perioden: `1991-2020` und `recent` = die **letzten fünf vollständigen Jahrgänge je Monat** (Review R4). Nach dem Herbst 2026 haben September bis November 2022–2026, die übrigen Monate 2021–2025.
- **Plausibilität:** Vergleich der Periode 1991–2020 mit `climate_references`. Abweichung über 2 °C oder über 25 % → `review`. Zusätzlich `review`, wenn einer Periode mehr als ein Jahrgang fehlt. Außerdem wird `recent` je Monat gegen 1991–2020 geprüft: Temperatur Δ > 3 °C oder Niederschlag außerhalb Faktor 0,2–5 → `review`; Tageswerte außerhalb physikalischer Grenzen (Luft −40…55 °C, Niederschlag 0…500 mm/Tag, Wasser −2…35 °C) lassen den Abruf scheitern (Review R7). Hat ein Ort keine Referenzwerte, ist der Status ebenfalls `review` (Hinweis „keine Referenzwerte“); bei der Freigabe werden seine Werte 1991–2020 als Referenzwerte übernommen (Review R3). Bei `review` wird nicht automatisch gepusht. Die Redaktion bekommt eine Benachrichtigung in der Glocke und kann in Filament freigeben.
- Tests mit kleiner Beispiel-CSV: Einheiten, Zeitzone, Zeitumstellung, unvollständige Tage, Regentag-Schwelle, fehlende Meerwerte, Plausibilität.

### A4 Aktualisierung nach jeder Jahreszeit

Umgesetzt als monatlicher Nachhol-Lauf (Review R10). Meteorologische Jahreszeiten: Frühling März–Mai, Sommer Juni–August, Herbst September–November, Winter Dezember–Februar.

- Scheduler **jeden Monat am 10.**: Command `climate:update` schickt für jeden Ort mit Klimadaten Abrufe für alle fehlenden Monate und die **letzten drei Monate** ab. Die letzten drei Monate werden damit dreimal geholt, so ziehen die endgültigen ERA5-Werte die vorläufigen ERA5T-Werte nach.
- Am 10. März, Juni, September und Dezember ist damit die gerade beendete Jahreszeit vollständig drin (5 Tage Verzug bei Copernicus).
- Danach läuft derselbe Ablauf wie in A2 und A3. Ist der Status `ok` oder `released`, wird gepusht, aber **nur wenn sich das JSON seit dem letzten erfolgreichen Push geändert hat** (Hash am Ort). Schlägt der Push fehl, gibt es eine Benachrichtigung in der Glocke und einen Log-Eintrag (Review R5).
- Fällt ein Lauf aus, holt der nächste Monat alles nach.

### A5 Push an WordPress

- Command `travel:push {place?} {--dry-run}` baut das JSON nach dem Datenvertrag und schickt es per `POST` an `/wp-json/attraction-manager/v1/places/{key}`. Mit `--dry-run` wird nur das JSON ausgegeben.
- `--dry-run` und „JSON ansehen“ in Filament nutzen denselben Builder.
- Gepusht werden kann jeder Ort. Der Block `climate` steht nur bei Status `ok` oder `released` im JSON; sonst fehlt er, und das Plugin behält die zuletzt gespeicherten Klimawerte (Review R11).
- Die englische Website kommt später über `WORDPRESS_EN_*`.

### Datenvertrag

Wie im Prompt, mit einer Änderung bei den Perioden (Review R4):

```json
"periods": {
  "1991-2020": [ {"month": 1, "year_from": 1991, "year_to": 2020, "temp_max": 14.0, "temp_min": 5.0, "precip_mm": 115.0, "rain_days": 8, "sea_temp": 15.0, "sunshine_h": null} ],
  "recent":    [ {"month": 9, "year_from": 2022, "year_to": 2026, "...": "..."} ]
}
```

`computed_at` ist das Datum der letzten Berechnung, das Plugin nutzt es für „Zuletzt aktualisiert“ und `dateModified`.

## Teil B: Abhängigkeiten im Plugin (Kurzfassung)

- **Anzeige der Perioden (D20, Patrick 10.12.2026):** Hauptwerte auf den Seiten sind die letzten 5 Jahre (`recent`), 1991–2020 steht als „langjähriges Mittel“ zum Vergleich daneben, z. B. „Juli 28,7 °C (langjähriges Mittel 26,3 °C)“. Begründung: aktuell für Reisende, Ausreißer-Jahre (Korfu November 2025: 532 mm) bleiben einordnbar. Travelworker ändert nichts, der Datenvertrag enthält beide Perioden; 1991–2020 bleibt Maßstab der Plausibilitätsprüfung.

- Modul im Attraction Manager, eigene Tabellen `{prefix}eniky_places`, `_climate`, `_months`, `_events`.
- REST `POST attraction-manager/v1/places/{key}`, Berechtigung `manage_travel_data`, die die Rolle `attraction_api` und Administratoren bekommen.
- Datensätze mit `review` werden angenommen, aber nicht angezeigt. Travelworker schickt `review` nur nach Freigabe mit Status `released`.
- Nach dem Speichern: Transients leeren und WP Rocket für die betroffenen Seiten leeren.
- Lokal: Multisite `vonortzuort.test` / `fromplacetoplace.test`, Permalinks `/%category%/%postname%/`, aktiv sind WP Rocket, Yoast, CPT UI, ACF Pro (wird nicht genutzt). Lokal fehlt der Benutzer `travelworker`.

## Nicht-Ziele (Teil A)

- Sonnenstunden (keine Quelle festgelegt).
- Vergleich „diese Saison gegenüber dem Mittel“ als eigener Wert.
- Ersatz-Abruf über das gerasterte ERA5-Dataset.
- Englische Website.

## Offene Fragen

1. ~~Jüngere Periode~~ entschieden in Review R4 (rollierend je Monat). Ursprünglich: Der Prompt hat `2021-2025` (letzte fünf volle Jahre). Bei Aktualisierung nach jeder Jahreszeit ändert sich so ein Zeitraum nur einmal im Jahr. Vorschlag: je Monat die letzten fünf vollständigen Jahrgänge, Schlüssel `recent` mit `year_from`/`year_to` je Monat. Nach dem Herbst 2026 hätten September bis November 2022–2026, die übrigen Monate 2021–2025.
2. ~~Automatischer Push~~ entschieden in Review R5: automatisch bei `ok`/`released`.
3. ~~Python auf dem Server~~ entfällt (Review R8).
4. **CDS-Token** fehlt noch. Bis dahin werden A1 und A3 mit Beispieldaten gebaut und getestet; Testabruf und Parser für das echte Format folgen.

## Reihenfolge

1. A1 Orte, Monate, Events, Referenzwerte, Filament; parallel legt Patrick den CDS-Token an
2. Testabruf Korfu Land+Meer über ein Jahr, Format in dieser Spec festhalten (Review R9)
3. A3 Berechnung mit der echten Datei als Testgrundlage, dann A2 komplett
4. B1, B2, B4 im Plugin, dann A5 erster Push Korfu an `vonortzuort.test`
5. B3, B5, B7, B6, weitere Orte

## Plan-Review (gstack /plan-eng-review, 09.12.2026)

Ziel der Review: dieses Dokument, Branch `feature/travel-seasons`.

### Scope-Record

feature answers: keine Streichungen vorgeschlagen; D1 „Direkt reviewen“; structure: B Smaller arrangement (D2); accepted scope: alle Funktionen aus Teil A wie oben, angeordnet mit 3 Jobs (`SubmitEra5Request`, `ProcessEra5Result` = laden und einlesen, `ComputeClimateNormals`), Diensten `Era5Script` (seit D10: `CdsClient`), `Era5CsvReader`, `ClimateCalculator` (Tages-, Monats- und Periodenwerte), `PlausibilityChecker`, `PlacePayloadBuilder`, Push über eine neue Methode im vorhandenen `WordPressApiService`; pending remedies: R1, R2, R3, R4, R5.

Scope Challenge: scope accepted as-is (kleinere Anordnung ohne Funktionsverlust).

## Decision ledger

### R1: Queue für die Klima-Jobs
Finding: 1, CRITICAL, confidence 8/10, Spec Zeile 69 („Queue `climate` … Der Live-Worker muss dafür mit `--queue=default,climate` laufen“), Reviewer Claude
Plan baseline: eigene Queue `climate`, Live-Worker wird in Ploi auf `--queue=default,climate` umgestellt (Original-Vorschlag, nicht freigegeben)
Runtime evidence: Live-Worker hört nur auf `default` (Memory project-live-queue-worker, angelegt 01.11.2026). Ohne Umstellung bleiben Jobs auf `climate` stumm liegen. Alle Klima-Jobs sind nach D2 kurz (< 85 s).
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R1 Queue | `climate`, pending | `default`, keine Ploi-Änderung | `climate`, Ploi-Worker umstellen + Hinweis in DEPLOYMENT.md |
| R2 Deploy-Guard | pending | pending | pending |
| R3 Orte ohne Referenzwerte | pending | pending | pending |
| R4 Periode recent | pending | pending | pending |
| R5 Auto-Push | pending | pending | pending |
Question D3:
D3 — Auf welcher Queue laufen die Klima-Jobs?

Projekt: Travelworker, Spec Zeile 69.

ELI10: Live arbeitet ein einziger Worker nur die Queue `default` ab. Die Spec legt die Klima-Jobs auf eine eigene Queue `climate`. Vergisst man die Umstellung in Ploi, passiert nichts und niemand merkt es. Der Grund für eine eigene Queue (lange Laufzeit) ist mit dem Abschicken-und-Nachfragen-Ablauf weggefallen, alle Jobs bleiben unter 85 Sekunden.

Stakes: Klima-Abrufe, die live nie laufen.

Recommendation: A, weil es den stillen Ausfall ohne Server-Änderung verhindert und die Jobs ohnehin kurz sind.

Pros / cons:
✅ A: keine Änderung in Ploi, funktioniert sofort
❌ A: Klima-Jobs teilen sich den Worker mit DataForSEO und Sync
✅ B: Klima-Jobs getrennt beobachtbar
❌ B: zusätzliche Server-Einstellung, stiller Ausfall wenn vergessen

Net: A ist robuster bei gleicher Funktion.
Header: Queue
Options:
A) Queue default (recommended)
Klima-Jobs laufen auf `default` wie alle anderen Jobs. Keine Ploi-Änderung. Aufwand: keiner extra. Risiko: gering. Wartung: nichts Neues.
B) Eigene Queue climate
Wie in der Spec: Queue `climate`, Patrick stellt den Live-Worker auf `--queue=default,climate` um, Hinweis in DEPLOYMENT.md. Aufwand: Ploi-Einstellung. Risiko: stiller Ausfall bei vergessener Umstellung.

State: approved
Actual answer: A) Queue default (recommended), D3, Patrick 09.12.2026
Accepted scope: Klima-Jobs laufen auf der Queue `default` der bestehenden Verbindung; keine Ploi-Änderung am Worker; Spec Zeile 69 und offene Frage 3 entsprechend angepasst.
History: –

### R2: Python-Umgebung im Deploy-Script
Finding: 2, INFORMATIONAL, confidence 7/10, Spec offene Frage 3 („Deploy-Script bekommt `scripts/.venv/bin/pip install -r scripts/requirements.txt`“), Reviewer Claude
Plan baseline: Deploy-Script ruft `scripts/.venv/bin/pip install` auf; Patrick legt die Umgebung vorher von Hand an (Original-Vorschlag, nicht freigegeben)
Runtime evidence: docs/DEPLOYMENT.md zeigt das Ploi-Script ohne Python-Schritt. Fehlt `scripts/.venv`, scheitert die neue Zeile; ob Ploi danach abbricht, ist nicht geprüft (unknown).
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R1 Queue | `default`, approved (D3) | `default` | `default` |
| R2 Deploy-Guard | `pip install` ohne Guard, pending | `[ -d scripts/.venv ] \|\| python3 -m venv scripts/.venv` + `pip install -q -r scripts/requirements.txt` im Deploy | kein Deploy-Schritt; Umgebung und Updates von Hand nach DEPLOYMENT.md |
| R3 Orte ohne Referenzwerte | pending | pending | pending |
| R4 Periode recent | pending | pending | pending |
| R5 Auto-Push | pending | pending | pending |
Question D4:
D4 — Wie kommt die Python-Umgebung auf den Server?

Projekt: Travelworker, Spec offene Frage 3, docs/DEPLOYMENT.md.

ELI10: Der ERA5-Abruf braucht auf dem Server eine Python-Umgebung mit dem Copernicus-Client. Die Spec ruft beim Deploy `pip install` auf, setzt aber voraus, dass die Umgebung schon existiert. Fehlt sie, scheitert der Deploy. Variante A legt sie beim Deploy an, falls sie fehlt, und hält die Pakete aktuell. Variante B macht beides von Hand.

Stakes: abgebrochener Deploy oder veraltete Python-Pakete nach einer Änderung an requirements.txt.

Recommendation: A, weil sich die Umgebung dann selbst einrichtet und Paket-Updates nie vergessen werden; einmalig muss nur `python3-venv` per apt installiert sein.

Pros / cons:
✅ A: selbstheilend, Updates automatisch
❌ A: Deploy scheitert, solange `python3-venv` fehlt (einmalige Einrichtung vor dem Merge)
✅ B: Deploy-Script bleibt unverändert
❌ B: neue Paketversionen müssen von Hand nachgezogen werden, stiller Fehler beim Abruf möglich

Net: A ist nach einer einmaligen Einrichtung wartungsfrei.
Header: Python
Options:
A) Im Deploy anlegen (recommended)
Deploy-Script: `[ -d scripts/.venv ] || python3 -m venv scripts/.venv` und `scripts/.venv/bin/pip install -q -r scripts/requirements.txt`. Einmalig vorher `apt install python3-venv` (Patrick). Aufwand: 2 Zeilen + Doku. Risiko: Deploy-Fehler, falls apt-Paket fehlt.
B) Von Hand pflegen
Kein Deploy-Schritt. DEPLOYMENT.md beschreibt Anlegen und Aktualisieren der Umgebung. Aufwand: Doku. Risiko: vergessene Updates nach Änderungen an requirements.txt.

State: approved
Actual answer: A) Im Deploy anlegen (recommended), D4, Patrick 09.12.2026
Accepted scope: Deploy-Script bekommt `[ -d scripts/.venv ] || python3 -m venv scripts/.venv` und `scripts/.venv/bin/pip install -q -r scripts/requirements.txt`; einmalig vorher `apt install python3-venv` durch Patrick; beides in DEPLOYMENT.md; offene Frage 3 angepasst.
History: gegenstandslos seit D10 (kein Python mehr), 09.12.2026

### R3: Orte ohne Referenzwerte
Finding: 3, INFORMATIONAL, confidence 8/10, Spec Zeile 93 („Vergleich der Periode 1991–2020 mit `climate_references`“), Reviewer Claude
Plan baseline: Plausibilität nur gegen `climate_references`; Verhalten ohne Referenzwerte nicht festgelegt (Original-Vorschlag)
Runtime evidence: Referenzwerte liegen nur für Korfu vor (Prompt). Für Lissabon, Porto, Asturien gibt es keine. Ein falscher Rasterpunkt (Land-Koordinate auf Meer-Zelle) fiele ohne Referenzen nicht auf.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R1 Queue | `default`, approved (D3) | `default` | `default` |
| R2 Deploy-Guard | approved (D4) | wie D4 | wie D4 |
| R3 Orte ohne Referenzwerte | undefiniert, pending | Status `review` mit Hinweis „keine Referenzwerte“; bei der Freigabe werden die Werte 1991–2020 als Referenzwerte übernommen | Status `ok` mit Hinweis „keine Referenzwerte“, Push automatisch |
| R4 Periode recent | pending | pending | pending |
| R5 Auto-Push | pending | pending | pending |
Question D5:
D5 — Was passiert bei Orten ohne Referenzwerte?

Projekt: Travelworker, Spec Zeile 93 (Plausibilität).

ELI10: Die Plausibilitätsprüfung vergleicht berechnete Werte mit hinterlegten Referenzwerten. Die gibt es bisher nur für Korfu. Für die anderen Orte ist offen, ob die Werte dann ungeprüft live gehen dürfen. Liegt die Land-Koordinate auf einem Meer-Rasterpunkt, wären die Sommer-Höchstwerte mehrere Grad zu niedrig, und niemand bemerkt es.

Stakes: falsche Klimazahlen auf der Live-Seite.

Recommendation: A, weil die Redaktion neue Orte dann einmal ansieht, bevor Zahlen live gehen; die freigegebenen Werte werden zu Referenzwerten, danach laufen Updates automatisch weiter, solange nichts auffällt.

Pros / cons:
✅ A: kein ungeprüfter Ort geht live
❌ A: ein Klick „Freigeben“ pro neuem Ort
✅ B: neue Orte gehen ohne Zutun live
❌ B: Fehler durch falsche Koordinaten bleiben unbemerkt

Net: A kostet einen Klick pro Ort und verhindert falsche Zahlen.
Header: Referenzen
Options:
A) Review bis Freigabe (recommended)
Ohne Referenzwerte: Status `review`, Hinweis „keine Referenzwerte“, Glocke, Freigabe in Filament. Bei der Freigabe werden die Werte 1991–2020 als Referenzwerte übernommen; spätere Berechnungen prüfen dagegen. Aufwand: klein. Risiko: gering.
B) Ok mit Hinweis
Ohne Referenzwerte: Status `ok`, Hinweis „keine Referenzwerte“ in Filament, automatischer Push. Aufwand: klein. Risiko: falsche Werte gehen live.

State: approved
Actual answer: A) Review bis Freigabe (recommended), D5, Patrick 09.12.2026
Accepted scope: Ort ohne Referenzwerte → Status `review` mit Hinweis „keine Referenzwerte“ und Benachrichtigung; bei der Freigabe in Filament werden die Werte 1991–2020 als `climate_references` übernommen; spätere Berechnungen prüfen dagegen; Tests für beide Fälle; Spec A3 Plausibilität angepasst.
History: –

### R4: Jüngere Periode
Finding: 4, INFORMATIONAL, confidence 9/10, Spec offene Frage 1 und Datenvertrag (`"recent"` mit `year_from`/`year_to`), Reviewer Claude
Plan baseline: Prompt: feste Periode `2021-2025` (letzte fünf volle Jahre); Spec schlägt rollierend je Monat vor (nicht freigegeben)
Runtime evidence: Patrick will Aktualisierungen nach jeder Jahreszeit (09.12.2026). Mit fester Periode ändern sich die angezeigten Werte nur einmal im Jahr; Saison-Updates zögen dann nur ERA5T-Korrekturen nach. Plugin-Code existiert noch nicht, der Vertrag ist frei änderbar.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R1 Queue | `default`, approved (D3) | `default` | `default` |
| R2 Deploy-Guard | approved (D4) | wie D4 | wie D4 |
| R3 Orte ohne Referenzwerte | approved (D5) | wie D5 | wie D5 |
| R4 Periode recent | pending | je Monat die letzten 5 vollständigen Jahrgänge, Schlüssel `recent`, `year_from`/`year_to` je Monat | feste letzte 5 volle Kalenderjahre, Schlüssel z. B. `2021-2025`, Wechsel einmal im Jahr |
| R5 Auto-Push | pending | pending | pending |
Question D6:
D6 — Wie rollt die jüngere Periode?

Projekt: Travelworker, Spec offene Frage 1, Datenvertrag.

ELI10: Neben dem Mittel 1991–2020 zeigen die Seiten ein Mittel der letzten fünf Jahre. Rollt dieser Zeitraum je Monat, enthält die Herbstseite nach dem Herbst 2026 sofort die Jahre 2022–2026. Bleibt er an Kalenderjahren fest, steht dort bis zum Update im März 2027 weiter 2021–2025, und das Saison-Update bringt sichtbar fast nichts.

Stakes: ob die Updates nach jeder Jahreszeit für Leser einen Unterschied machen.

Recommendation: A, weil nur so das Update nach jeder Jahreszeit die gerade beendete Saison sofort zeigt.

Pros / cons:
✅ A: jede Saisonseite ist direkt nach der Saison aktuell
❌ A: Jahre-Spanne kann je Monat abweichen, das Plugin zeigt sie pro Saison bzw. Monat an
✅ B: eine Jahreszahl-Spanne für alle Monate, einfacher zu erklären
❌ B: Saison-Updates ändern außer im März kaum etwas

Net: A erfüllt den Zweck der Saison-Updates.
Header: Periode
Options:
A) Rollierend je Monat (recommended)
Schlüssel `recent`, je Monat die letzten 5 vollständigen Jahrgänge mit `year_from`/`year_to`. Plugin zeigt die Spanne im Methodik-Block pro Saison. Aufwand: klein. Risiko: gering.
B) Feste Kalenderjahre
Schlüssel mit fester Spanne (z. B. `2021-2025`), Wechsel nach dem Winter-Update im März. Aufwand: klein. Risiko: Saison-Updates wirken kaum.

State: approved
Actual answer: A) Rollierend je Monat (recommended), D6, Patrick 09.12.2026
Accepted scope: Periode `recent` = je Monat die letzten 5 vollständigen Jahrgänge, im JSON je Zeile `year_from`/`year_to`; Plugin zeigt die Spanne pro Saison im Methodik-Block; Tests für Monate mit unterschiedlicher Spanne; Spec A3 und offene Frage 1 angepasst.
History: –

### R5: Automatischer Push nach dem Saison-Update
Finding: 5, INFORMATIONAL, confidence 8/10, Spec A4 („Ist der Status `ok`, wird automatisch gepusht.“) und offene Frage 2, Reviewer Claude
Plan baseline: Spec schlägt automatischen Push bei `ok` vor, offene Frage 2 lässt es offen (nicht freigegeben)
Runtime evidence: Prompt A3: bei `review` „kein automatischer Push“. Live läuft `schedule:run` und ein Worker (DEPLOYMENT.md, Memory). Push-Fehler sind über `WordPressApiService` erkennbar; eine Benachrichtigung dafür ist noch nicht geplant.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R1 Queue | `default`, approved (D3) | `default` | `default` |
| R2 Deploy-Guard | approved (D4) | wie D4 | wie D4 |
| R3 Orte ohne Referenzwerte | approved (D5) | wie D5 | wie D5 |
| R4 Periode recent | approved (D6) | wie D6 | wie D6 |
| R5 Auto-Push | pending | Push automatisch bei `ok`/`released`; Fehlschlag → Benachrichtigung in der Glocke + Log | nie automatisch; Glocke meldet „neue Werte bereit“, Push per Knopf in Filament |
Question D7:
D7 — Nach dem Saison-Update automatisch an WordPress senden?

Projekt: Travelworker, Spec A4 und offene Frage 2.

ELI10: Vier Mal im Jahr rechnet Travelworker neue Werte. Fällt die Plausibilitätsprüfung unauffällig aus, kann es sie sofort an WordPress schicken, oder es wartet, bis jemand in Filament auf „Senden“ klickt. Auffällige Werte (`review`) werden in beiden Varianten nie automatisch gesendet.

Stakes: veraltete Seiten, wenn der Klick vergessen wird, gegen ungesehene Zahlen auf der Seite.

Recommendation: A, weil die Prüfung auffällige Werte schon zurückhält und sonst jedes Update an einem vergessenen Klick hängt.

Pros / cons:
✅ A: Seiten sind ohne Zutun zehn Tage nach Saisonende aktuell
❌ A: unauffällige, aber unerwartete Werte gehen ungesehen live
✅ B: jede Änderung wird vorher angesehen
❌ B: vier Klicks pro Ort und Jahr, Seiten veralten bei Vergessen

Net: A nutzt die Prüfung als Sicherung und spart die Handarbeit.
Header: Auto-Push
Options:
A) Automatisch bei ok (recommended)
Push automatisch, wenn der Status `ok` oder `released` ist; schlägt er fehl, Benachrichtigung in der Glocke und Log-Eintrag; Test für Erfolg und Fehlschlag. Aufwand: klein. Risiko: gering.
B) Immer manuell
Kein automatischer Push. Die Glocke meldet „neue Werte bereit“, gesendet wird per Knopf in Filament oder `travel:push`. Aufwand: klein. Risiko: veraltete Seiten.

State: approved
Actual answer: A) Automatisch bei ok (recommended), D7, Patrick 09.12.2026
Accepted scope: Nach `ComputeClimateNormals` automatischer Push bei Status `ok` oder `released`; bei `review` nie; Fehlschlag → Benachrichtigung in der Glocke und Log-Eintrag; Tests für Erfolg, Fehlschlag und `review`; Spec A4 und offene Frage 2 angepasst.
History: –

### Review-Abschnitte 1–2 (Architektur, Codequalität): Befunde ohne eigene Entscheidung

Notwendige Umsetzung der freigegebenen Abläufe (D2–D7), keine neue Verhaltensentscheidung:

- `climate:check-pending` im Scheduler mit `withoutOverlapping()` wie die bestehenden Einträge (app/Console/Kernel.php:25–34).
- `ProcessEra5Result` idempotent: Statuswechsel `submitted → downloaded → imported` nur aus dem erwarteten Vorzustand; `climate_days` per Upsert auf (`place_id`, `date`).
- `CDSAPI_KEY` nur im Header der Anfrage, nie in URL, Log oder Fehlertext.
- Fehlerantworten des CDS (HTTP-Fehler, Job `failed`) → Abruf `failed` mit Text in `climate_imports.error`.
- `climate:update` (seit D12) wählt fehlende Monate und die drei Kalendermonate vor dem Laufmonat (März → Dez–Feb über den Jahreswechsel); Travelworker kennt keine eigene Jahreszeiten-Tabelle, die Zuordnung Monate → Seiten bleibt im Plugin.
- Push über neue Methode `WordPressApiService::pushPlace()` mit vorhandenem `executeWithRetry` (app/Services/WordPressApiService.php:211); die bestehenden Attraktions-Methoden bleiben unverändert.
- CSV wird zeilenweise gelesen (kein Laden der ganzen Datei), Upsert in Blöcken.

Design-twice (vor D10; seit D10 ersetzt `CdsClient` in PHP den Python-Transport): Form 1 (gewählt) Python nur als dünner Transport (submit/status/download), alle Rechenregeln in PHP. Form 2: Python lädt und rechnet Monatswerte, Laravel speichert nur. Form 1 hält alle Regeln in einer Sprache mit den PHPUnit-Tests des Projekts und erfüllt die Vorgabe `ComputeClimateNormals` als Laravel-Job; Form 2 hätte eine tiefere Python-Schnittstelle, aber zwei Test-Welten. Red Flags: Jahreszeiten-Zuordnung in zwei Repos (Hand-synced list) → aufgelöst durch Monatsauswahl oben.

### R6: Hängende Copernicus-Anfragen
Finding: 6, CRITICAL, confidence 7/10, Spec A2 Schritt 2 („`climate:check-pending`, im Scheduler alle 5 Minuten. Für jeden offenen Abruf `scripts/era5.py status <id>`“), Reviewer Claude
Plan baseline: Nachfragen ohne Obergrenze; nur `failed` vom CDS beendet einen Abruf (Original-Vorschlag)
Runtime evidence: CDS ist laut ECMWF ein nicht-operativer Dienst; Anfragen können in der Warteschlange liegen bleiben oder gelöscht werden. Ohne Obergrenze bleibt ein Abruf für immer `submitted`, der Saison-Push fällt still aus.
Comparison grid:
| Choice | Current | A | B |
|---|---|---|---|
| R1–R5 | approved (D3–D7) | unverändert | unverändert |
| R6 Hängende Anfragen | keine Obergrenze, pending | nach 48 Stunden `failed` („Zeitüberschreitung“) + Benachrichtigung in der Glocke; „Klimadaten abrufen“ startet neu | keine Obergrenze; Filament zeigt das Alter offener Abrufe |
Question D8:
D8 — Was passiert mit Copernicus-Anfragen, die nie fertig werden?

Projekt: Travelworker, Spec A2 Schritt 2.

ELI10: Travelworker schickt Anfragen an Copernicus und fragt alle 5 Minuten nach. Copernicus ist kein garantierter Dienst; eine Anfrage kann tagelang hängen oder verschwinden. Ohne Obergrenze wartet Travelworker ewig, und das Saison-Update kommt nie auf der Website an, ohne dass es jemand merkt.

Stakes: stiller Ausfall eines Saison-Updates.

Recommendation: A, weil ein Fehler dann sichtbar wird und mit einem Klick neu gestartet werden kann.

Pros / cons:
✅ A: hängende Anfragen fallen nach 2 Tagen auf
❌ A: eine sehr langsame, aber noch laufende Anfrage wird abgebrochen
✅ B: keine Anfrage wird zu früh aufgegeben
❌ B: Ausfall nur sichtbar, wenn jemand in Filament nachsieht

Net: A macht Ausfälle sichtbar bei geringem Risiko.
Header: Timeout
Options:
A) 48 h, dann Fehler (recommended)
Offene Abrufe älter als 48 Stunden werden `failed` mit Fehler „Zeitüberschreitung“, Benachrichtigung in der Glocke; „Klimadaten abrufen“ startet sie neu. Test für die Grenze. Aufwand: klein. Risiko: gering.
B) Keine Obergrenze
Wie in der Spec; Filament zeigt nur das Alter offener Abrufe. Aufwand: keiner. Risiko: stiller Ausfall.

State: approved
Actual answer: A) 48 h, dann Fehler (recommended), D8, Patrick 09.12.2026
Accepted scope: `climate:check-pending` setzt offene Abrufe älter als 48 Stunden auf `failed` mit Fehler „Zeitüberschreitung“ und sendet eine Benachrichtigung in der Glocke; „Klimadaten abrufen“ startet neu; Test für die Grenze (47 h offen bleibt, 49 h failed); Spec A2 angepasst.
History: –

### Review-Abschnitt 3 (Tests)

Testplan: `~/.gstack/projects/patjun-ENIKY__travelworker/patrick-feature-travel-seasons-eng-review-test-plan-20261209-200847.md`. Alle Tests sind notwendiger Nachweis freigegebener Entscheidungen (D2–D8), keine neue Entscheidung. `CdsClient` wird mit `Http::fake` getestet (seit D10), das echte Format über den Testabruf Korfu.

```
CODE PATHS (geplant, alle GAP bis zur Umsetzung)        USER FLOWS
[+] ClimateCalculator                                    [+] Filament /admin/places
  ├── [GAP] Einheiten, Ortszeit, DST, Teil-Tage            ├── [GAP] Ort anlegen + Monate/Events/Referenzen
  ├── [GAP] Monat vollständig / unvollständig              ├── [GAP] Abrufen → submitted
  └── [GAP] Perioden 1991-2020 + recent je Monat (R4)      ├── [GAP] Freigeben → Referenzen übernommen (R3)
[+] PlausibilityChecker                                    └── [GAP] JSON ansehen = dry-run
  ├── [GAP] Grenzen 2 °C / 25 %                          [+] Fehlerzustände
  └── [GAP] ohne Referenzen → review (R3)                  ├── [GAP] Abruf failed / Zeitüberschreitung (R6)
[+] climate:check-pending / ProcessEra5Result              └── [GAP] Push-Fehler → Glocke (R5)
  ├── [GAP] successful / failed / 48 h (R6)
  └── [GAP] idempotent
[+] PlacePayloadBuilder + WordPressApiService::pushPlace
  ├── [GAP] golden JSON
  └── [GAP] review → kein Push, Fehler → Benachrichtigung (R5)
[=] Regression: AttractionSync*Test, Schedule-Test (vorhanden, ★★★)
```

### Review-Abschnitt 4 (Performance)

- `climate_days`: ca. 12.800 Zeilen je Ort für 35 Jahre [estimated: 35 × 365]; eindeutiger Index (`place_id`, `date`). Berechnung liest diese Zeilen einmal, unkritisch.
- CSV-Import: ca. 306.000 Stundenzeilen je Variable für 35 Jahre [estimated: 35 × 8.760] → zeilenweise lesen, Upsert in Blöcken zu 1.000; muss unter 85 s bleiben. Erster Abruf ggf. in Blöcken von 10 Jahren (A2) hält jeden Job klein.
- Filament-Ansicht: Monatswerte mit Eager Loading, 24 Zeilen je Ort.
- Keine Anfragen in Schleifen gegen externe Dienste außer dem Nachfragen je offenem Abruf (wenige pro Lauf).

### Outside Voice (Claude-Plan-Agent, Codex nicht installiert)

12 Befunde, VERDICT: FINDINGS. Kurzfassung: (1) Plausibilität prüft `recent` nie, Auto-Push daher ungeschützt; (2) Python-Schicht verzichtbar, CDS-REST direkt aus Laravel; (3) Testabruf vor A3; (4) monatlicher Nachhol-Job statt fester Quartalstermine; (5) kein Lauf-/Batch-Begriff, hängende Zustände außer `submitted`; (6) Land- und Meer-Import überschreiben sich in `climate_days`, Vollständigkeit je Kennzahl; (7) Status `released` mehrdeutig, Redaktionsdaten hängen am Klima-Status; (8) ERA5 liegt an Küsten 1–3 °C unter Stationswerten; (9) Empfänger der Benachrichtigungen unklar; (10) Plugin-Berechtigung erreicht die bestehende Rolle nicht; (11) Position/Pinning des pip-Schritts; (12) Niederschlag zum Zeitpunkt t gehört zur Stunde davor.

**Faktische Korrekturen (übernommen als notwendige Umsetzung freigegebener Abläufe, keine neue Verhaltensentscheidung):**

- Zu 5: `climate_imports` bekommt eine `batch_id` je Durchlauf; `ComputeClimateNormals` startet, wenn alle Abrufe eines Batches `imported` oder `failed` sind; scheitert das Einlesen, wird der Abruf `failed` mit Fehlertext. Die 48-h-Grenze aus R6 gilt für jeden nicht abgeschlossenen Zustand (`submitted`, `downloaded`), nicht nur `submitted`. Scheitert Meer, Land aber nicht, wird mit `sea_temp` null gerechnet und ein Hinweis gesetzt.
- Zu 6: Upsert in `climate_days` aktualisiert nur die Spalten seines Ziels (Land: `temp_max`, `temp_min`, `precip_mm`; Meer: `sea_temp`). Vollständigkeit eines Monats wird je Kennzahl geprüft.
- Zu 7 (Teil Status): Jede neue Berechnung setzt den Status neu (`ok` oder `review`). „Freigeben“ ist eine Aktion für die aktuelle Berechnung (Status `released`, Referenzen übernehmen), kein dauerhafter Zustand. Das Plugin bekommt nie `review`; die Behandlung von `review` in Teil B entfällt.
- Zu 10: Teil B muss `manage_travel_data` auch der bereits vorhandenen Rolle `attraction_api` hinzufügen (`Capabilities::install()` legt die Rolle nur an, wenn sie fehlt).
- Zu 11: gegenstandslos seit D10 (kein Python).
- Zu 12: Niederschlag mit Zeitstempel t wird der Stunde t−1 h zugeordnet (Akkumulation endet bei t); Test dafür. Wird nach dem Testabruf gegen das echte Format bestätigt.

### R7: Plausibilität für die jüngere Periode
Finding: O1, CRITICAL, confidence 9/10, Spec A3 Plausibilität („Vergleich der Periode 1991–2020 mit `climate_references`“) zusammen mit R3/D5 und R5/D7, Reviewer Outside Voice (Claude-Plan-Agent), bestätigt durch Claude
Plan baseline: D7 erlaubt Auto-Push bei `ok`, begründet mit der Plausibilitätsprüfung; diese prüft nur 1991–2020 (approved D5, D7)
Runtime evidence: Nach D5 sind die Referenzen die eigenen 1991–2020-Werte; spätere Prüfungen bestehen immer. `recent` wird nie geprüft. Neue Tatsache, die D7 betrifft, D7 selbst bleibt unverändert.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R1–R6 | approved (D3–D8) | unverändert | unverändert | unverändert | unverändert |
| R7 Prüfung recent | keine, pending | `recent` gegen 1991–2020 je Monat: Temperatur Δ > 3 °C oder Niederschlag außerhalb Faktor 0,2–5 → `review`; zusätzlich Tageswerte physikalisch prüfen (Luft −40…55 °C, Niederschlag 0…500 mm/Tag, Wasser −2…35 °C), Verstoß → Abruf `failed` | keine Prüfung von `recent` | Grenzen erst nach dem Testabruf Korfu festlegen (max. 1 Tag), bis dahin pending | Vorschlag zurückstellen, R7 bleibt offen |
Question D9:
D9 — Auch die jüngere Periode prüfen, bevor automatisch gesendet wird?

Projekt: Travelworker, Spec A3 Plausibilität, Entscheidungen D5 und D7.

ELI10: Die Zweitmeinung hat recht: Nach der ersten Freigabe vergleicht die Prüfung die alten Werte 1991–2020 nur noch mit sich selbst, sie besteht also immer. Die Saison-Updates ändern aber nur die Werte der letzten fünf Jahre, und die prüft niemand. Liest Travelworker nach einer Formatänderung bei Copernicus Unsinn ein, geht der automatisch live.

Stakes: falsche Zahlen auf der Live-Seite trotz „Prüfung“.

Recommendation: A, weil erst damit die Begründung für den automatischen Push (D7) stimmt.

Pros / cons:
✅ A: Saison-Updates werden wirklich geprüft, Einlesefehler fallen sofort auf
❌ A: ungewöhnlich warme Jahre können eine Freigabe auslösen
✅ C: Grenzen passen zu echten Daten
❌ C: Auto-Push bleibt bis dahin ungeschützt
❌ B/D: Auto-Push ohne Schutz

Net: A schließt die Lücke mit einfachen, festen Grenzen.
Header: Prüfung
Options:
A) Recent prüfen (recommended)
`recent` je Monat gegen 1991–2020: Temperatur Δ > 3 °C oder Niederschlag außerhalb Faktor 0,2–5 → `review`. Tageswerte physikalisch prüfen (Luft −40…55 °C, Niederschlag 0…500 mm/Tag, Wasser −2…35 °C), Verstoß → Abruf `failed`. Tests für Grenzen. Aufwand: klein.
B) Wie bisher
Nur 1991–2020 gegen Referenzen; `recent` ungeprüft. Aufwand: keiner. Risiko: Auto-Push ohne Schutz.
C) Erst untersuchen
Grenzen nach dem Testabruf Korfu festlegen (höchstens 1 Tag Analyse); bis dahin keine Umsetzung, R7 pending.
D) Zurückstellen
Vorschlag nicht jetzt entscheiden; R7 bleibt offen, D7 unverändert.

State: approved
Actual answer: A) Recent prüfen (recommended), D9, Patrick 09.12.2026
Accepted scope: `recent` je Monat gegen 1991–2020: Temperatur Δ > 3 °C oder Niederschlag außerhalb Faktor 0,2–5 → `review`; Tageswerte physikalisch geprüft (Luft −40…55 °C, Niederschlag 0…500 mm/Tag, Wasser −2…35 °C), Verstoß → Abruf `failed`; Tests für die Grenzen; Spec A3 angepasst. D7 bleibt unverändert und ist damit begründet.
History: –

### R8: Python-Client oder CDS-REST direkt aus Laravel
Finding: O2, INFORMATIONAL, confidence 6/10, Spec A2 („Die REST-API des CDS wird nicht aus PHP angesprochen.“), Reviewer Outside Voice, Claude widerspricht teilweise
Plan baseline: Python-Skript mit offiziellem Client; Vorgabe aus Patricks Prompt: „Die REST-API des CDS nicht direkt aus PHP ansprechen (offiziell nicht unterstützt)“; D4 (Deploy-Schritt) approved
Runtime evidence: ECMWF dokumentiert nur die Clients `cdsapi`/`ecmwf-datastores-client` als Zugang; die REST-Endpunkte darunter sind nicht als stabile Schnittstelle zugesagt (Recherche 09.12.2026). Direkter Zugriff spart venv, apt-Paket und Deploy-Schritt D4.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R1–R7 | approved | unverändert (D4 entfiele bei A) | unverändert | unverändert | unverändert |
| R8 Zugang CDS | Python-Client, pending | CDS-REST direkt mit Laravel `Http`, kein Python, D4 entfällt | Python-Client wie geplant | Testabruf mit beiden Wegen, max. 1 Tag, dann entscheiden | zurückstellen, R8 offen |
Question D10:
D10 — Copernicus über den offiziellen Python-Client oder direkt aus Laravel?

Projekt: Travelworker, Spec A2, deine Vorgabe im Prompt.

ELI10: Die Zweitmeinung schlägt vor, Python ganz wegzulassen und die Copernicus-Schnittstelle direkt aus Laravel anzusprechen. Das spart die Python-Umgebung auf dem Server. Dein Prompt verbietet das aber ausdrücklich, weil ECMWF nur den Python-Client offiziell unterstützt. Ändert ECMWF die Schnittstelle, zieht ein Client-Update das nach; eigener PHP-Code müsste angepasst werden.

Stakes: Wartungsaufwand gegen Server-Abhängigkeit.

Recommendation: B, weil es deiner Vorgabe entspricht und ECMWF Änderungen über den offiziellen Client abfängt; der Mehraufwand ist mit D4 schon gelöst.

Pros / cons:
✅ A: keine Python-Umgebung, einfacher Deploy
❌ A: nicht unterstützter Weg, Brüche bei API-Änderungen landen bei uns
✅ B: offiziell unterstützt, entspricht deiner Vorgabe
❌ B: Python auf dem Server nötig
Net: B bleibt beim unterstützten Weg.
Header: CDS-Zugang
Options:
A) Direkt aus Laravel
CDS-REST mit Laravel `Http`, `Http::fake` in Tests; Python-Skript, venv und Deploy-Schritt (D4) entfallen. Aufwand: ähnlich. Risiko: nicht unterstützte Schnittstelle.
B) Python-Client (recommended)
Wie geplant: `scripts/era5.py` mit `ecmwf-datastores-client`, D4 bleibt. Aufwand: wie geplant. Risiko: Python-Abhängigkeit auf dem Server.
C) Erst testen
Beim Testabruf Korfu beide Wege ausprobieren (höchstens 1 Tag), dann entscheiden; bis dahin keine Umsetzung von A2, R8 pending.
D) Zurückstellen
Nicht jetzt entscheiden; R8 bleibt offen.

State: approved
Actual answer: A) Direkt aus Laravel, D10, Patrick 09.12.2026 (gegen Empfehlung B; hebt die Prompt-Vorgabe „REST-API nicht aus PHP“ auf)
Accepted scope: CDS-Zugriff mit Laravel `Http` (Abschicken, Status, Ergebnis-Link, Download), Token aus `config/services.php`, Tests mit `Http::fake`; kein Python-Skript, keine venv, kein Deploy-Schritt; R2/D4 dadurch gegenstandslos; Spec A2, offene Frage 3 und Korrektur zu 11 angepasst. Endpunkte und Header werden beim Testabruf gegen den Quellcode von `ecmwf-datastores-client` geprüft.
History: –

### R9: Reihenfolge – Testabruf vor der Berechnung
Finding: O3, INFORMATIONAL, confidence 8/10, Spec „Reihenfolge“ Schritte 2–3 („A3 Berechnung mit Beispiel-CSV (Annahme zum Format …)“), Reviewer Outside Voice, bestätigt durch Claude
Plan baseline: A1, dann A3 mit angenommenem Format, Testabruf erst wenn der Token da ist (Original-Vorschlag)
Runtime evidence: Spaltennamen, Zeitzone, ZIP/CSV, SST-Takt und Zeitraum-Grenze sind undokumentiert (Recherche 09.12.2026). Token fehlt noch; ein CDS-Account ist in Minuten angelegt.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R1–R8 | approved | unverändert | unverändert | unverändert | unverändert |
| R9 Reihenfolge | A3 vor Testabruf, pending | 1) A1 bauen, parallel Token anlegen; 2) Testabruf Korfu Land+Meer über ein Jahr; 3) erst dann A3 mit echter Beispieldatei | wie geplant: A3 mit angenommenem Format, später anpassen | zurückstellen bis Token-Termin klar | Vorschlag offen lassen |
Question D11:
D11 — Erst den echten Testabruf, dann die Berechnung bauen?

Projekt: Travelworker, Spec „Reihenfolge“.

ELI10: Wie die Datei von Copernicus genau aussieht (Spaltennamen, Zeitzone, ZIP oder CSV, wie die Wassertemperatur kommt), steht nirgends. Baue ich die Berechnung vorher, rate ich das Format und baue danach vermutlich um. Ein Copernicus-Konto mit Token ist in wenigen Minuten angelegt.

Stakes: doppelte Arbeit an Parser und Tageslogik.

Recommendation: A, weil die Orte-Verwaltung (A1) ohnehin zuerst kommt und du in der Zeit den Token anlegen kannst.

Pros / cons:
✅ A: Berechnung wird auf echte Daten gebaut
❌ A: A3 wartet auf deinen Token
✅ B: kein Warten
❌ B: wahrscheinlich Umbau nach dem Testabruf
Net: A kostet nur Wartezeit, die A1 ohnehin füllt.
Header: Reihenfolge
Options:
A) Testabruf zuerst (recommended)
A1 bauen, parallel legst du den CDS-Token an; dann Testabruf Korfu Land+Meer über ein Jahr; danach A3 mit der echten Datei als Testgrundlage. Aufwand: gleich. Risiko: Wartezeit.
B) Wie geplant
A3 mit angenommenem Format und selbstgebauter Beispiel-CSV, nach dem Testabruf anpassen. Aufwand: eher mehr. Risiko: Umbau.
C) Erst klären
Reihenfolge offen lassen, bis klar ist, wann der Token kommt; A1 startet trotzdem.
D) Zurückstellen
Vorschlag nicht jetzt entscheiden; R9 bleibt offen.

State: approved
Actual answer: A) Testabruf zuerst (recommended), D11, Patrick 09.12.2026
Accepted scope: Reihenfolge: 1) A1; parallel legt Patrick den CDS-Token an; 2) Testabruf Korfu Land+Meer über ein Jahr, Format dokumentieren; 3) A3 mit der echten Datei als Testgrundlage; dann A2 komplett. Spec „Reihenfolge“ angepasst.
History: –

### R10: Monatlicher Nachhol-Lauf statt fester Quartalstermine
Finding: O4, CRITICAL, confidence 7/10, Spec A4 („Scheduler am 10. März, 10. Juni, 10. September und 10. Dezember“), Reviewer Outside Voice, bestätigt durch Claude
Plan baseline: Lauf nur an vier festen Tagen; Patricks Vorgabe: Aktualisierung direkt nach jeder Jahreszeit (09.12.2026)
Runtime evidence: `schedule:run` fehlte live bis 26.10.2026 (docs/DEPLOYMENT.md). Fällt ein Quartalslauf aus oder scheitert ein Abruf, holt bis zum nächsten Quartal nichts die Monate nach; unvollständige Monate fallen still aus `recent`.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R1–R9 | approved | unverändert | unverändert | unverändert | unverändert |
| R10 Zeitplan | 4 feste Tage, pending | jeden Monat am 10.: fehlende Monate + die letzten 3 Monate (ERA5T-Nachzug) je Ort abrufen, rechnen; Push nur, wenn sich das JSON geändert hat. Saisonende ist damit weiterhin am 10. März/Juni/Sept./Dez. live | 4 feste Tage wie geplant | zurückstellen | offen lassen |
Question D12:
D12 — Monatlich nachholen statt nur viermal im Jahr?

Projekt: Travelworker, Spec A4.

ELI10: Bisher läuft das Update nur an vier Tagen im Jahr. Fällt einer davon aus (Server, Copernicus hängt, Fehler), bleibt die Seite drei Monate alt. Ein Lauf jeden Monat am 10. holt alles Fehlende nach und erneuert die letzten drei Monate. Nach jeder Jahreszeit ist die Seite trotzdem am selben Tag aktuell; gesendet wird nur, wenn sich wirklich etwas geändert hat.

Stakes: drei Monate veraltete Seiten nach einem einzigen Ausfall.

Recommendation: A, weil es deine Vorgabe (direkt nach der Jahreszeit) einhält und Ausfälle von selbst behebt.

Pros / cons:
✅ A: selbstheilend, eine einfache Regel statt Saison-Logik
❌ A: 12 statt 4 Abrufe je Ort und Jahr bei Copernicus (kostenlos)
✅ B: weniger Abrufe
❌ B: ein Ausfall kostet ein Quartal
Net: A ist robuster und einfacher.
Header: Zeitplan
Options:
A) Monatlich am 10. (recommended)
Jeden Monat am 10.: je Ort fehlende Monate und die letzten 3 Monate abrufen, rechnen, Push nur bei geändertem JSON. `climate:update-season` wird zu `climate:update`. Tests für Monatsauswahl und „unverändert → kein Push“. Aufwand: klein.
B) Viermal im Jahr
Wie geplant an 10.3., 10.6., 10.9., 10.12. Aufwand: klein. Risiko: Ausfall kostet ein Quartal.
C) Zurückstellen
Erst nach dem Testabruf entscheiden; R10 pending.
D) Offen lassen
Vorschlag nicht jetzt entscheiden.

State: approved
Actual answer: A) Monatlich am 10. (recommended), D12, Patrick 09.12.2026
Accepted scope: Command `climate:update` monatlich am 10.: je Ort mit Klimadaten fehlende Monate und die letzten 3 Monate abrufen, rechnen; Push nur, wenn sich das JSON gegenüber dem letzten erfolgreichen Push geändert hat (Hash speichern); Tests für Monatsauswahl über den Jahreswechsel und „unverändert → kein Push“; Spec A4 angepasst. Ersetzt `climate:update-season`.
History: –

### R11: Redaktionsdaten unabhängig vom Klima-Status senden
Finding: O7, INFORMATIONAL, confidence 8/10, Spec A5 („Gepusht werden nur Orte mit Status `ok` oder `released`.“), Reviewer Outside Voice, bestätigt durch Claude
Plan baseline: ein Push pro Ort mit allem; nur bei `ok`/`released` (Original-Vorschlag, D7 regelt nur den automatischen Push)
Runtime evidence: Bei Status `none` (noch kein Token, noch kein Abruf) oder `review` kämen Monatsbewertungen, Events und Anbieter-Daten nie zu WordPress, obwohl sie fertig gepflegt sind.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R1–R10 | approved | unverändert | unverändert | unverändert | unverändert |
| R11 Push-Bedingung | alles nur bei `ok`/`released`, pending | Push immer möglich (manuell oder im monatlichen Lauf); Block `climate` nur bei `ok`/`released` im JSON, sonst weggelassen; das Plugin behält dann die zuletzt gespeicherten Klimawerte | wie geplant | zurückstellen | offen lassen |
Question D13:
D13 — Monatsbewertungen und Events auch ohne freigegebene Klimadaten senden?

Projekt: Travelworker, Spec A5, Datenvertrag.

ELI10: Bisher geht ein Ort nur zu WordPress, wenn seine Klimawerte geprüft sind. Solange der Token fehlt oder ein Ort auf „review“ steht, kämen auch die fertig gepflegten Monatsbewertungen, Events und Anbieter-Daten nicht an. Variante A sendet sie trotzdem und lässt nur den Klimateil weg; WordPress behält dann die zuletzt gelieferten Klimawerte.

Stakes: Redaktionsarbeit, die nicht auf der Seite erscheint.

Recommendation: A, weil Redaktion und Klimaprüfung dann getrennt sind und geprüfte Klimawerte trotzdem geschützt bleiben.

Pros / cons:
✅ A: Redaktionsdaten kommen sofort an
❌ A: Plugin muss mit fehlendem `climate` umgehen
✅ B: ein einfacher Vertrag
❌ B: Redaktionsdaten hängen am Klima-Status
Net: A trennt zwei unabhängige Dinge.
Header: Push
Options:
A) Getrennt senden (recommended)
Push immer möglich (manuell oder im monatlichen Lauf); `climate` nur bei `ok`/`released` im JSON, sonst weggelassen; Plugin behält die letzten Klimawerte. Tests für beide Fälle. Aufwand: klein.
B) Wie geplant
Push nur bei `ok`/`released`, alles zusammen. Aufwand: keiner. Risiko: Redaktionsdaten hängen fest.
C) Zurückstellen
Erst mit der Plugin-Spec (Teil B) entscheiden; R11 pending.
D) Offen lassen
Vorschlag nicht jetzt entscheiden.

State: approved
Actual answer: A) Getrennt senden (recommended), D13, Patrick 09.12.2026
Accepted scope: Push immer möglich (manuell oder im monatlichen Lauf); Block `climate` nur bei `ok`/`released` im JSON, sonst weggelassen; Plugin behält dann die zuletzt gespeicherten Klimawerte (Teil B); Tests für beide Fälle; Spec A5 angepasst.
History: –

### R12: ERA5-Werte liegen an Küsten unter Stationswerten
Finding: O8, INFORMATIONAL, confidence 6/10 (Medium confidence, verify this is actually an issue), Spec „Datenquelle“ und A3 Plausibilität (2 °C-Grenze gegen Referenz 32,6 °C), Reviewer Outside Voice, Claude stimmt dem Risiko zu, die Größe ist ungeprüft
Plan baseline: ERA5-Werte werden unverändert veröffentlicht; Abweichung > 2 °C zur Referenz → `review`; Koordinate verschieben als Abhilfe
Runtime evidence: Reanalyse mit 0,25° glättet Tageshöchstwerte an Küsten und auf Inseln; die tatsächliche Abweichung für Korfu ist ohne Testabruf unbekannt. Veröffentlichte Höchstwerte könnten sichtbar unter gängigen Klimatabellen liegen.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R1–R11 | approved | unverändert | unverändert | unverändert | unverändert |
| R12 Umgang mit Abweichung | unverändert veröffentlichen, pending | Hinweis im Methodik-Block „Modellwerte (Reanalyse), an Küsten oft etwas unter Messstationen“ (Text im Plugin, Teil B) | wie geplant, kein Hinweis | nach dem Testabruf Korfu ERA5 gegen Referenz vergleichen (höchstens 1 Tag), dann Hinweis/Grenzen/Korrektur entscheiden; bis dahin keine Umsetzung | zurückstellen, R12 offen |
Question D14:
D14 — Wie gehen wir damit um, dass ERA5 an Küsten kühler rechnet?

Projekt: Travelworker, Spec „Datenquelle“ und A3.

ELI10: Copernicus-Daten sind Modellwerte für ein Raster von etwa 25 km. An Küsten und auf Inseln liegen die Tageshöchstwerte oft 1–3 °C unter dem, was Messstationen (und z. B. Wikipedia) zeigen. Für Korfu würde dann die Prüfung anschlagen, und Leser sähen niedrigere Werte als anderswo. Wie groß der Unterschied wirklich ist, wissen wir erst nach dem Testabruf.

Stakes: Glaubwürdigkeit der Zahlen gegenüber anderen Quellen.

Recommendation: C, weil die Größe der Abweichung erst mit echten Korfu-Daten feststeht und der Testabruf ohnehin als Nächstes kommt.

Pros / cons:
✅ A: Leser werden sofort ehrlich informiert
❌ A: legt sich fest, bevor wir die Abweichung kennen
✅ C: Entscheidung auf echten Zahlen
❌ C: ein offener Punkt mehr bis zum Testabruf
❌ B: Widerspruch zu anderen Quellen bleibt unerklärt
Net: C entscheidet mit Daten statt Vermutung.
Header: ERA5-Bias
Options:
A) Methodik-Hinweis
Hinweis „Modellwerte (Reanalyse), an Küsten oft etwas unter Messstationen“ im Methodik-Block des Plugins; Werte und Grenzen bleiben. Aufwand: klein.
B) Wie geplant
Werte unverändert, kein Hinweis. Aufwand: keiner.
C) Nach Testabruf prüfen (recommended)
Nach dem Testabruf Korfu ERA5 gegen die Referenzwerte vergleichen (höchstens 1 Tag) und dann über Hinweis, Grenzen oder Korrektur entscheiden; bis dahin keine Umsetzung, R12 pending.
D) Zurückstellen
Nicht jetzt entscheiden; R12 bleibt offen.

State: pending
Actual answer: C) Nach Testabruf prüfen (recommended), D14, Patrick 09.12.2026
Accepted scope: nur die begrenzte Untersuchung: nach dem Testabruf Korfu ERA5 gegen die Referenzwerte vergleichen (höchstens 1 Tag), Ergebnis in dieser Spec; Hinweis, Grenzen oder Korrektur bleiben offen und brauchen eine eigene Entscheidung.
History: Untersuchung erledigt 10.12.2026, Ergebnis im Abschnitt „Ergebnis Testabruf Korfu 2025“.

Question D19 (10.12.2026): Welche Datenquelle nutzen die Reisezeit-Seiten? Optionen: ERA5-Land + ERA5 Meer (recommended); ERA5-Land + Korrektur über Stationsreferenzen; nur ERA5 wie geplant.
Actual answer: ERA5-Land + ERA5 Meer (recommended), D19, Patrick 10.12.2026
Accepted scope: Luft und Niederschlag aus `reanalysis-era5-land-timeseries`, Wassertemperatur aus `reanalysis-era5-single-levels-timeseries`; keine Korrektur; Werte mit Quellenangabe veröffentlichen. R12 damit geschlossen.

### R13: Empfänger der Benachrichtigungen
Finding: O9, INFORMATIONAL, confidence 9/10, Spec R3/R5/R6/R7 („Benachrichtigung in der Glocke“), Reviewer Outside Voice, bestätigt durch Claude
Plan baseline: Benachrichtigungen in der Glocke ohne festgelegte Empfänger
Runtime evidence: Vorhandenes Muster benachrichtigt nur den auslösenden Benutzer (app/Jobs/SyncAttractionsToWordPressJob.php:87 `$user = User::find($this->userId);`). Der monatliche Lauf hat keinen Benutzer. Rollen laut docs/BERECHTIGUNGSMATRIX.md: super_admin, admin, editor, author, attractions-author.
Comparison grid:
| Choice | Current | A | B | C | D |
|---|---|---|---|---|---|
| R1–R12 | approved / R12 pending (Untersuchung) | unverändert | unverändert | unverändert | unverändert |
| R13 Empfänger | keine, pending | alle Benutzer mit der neuen Berechtigung `edit places` (Seeder: super_admin, admin, editor) plus der auslösende Benutzer bei Aktionen | nur super_admin | nur auslösender Benutzer; monatlicher Lauf nur Log | zurückstellen |
Question D15:
D15 — Wer bekommt die Meldungen in der Glocke?

Projekt: Travelworker, Benachrichtigungen aus R3, R5, R6, R7.

ELI10: Mehrere Entscheidungen sagen „Meldung in der Glocke“: neue Orte zur Freigabe, fehlgeschlagener Push, hängende Abrufe, auffällige Werte. Bisher bekommt eine Meldung nur, wer eine Aktion selbst gestartet hat. Der monatliche Lauf startet aber niemand, also käme die Meldung bei niemandem an.

Stakes: Warnungen, die niemand sieht.

Recommendation: A, weil die Meldungen dann bei denen landen, die Orte pflegen und freigeben dürfen, und die Berechtigung für die neue Orte-Verwaltung ohnehin nötig ist.

Pros / cons:
✅ A: richtige Leute, über die Rechteverwaltung steuerbar
❌ A: neue Berechtigung im RolePermissionSeeder und in der Matrix
✅ B: einfach, nur du
❌ B: Redaktion sieht nichts
❌ C: Meldungen des monatlichen Laufs gehen verloren
Net: A passt zu den bestehenden Rollen.
Header: Empfänger
Options:
A) Wer Orte pflegt (recommended)
Neue Berechtigung `edit places` (RolePermissionSeeder, Matrix: super_admin, admin, editor); alle Inhaber bekommen die Meldungen, bei Aktionen zusätzlich der Auslöser. Tests. Aufwand: klein.
B) Nur super_admin
Alle Meldungen an Benutzer mit Rolle super_admin. Aufwand: klein.
C) Nur Auslöser
Wie beim Attraktions-Sync; der monatliche Lauf schreibt nur ins Log. Aufwand: keiner. Risiko: stille Ausfälle.
D) Zurückstellen
Nicht jetzt entscheiden; R13 bleibt offen.

State: approved
Actual answer: A) Wer Orte pflegt (recommended), D15, Patrick 09.12.2026
Accepted scope: Neue Berechtigung `edit places` im RolePermissionSeeder und in docs/BERECHTIGUNGSMATRIX.md (super_admin, admin, editor); alle Inhaber bekommen die Klima-Meldungen, bei Aktionen zusätzlich der Auslöser; Tests.
History: –

### T1: TODO Ersatz-Abruf über das gerasterte ERA5-Dataset
Finding: TODO-Kandidat, Spec Nicht-Ziele („Ersatz-Abruf über das gerasterte ERA5-Dataset“) und Datenquelle („experimental … kann sich ändern“), Reviewer Claude
Plan baseline: Nicht-Ziel, kein TODO
Runtime evidence: ECMWF kennzeichnet `reanalysis-era5-single-levels-timeseries` als experimentell (Recherche 09.12.2026); TODOS.md existiert noch nicht.
Comparison grid:
| Choice | Current | A | B | C |
|---|---|---|---|---|
| T1 Ersatz-Abruf | Nicht-Ziel, pending | als TODO in TODOS.md | kein TODO | jetzt mitbauen |
Question D16:
D16 — Ersatz-Abruf über das gerasterte ERA5-Dataset als TODO festhalten?

Projekt: Travelworker, Spec Nicht-Ziele.

ELI10: Copernicus nennt den Zeitreihen-Datensatz, den wir nutzen, „experimentell“. Fällt er weg oder ändert sich stark, bräuchten wir einen Ersatz über den normalen ERA5-Rasterdatensatz. Das bauen wir jetzt nicht, könnten es aber als Merkposten in einer neuen TODOS.md festhalten.

Stakes: ob die Abhängigkeit später vergessen wird.

Recommendation: A, weil ein Merkposten nichts kostet und das Risiko sonst nur in der Spec steht.

Pros / cons:
✅ A: Risiko bleibt sichtbar, Einstieg beschrieben
❌ A: neue Datei TODOS.md im Repo
✅ B: keine neue Datei
❌ B: leicht zu vergessen
❌ C: unnötige Arbeit, solange der Datensatz läuft
Net: A ist ein günstiger Merkposten.
Header: TODO Ersatz
Options:
A) In TODOS.md (recommended)
Neue TODOS.md mit diesem Eintrag (Was, Warum, Vor-/Nachteile, Kontext, Abhängigkeiten).
B) Überspringen
Kein TODO; Nicht-Ziel in der Spec genügt.
C) Jetzt bauen
Ersatz-Abruf gehört in dieses Vorhaben.

State: approved
Actual answer: A) In TODOS.md (recommended), D16, Patrick 09.12.2026
Accepted scope: neue Datei TODOS.md mit dem Eintrag „Ersatz-Abruf über das gerasterte ERA5-Dataset“ (P3, Effort M).
History: –

### T2: TODO Quelle für Sonnenstunden
Finding: TODO-Kandidat, Datenvertrag (`sunshine_h` bleibt `null`, „bis eine Quelle feststeht“), Reviewer Claude
Plan baseline: Nicht-Ziel, kein TODO
Runtime evidence: ERA5 hat Sonnenscheindauer nicht in der Zeitreihen-Variablenliste (Recherche 09.12.2026); TODOS.md seit D16 vorhanden.
Comparison grid:
| Choice | Current | A | B | C |
|---|---|---|---|---|
| T1 | approved (D16) | unverändert | unverändert | unverändert |
| T2 Sonnenstunden | Nicht-Ziel, pending | als TODO in TODOS.md | kein TODO | jetzt mitbauen |
Question D17:
D17 — Suche nach einer Quelle für Sonnenstunden als TODO festhalten?

Projekt: Travelworker, Datenvertrag `sunshine_h`.

ELI10: Das Feld für Sonnenstunden ist vorgesehen, bleibt aber leer, weil der Copernicus-Zeitreihen-Datensatz keine Sonnenscheindauer liefert. Ob und woher wir die Zahl holen, ist offen.

Stakes: ob eine von Lesern gesuchte Angabe dauerhaft fehlt.

Recommendation: A, weil das Feld schon im Vertrag steht und sonst niemand nach einer Quelle sucht.

Pros / cons:
✅ A: offene Lücke bleibt sichtbar
❌ A: ein Eintrag mehr
✅ B: kein Aufwand
❌ B: Feld bleibt wohl dauerhaft leer
❌ C: Quelle unklar, sprengt dieses Vorhaben
Net: A hält die Lücke fest.
Header: TODO Sonne
Options:
A) In TODOS.md (recommended)
Eintrag „Quelle für Sonnenstunden finden“ (P3).
B) Überspringen
Kein TODO.
C) Jetzt bauen
Quelle suchen und einbauen in diesem Vorhaben.

State: approved
Actual answer: A) In TODOS.md (recommended), D17, Patrick 09.12.2026
Accepted scope: Eintrag „Quelle für Sonnenstunden finden“ (P3) in TODOS.md.
History: –

Approval readiness: PASS — geprüft R1 (D3), R2 (D4, gegenstandslos seit D10), R3 (D5), R4 (D6), R5 (D7), R6 (D8), R7 (D9), R8 (D10), R9 (D11), R10 (D12), R11 (D13), R12 (D14, nur Untersuchung freigegeben, Abhilfe offen), R13 (D15), T1 (D16), T2 (D17); Korrekturen zu O5, O6, O7 (Status), O10, O11, O12 als notwendige Umsetzung freigegebener Abläufe.

## Ergebnis der Review

### Implementation Tasks
Abgeleitet aus den Befunden dieser Review. Aufwand: human ÷ CC nach Faustregel (Gerüst ~100x, Tests ~50x, Features ~30x).

- [x] **T1 (P1, human: ~1 Tag / CC: ~30min)** — Orte — Tabellen `places`, `place_months`, `place_events`, `climate_references`, Modelle, Factories, Enums, `PlaceResource` in der Gruppe „Places Management“, Berechtigung `edit places` (R13)
  - Surfaced by: Scope (D2), R13
  - Files: database/migrations, app/Models, app/Enums, app/Filament/Resources/PlaceResource*, database/seeders/RolePermissionSeeder.php, docs/BERECHTIGUNGSMATRIX.md
  - Verify: `php artisan test --compact --filter=Place`
- [x] **T2 (P1, Patrick: ~15min)** — CDS — Account und Token anlegen, Lizenz des Datasets akzeptieren (R9)
  - Surfaced by: R9 (D11)
  - Verify: Token liegt per privater Eingabe in `.env`
- [x] **T3 (P1, human: ~3h / CC: ~20min)** — CdsClient — Laravel-`Http`-Client für Abschicken/Status/Ergebnis/Download, Testabruf Korfu Land+Meer über ein Jahr, Format in der Spec festhalten (R8, R9)
  - Surfaced by: R8 (D10), R9 (D11)
  - Files: app/Services/CdsClient.php, config/services.php, .env.example, Spec
  - Verify: Testabruf liefert Dateien; `php artisan test --compact --filter=CdsClient`
- [x] **T4 (P1, human: ~2 Tage / CC: ~1h)** — Berechnung — `climate_imports` (mit `batch_id`), `climate_days`, `climate_normals`, `Era5CsvReader`, `ClimateCalculator`, `PlausibilityChecker` inkl. R3, R4, R7, Korrekturen O6, O12; Untersuchung R12
  - Surfaced by: A3, R3, R4, R7, O6, O12, R12
  - Files: app/Services/Climate*, database/migrations, tests/Feature/Climate*
  - Verify: `php artisan test --compact --filter=Climate`
- [x] **T5 (P1, human: ~1 Tag / CC: ~40min)** — Ablauf — Jobs `SubmitEra5Request`, `ProcessEra5Result`, `ComputeClimateNormals`; Commands `climate:check-pending` (withoutOverlapping, 48 h, R6), `climate:update` (monatlich, R10), `climate:reimport`; Benachrichtigungen an `edit places` (R13)
  - Surfaced by: A2, R6, R10, R13, O5
  - Files: app/Jobs, app/Console/Commands, app/Console/Kernel.php
  - Verify: `php artisan test --compact --filter=Climate`; Regression `--filter=AttractionSeasonalStructuredDataTest`
- [x] **T6 (P1, human: ~4h / CC: ~20min)** — Push — `PlacePayloadBuilder` (golden JSON, `climate` nur bei ok/released, R11), `WordPressApiService::pushPlace()`, `travel:push {place?} {--dry-run}`, Auto-Push mit Hash (R5, R10)
  - Surfaced by: A5, R5, R10, R11
  - Files: app/Services/PlacePayloadBuilder.php, app/Services/WordPressApiService.php, app/Console/Commands
  - Verify: `php artisan test --compact --filter=PlacePush`; Regression `--filter=AttractionSync`
- [x] **T7 (P2, human: ~1h / CC: ~10min)** — Doku — DEPLOYMENT.md (CDS-Token in `.env`, kein neuer Worker), Spec-Abschnitt Format nach Testabruf
  - Surfaced by: R1, R8
  - Verify: Durchlesen
- [ ] **T8 (P1, Plugin-Repos, eigene Spec [2026-12-10-reisezeit-plugin-design.md](2026-12-10-reisezeit-plugin-design.md))** — Teil B: `manage_travel_data` auch für die bestehende Rolle `attraction_api` (O10); fehlendes `climate` behält gespeicherte Werte (R11); Spanne `recent` pro Saison im Methodik-Block (R4)
  - Surfaced by: O10, R11, R4
  - Verify: Plugin-Spec vor Teil B

### NOT in scope
- Teil B (WordPress-Plugin) im Detail: bekommt eine eigene Spec vor der Umsetzung.
- Sonnenstunden: keine Quelle, TODO (T2/D17).
- Ersatz-Abruf über das gerasterte ERA5-Dataset: TODO (T1/D16).
- Englische Website: später über `WORDPRESS_EN_*`.
- Vergleich „diese Saison gegenüber dem Mittel“: nicht verlangt.

### What already exists
- `WordPressApiService` (Auth, Timeout, `executeWithRetry`) — wiederverwendet für den Push (D2).
- `config/wordpress.php` mit `WORDPRESS_DE_API_URL` inkl. `/wp-json/attraction-manager/v1` — Endpunkt `…/places/{key}` hängt daran.
- Filament-Navigationsgruppe „Places Management“ mit `CountryResource` und `CityResource` — `PlaceResource` kommt dazu.
- Muster „Abschicken und Nachfragen“ von DataForSEO (`dataforseo:check-pending`) — Vorbild für `climate:check-pending`.
- Benachrichtigungen per `sendToDatabase` (SyncAttractionsToWordPressJob) — gleiche Technik, Empfänger nach R13.
- Scheduler-Einträge mit `withoutOverlapping()` (Kernel.php) — gleiche Konvention.

### Ablauf (Diagramm)

```
monatlich am 10. (climate:update)      Filament „Klimadaten abrufen“
              \                          /
               v                        v
        SubmitEra5Request (je Ziel/Block, batch_id) --CdsClient--> CDS
               |
   alle 5 min: climate:check-pending (withoutOverlapping)
     |- status failed ---------------------> import failed + Meldung
     |- > 48 h offen ----------------------> import failed „Zeitüberschreitung“ + Meldung (R6)
     '- successful --> ProcessEra5Result (laden, einlesen, physikalische Prüfung R7)
                          |- Fehler -------> import failed + Meldung
                          v
                 climate_days (Upsert nur eigene Spalten)
                          |  Batch fertig?
                          v
                 ComputeClimateNormals -> climate_normals (1991-2020, recent je Monat)
                          v
                 PlausibilityChecker (Referenzen R3, recent R7)
                   |- review -> Meldung an „edit places“; Freigabe übernimmt Referenzen
                   '- ok/released + JSON geändert -> pushPlace() -> WordPress
                                                       '- Fehler -> Meldung + Log (R5)
```

### Failure modes
| Pfad | Realistischer Ausfall | Test / Behandlung | Für Nutzer sichtbar? |
|---|---|---|---|
| Abschicken | CDS lehnt Zeitraum ab | Blöcke 10 Jahre/1 Jahr; Fehler → failed | ja, Meldung |
| Nachfragen | Anfrage hängt | 48 h → failed (R6), Test | ja, Meldung |
| Einlesen | Format geändert | physikalische Prüfung (R7), failed | ja, Meldung |
| Rechnen | Monat unvollständig | je Kennzahl ausgelassen, > 1 Jahrgang fehlt → review | ja, review |
| Prüfen | Werte unplausibel | review, kein Push | ja, Meldung |
| Push | WordPress 401/403/5xx | Meldung + Log (R5), Test | ja, Meldung |
| Scheduler | Lauf fällt aus | nächster Monat holt nach (R10) | nein, heilt selbst |

Keine Lücke ohne Test, ohne Behandlung und still: 0 kritische Lücken.

### Worktree parallelization strategy
| Step | Modules touched | Depends on |
|------|----------------|------------|
| T1 Orte | database/, app/Models, app/Filament | — |
| T3 CdsClient + Testabruf | app/Services, config/ | T2 (Token) |
| T4 Berechnung | app/Services/Climate*, database/ | T3 (echtes Format) |
| T5 Ablauf | app/Jobs, app/Console | T1, T4 |
| T6 Push | app/Services, app/Console | T1, T4 |
| T8 Plugin Teil B | anderes Repo | eigene Spec |

Lane A: T1 → T5/T6 (teilen app/Console). Lane B: T3 → T4. Lane C: T8 (anderes Repo). Launch A + B (sobald Token da), C nach Plugin-Spec. Konflikt: T5 und T6 beide in app/Console → nacheinander.

### Unresolved decisions that may bite you later
- R12 (D14): Umgang mit ERA5-Abweichung an Küsten — Untersuchung nach dem Testabruf freigegeben, Abhilfe (Hinweis, Grenzen oder Korrektur) noch nicht entschieden.

### Reality rows
- premise-table: Live-Worker nur `default` (Memory, unverified im Code) | `retry_after` 90 (config/queue.php:41) pass | API-URL mit `/wp-json/attraction-manager/v1` (.env:57) pass | `withoutOverlapping` (app/Console/Kernel.php:25–34) pass | Rolle nur angelegt, wenn fehlend (class-capabilities.php:45) pass | Meldung nur an Auslöser (SyncAttractionsToWordPressJob.php:87) pass | ERA5 5 Tage Verzug (Web, unverified lokal) | CSV-Format (unverified, Testabruf) — unverified=3
- already-done: `git log origin/main --since=2026-12-09` auf die genannten Dateien: keine Treffer; Grep climate/places/era5 trifft nur die Navigationsgruppe „Places Management“ (ece957b), passt zu PlaceResource.
- surface-check: `climate:*`, `travel:push` existieren noch nicht (artisan list), keine Kollision; `attractions:sync-wordpress` vorhanden (Kernel.php:31).
- binding-decisions: `gstack-decision-search` leer; Patricks Entscheidungen D1–D17 in diesem Dokument; D10 hebt die Prompt-Vorgabe „REST nicht aus PHP“ bewusst auf.
- numbers: alle Mengen als [estimated] markiert (Dateien, Zeilen, Laufzeiten).
- deferred-asks: kein verknüpftes Issue; Prompt-Punkte außerhalb Teil A stehen in NOT in scope bzw. Teil B.
- pr-count: kein ship-policy; ein PR je Repo (Laravel Teil A, Plugin Teil B) wie in CLAUDE.md verlangt.

REALITY: premise-table pass 8 Prämissen, unverified=3 app/Console/Kernel.php:25
REALITY: already-done pass keine Vorarbeit auf main app/Providers/Filament/AdminPanelProvider.php:63
REALITY: surface-check pass neue Commands kollisionsfrei app/Console/Kernel.php:31
REALITY: binding-decisions pass D1–D17 gelten, D10 überstimmt Prompt docs/superpowers/specs/2026-12-09-reisezeit-design.md:1
REALITY: numbers pass Schätzungen markiert docs/superpowers/specs/2026-12-09-reisezeit-design.md:1
REALITY: deferred-asks pass kein Issue verknüpft docs/superpowers/specs/2026-12-09-reisezeit-design.md:1
REALITY: pr-count pass ein PR je Repo CLAUDE.md:8

### Completion summary
- Step 0: Scope Challenge — scope accepted as-is (kleinere Anordnung D2 ohne Funktionsverlust)
- Reality rows: 7/7 applicable rows emitted, 3 unverified premises
- Architecture Review: 2 issues found (hängende Anfragen R6, Jahreszeiten-Zuordnung in zwei Repos)
- Code Quality Review: 3 issues found (Idempotenz, Token-Schutz, Fehlervertrag)
- Test Review: diagram produced, 0 gaps identified (alle neuen Pfade im Testplan)
- Performance Review: 1 issue found (CSV zeilenweise lesen, Upsert in Blöcken)
- NOT in scope: written
- What already exists: written
- TODOS.md updates: 2 items proposed to user (beide angenommen)
- Failure modes: 0 critical gaps flagged
- Unresolved decisions: 1 in this review (R12)
- Outside voice: Codex nicht installiert; native Fallback (Claude-Plan-Agent) completed, 12 Befunde; outside coverage unavailable
- Parallelization: 3 lanes, 2 parallel / 1 sequential
- Lake Score: N/A (keine Completeness-Bewertung in den Fragen)

## GSTACK REVIEW REPORT

| Review | Trigger | Why | Runs | Status | Findings |
|--------|---------|-----|------|--------|----------|
| CEO Review | `/plan-ceo-review` | Scope & strategy | 0 | — | — |
| Outside Review | codex-plan-review via `/plan-eng-review` (Codex nicht installiert, nativer Fallback) | Independent 2nd opinion | 1 | unavailable (native completed) | 12 Befunde, alle entschieden oder als Korrektur übernommen; R12 Untersuchung offen |
| Eng Review | `/plan-eng-review` | Architecture & tests (required) | 1 | ISSUES OPEN | 6 issues, 0 critical gaps |
| Design Review | `/plan-design-review` | UI/UX gaps | 0 | — | — |
| DX Review | `/plan-devex-review` | Developer experience gaps | 0 | — | — |

- **OUTSIDE COVERAGE:** provider codex, phase plan-review, outside_status unavailable (CLI nicht installiert); nativer Claude-Plan-Agent completed mit 12 Befunden (source in-host), zählt nicht als externe Abdeckung.
- **VERDICT:** keine Review CLEAR — eng review required (alle 6 Befunde sind entschieden und als Aufgaben geplant; Status bleibt ISSUES OPEN bis zur Umsetzung).

**UNRESOLVED DECISIONS:**
- R12 (D14): Umgang mit ERA5-Abweichung an Küsten — Abhilfe nach dem Testabruf Korfu entscheiden
