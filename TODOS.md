# TODOS

## Reisezeit / Klimadaten

### Ersatz-Abruf über das gerasterte ERA5-Dataset

**What:** Zweiten Abrufweg über `reanalysis-era5-single-levels` (gerastert, ein Rasterpunkt je Koordinate) bauen, der dieselben Tageswerte in `climate_days` schreibt.

**Why:** Der genutzte Datensatz `reanalysis-era5-single-levels-timeseries` ist laut ECMWF experimentell; Format oder Verfügbarkeit können sich kurzfristig ändern. Ohne Ersatz stehen die monatlichen Updates still.

**Context:** Spec `docs/superpowers/specs/2026-12-09-reisezeit-design.md` (Datenquelle, Nicht-Ziele, Review T1). Die Berechnung ab den Tageswerten bleibt gleich; nur `CdsClient`-Anfrage und Einlesen (NetCDF/GRIB statt CSV) sind neu. Einstieg: Anfrage mit `area` um die Koordinate, Variablen wie im Zeitreihen-Abruf.

**Effort:** M
**Priority:** P3
**Depends on:** Reisezeit Teil A (A2, A3) fertig

### Quelle für Sonnenstunden finden

**What:** Eine Datenquelle für mittlere Sonnenstunden je Monat und Ort finden und `sunshine_h` im Datenvertrag befüllen.

**Why:** Das Feld ist im Vertrag vorgesehen, bleibt aber `null`; Sonnenstunden gehören zu den meistgesuchten Angaben bei der Reisezeit.

**Context:** Der ERA5-Zeitreihen-Datensatz liefert keine Sonnenscheindauer (Spec `docs/superpowers/specs/2026-12-09-reisezeit-design.md`, Review T2). Kandidaten prüfen (Lizenz, Abdeckung der Testorte, Zeitraum 1991–2020), dann als weitere Kennzahl in `climate_normals`.

**Effort:** M
**Priority:** P3
**Depends on:** Reisezeit Teil A fertig
