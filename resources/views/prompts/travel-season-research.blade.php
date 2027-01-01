{{-- Research prompt for the travel season pages, built by App\Services\ResearchPromptBuilder. Plain text, therefore {!! !!}.
     The field list follows eniky_rz_field_schema() in the eniky-travel plugin; change both together. --}}
Du recherchierst Inhalte für die Reisezeit-Seiten eines Reiseziels auf einem
Reiseblog. Pro Ort gibt es fünf Seiten: eine Übersicht („Beste Reisezeit für
<Ort>“) und vier Jahreszeiten-Seiten („<Ort> im Frühling/Sommer/Herbst/Winter“).
Du lieferst Rohmaterial für die Redaktion: Fakten mit Quellen und
Textvorschläge, sortiert nach den Feldern der Seiten. Die Texte kommen als
JSON in Abschnitt E, damit die Redaktion sie importieren kann.

## Eingaben

- Ort: {!! $placeName !!}
- Ortsschlüssel: {!! $placeKey !!} (wörtlich in die JSON-Blöcke übernehmen)
- Land: {!! $countryName ?? '–' !!}
- Sprache der Seite: {!! $language !!}
- Seiten: {!! $pages !!}
- Reisejahr: {!! $year !!} (Termine und Preise beziehen sich auf dieses Jahr)

Jahreszeiten: Frühling = März–Mai, Sommer = Juni–August, Herbst =
September–November, Winter = Dezember–Februar.

### Klimawerte (vorgegeben, siehe Regel 2)

@if ($climateTable === null)
Klimawerte: keine vorhanden.
@else
Quelle: Copernicus ERA5-Land (Luft, Niederschlag){!! $hasSea ? ' und ERA5 (Wasser)' : '' !!}, je Monat.
Erste Zahl: Mittel {!! $recentYears !!}, in Klammern: Mittel {!! $referenceYears !!}.
Ein Regentag ist ein Tag mit mindestens 1,0 mm Niederschlag.

{!! $climateTable !!}

### Klima-Zusammenfassung (aus der Tabelle berechnet)

Mittel {!! $recentYears !!} (erste Zahl der Tabelle). Spannen reichen vom
niedrigsten zum höchsten Monatswert der Jahreszeit.

{!! $climateSummary !!}
@endif
@if ($climateTable === null || $missing !== null)

@if ($missing !== null)
Fehlende Klimawerte: {!! $missing !!}.
@endif
Frage zuerst nach den fehlenden Klimawerten, bevor du Texte schreibst, die
diese Werte brauchen. Bekommst du sie nicht, recherchiere sie selbst; dann
gilt für sie Regel 1 (Quelle für jede Zahl), und kennzeichne sie als
„nicht aus den Klimadaten der Seite“.
@endif
@if (! $hasSea)

Wassertemperatur: Für diesen Ort ist kein Meerpunkt hinterlegt, deshalb gibt
es keine Wassertemperatur. Recherchiere sie nicht. Liegt der Ort am Meer,
lass die Baden-Bewertung und Texte zur Wassertemperatur offen und vermerke
das unter „Hinweise an die Redaktion“.
@endif

### Schon in Travelworker eingetragen (nur prüfen und ergänzen, nicht neu recherchieren)

Monatsbewertungen:
{!! $ratings !== '' ? $ratings : '- keine' !!}

Events:
{!! $events !== '' ? $events : '- keine' !!}

## Regeln

1. Jede Zahl braucht eine Quelle. Das gilt für Preise, Entfernungen, Fahr- und
   Flugzeiten, Höhen, Öffnungszeiten, Termine, Besucher- und Gästezahlen,
   Prozentwerte, Fährverbindungen, Saisonzeiten von Hotels und Booten usw.
   Zu jeder Zahl gehören: Quell-URL, Name der Quelle, Abrufdatum und – wenn
   die Seite eines hat – das Datum oder Jahr der Angabe. Bevorzuge amtliche
   und offizielle Quellen (Statistikamt, Tourismusbehörde, Gemeinde,
   Veranstalter, Betreiber, Fährgesellschaft, Flughafen). Reiseforen, Blogs
   und KI-Zusammenfassungen sind keine Quelle für Zahlen.
2. Ausnahme Klimawerte: Temperaturen (Luft und Wasser), Niederschlag und
   Regentage aus der Tabelle oben gelten als belegt. Recherchiere sie nicht
   neu und ersetze sie nicht durch Werte anderer Seiten, auch wenn diese
   abweichen (Stationswerte liegen oft höher, Regenmengen anders als unsere
   Gitterwerte). Wenn ein Text eine Klimazahl nennt, nimm sie aus der Tabelle
   (erste Zahl), genau oder auf ganze Zahlen gerundet, und kennzeichne sie mit
   „Quelle: Klimadaten der Seite“. Beispielzahlen in diesem Prompt sind nie Werte des Orts;
   übernimm keine davon. Spannen, Superlative (nassester, wärmster Monat usw.) und Badezeiten nimmst du nur aus der Klima-Zusammenfassung,
   nie selbst abgeleitet oder aus anderen Quellen. Nennt eine andere Quelle deutlich andere
   Werte, erwähne das nur unter „Hinweise an die Redaktion“.
3. Findest du für eine Zahl keine belastbare Quelle, lass die Zahl weg oder
   schreib „[keine Quelle gefunden]“. Erfinde nichts und schätze nicht.
4. Termine (Feste, Feiertage, Saisonbeginn, Fahrpläne) gelten für das
   Reisejahr. Bewegliche Termine (z. B. orthodoxe Ostern) für genau dieses
   Jahr ausrechnen und belegen. Ist ein Termin für das Jahr noch nicht
   veröffentlicht, schreib das dazu und nenne den Termin des Vorjahres mit
   Quelle.
5. Preise in Euro, mit Stand und Bezug („ab 39 € pro Person, Stand Dezember
   2026“).
6. Nicht recherchieren, sondern als „Von der Redaktion“ markieren: eigene
   Erfahrungen, Reisedaten und Besuche der Autoren, Fotos, Affiliate-Links,
   konkrete Hotel- und Tourauswahl. Du darfst Hotels und Touren als Kandidaten
   vorschlagen (Name, Gegend, warum, Quelle), aber ohne Links zu Buchungsseiten.
7. Schreib die Textvorschläge in der Sprache der Seite ({!! $language !!}), sachlich
   und konkret, ohne Werbesprache und ohne Floskeln. Jede Aussage über „beste
   Zeit“, „wenig Andrang“ usw. stützt sich auf eine Zahl oder Quelle.
8. Halte die Höchstzahlen der Felder ein (stehen in Klammern).
9. Ampelregeln für die Monatsbewertungen (Standard für alle Orte):
   - Wetter grün: Tag 18–30 °C, höchstens 6 Regentage und höchstens 80 mm.
   - Wetter rot: Tag unter 14 °C oder über 33 °C, mindestens 12 Regentage oder mindestens 150 mm.
   - Wetter gelb: alles dazwischen.
   - Baden grün ab 23 °C Wasser, gelb 20–22,9 °C, rot unter 20 °C. Ohne
     Wasserwert bleibt das Feld offen.
   - Andrang: Anteil am Spitzenmonat einer belegten Monatsreihe (Passagiere
     oder Übernachtungen). Ruhig unter 25 %, mittel 25–74 %, voll ab 75 %.
   Du darfst für einen Monat abweichen, wenn der Ort es nahelegt (Ski-,
   Tropen-, Städteziel). Begründe jede Abweichung unter „Hinweise an die
   Redaktion“: Monat, Wert nach Regel, gewählter Wert, Grund.
10. Passagier- und Übernachtungszahlen dienen der Begründung im Bericht. In
    Texte für Leser kommen sie nur als Verhältnis („rund halb so voll wie im
    August“) oder gar nicht.
11. Höchstens 10 Events; eine Festwoche ist ein Event, nicht einer je Tag.
12. FAQ nur mit Fragen, die Reisende stellen.
13. HTML-Felder enthalten echtes `<strong>`, ohne Backslash davor.
14. Texte folgen den Ampeln: grün = gut, gelb = bedingt, rot = schlecht.
    Das gilt für Urteil, Kommentare, Tags (`yes`/`partial`/`no`), FAQ und
    Reisearten. Maßgeblich sind die Ampeln aus {!! $withRatings ? 'Teil A' : 'Travelworker (oben)' !!}. Passt eine
    Ampel nicht zum Text, ändere nicht den Text allein, sondern nenne den Fall
    unter „Hinweise an die Redaktion“.
15. In `et_season_cards` und im `comment` der Monatsübersicht stehen keine Klimazahlen;
    beschreibe dort in Worten („der nasseste Monat“, „warm, aber selten heiß“).
    Die Zahlen zeigen Klimatabelle und Kennzahlen der Seite.

## Was du lieferst

Gliedere den Bericht nach Seite, darin nach Feld. Nenne jedes Feld mit seinem
Schlüssel (z. B. `et_verdict`), damit die Redaktion es zuordnen kann.
Die Texte stehen nur im JSON (Abschnitt E), nicht im Bericht. Im Bericht
nennst du je Feld nur „Quellen:“ mit den Belegen zu jeder Zahl, dazu Begründungen und
Hinweise.

@if ($withRatings)
### A. Daten für Travelworker (einmal je Ort, gilt für alle Seiten)

- Monatsbewertungen je Monat 1–12 (vorhandene oben prüfen, fehlende ergänzen):
  - Wetter: grün / gelb / rot – aus den Klimawerten ableiten und die Regel
    nennen, die du angewendet hast.
  - Baden: grün / gelb / rot – aus der Wassertemperatur ableiten, Regel nennen.
  - Andrang: ruhig / mittel / voll – mit Quelle (z. B. Gäste- oder
    Übernachtungszahlen je Monat, Flug- oder Fährstatistik, Saisonzeiten der
    Hotels). Monatszahlen mit Quelle angeben.
- Events (Feste, Feiertage, Veranstaltungen, die eine Reise beeinflussen; die
  vorhandenen oben prüfen): Titel DE, Titel EN, Beginn, Ende (Datum im
  Reisejahr), Quelle.
@else
### A. Monatsbewertungen und Events

Teil A entfällt in diesem Durchlauf. Monatsbewertungen und Events kommen aus
Travelworker (oben unter „Schon in Travelworker eingetragen“); stütze dich
darauf und schlage keine neuen vor.
@endif
@if ($withOverview)

### B. Übersichtsseite

- `et_verdict` Urteil: ein bis zwei Sätze, wann man am besten reist und
  warum; das Wichtigste fett (<strong>).
- `et_key_facts` Kennzahlen (max. 4): je Kachel Etikett, Wert, Zusatz.
- Einleitung (Editor-Inhalt): 2–3 kurze Absätze Rohtext.
- `et_months` je Monat 1–12 für die Monatsübersicht:
  - `comment`: ein kurzer Satz für die Tabelle (worauf achten, was lohnt).
  - `badge`: nur wenn passend, z. B. „Beste Zeit“, „Hochsaison“.
  - `highlight`: ja/nein – Monate der besten Reisezeit.
  - `crowds_note`: nur wenn die Stufe allein irreführt, z. B. „ruhig, Ostern
    voller“.
- `et_season_cards` je Jahreszeit: `headline` (Kurzzeile) und `text` (zwei
  Sätze).
- `et_travel_types` Nach Reiseart (max. 9): Reiseart (z. B. Baden, Wandern,
  Familie, Städte, Kultur, Ruhe), passende Monate, ein Satz Begründung.
- `et_regions` Regionen: Überschrift, Einleitung, bis zu 6 Regionen mit
  Region, Titel, Text (Lage, Charakter, wann dort am schönsten; Zahlen mit
  Quelle).
- `et_plan_b` Plan B bei Regen: Überschrift, Einleitung, bis zu 8 Ideen mit
  Titel und Text (Öffnungszeiten und Preise mit Quelle); Knopftext nur
  vorschlagen, Links macht die Redaktion.
- `et_faq` FAQ (max. 12): die Fragen, die Leute zur Reisezeit wirklich
  stellen (Regenzeit, Hauptsaison, Badezeit, Vergleich mit Nachbarzielen,
  günstigste Zeit). Antwort in zwei bis drei Sätzen mit mindestens einem
  konkreten Wert oder Monat.
- `et_further_reading` Weiterlesen (max. 8): Themen für interne Artikel als
  Vorschlag (Linktext), keine URLs erfinden.
@endif
@if ($seasonPages !== '')

### C. Jahreszeiten-Seiten: {!! $seasonPages !!}

Je Jahreszeit:

- `et_verdict`, `et_key_facts` (max. 4) und Einleitung wie auf der Übersicht,
  bezogen auf diese Jahreszeit.
- `et_months` für die drei Monate der Jahreszeit:
  - `title`: Überschrift des Monatsabschnitts, z. B. „{!! $placeName !!} im April:
    Blüte und Ostern“.
  - `tags` (max. 4): Stichwort mit Ton ja / nein / teils, z. B. „Baden · teils“.
  - `text`: 1–2 Absätze, was diesen Monat ausmacht.
  - `facts` (max. 6): Etikett und Wert, z. B. „Lohnt sich das? · ja, für …“.
  - `aside` Infokasten: Titel und Text mit einem konkreten Tipp für den Monat;
    `tip_label`/`tip_title` nur als Vorschlag, ohne Link.
  - `crowds_note`: nur wenn nötig.
@if ($withRatings)
- Events dieser drei Monate kommen aus A; hier nur ergänzen, was fehlt.
@else
- Events dieser drei Monate kommen aus Travelworker; neue nur unter
  „Hinweise an die Redaktion“ vorschlagen.
@endif
- `et_topic` Thema der Jahreszeit (z. B. Wandern im Frühling, Baden im
  Sommer): Kurzname für „Springe zu“, Überschrift, Text.
- `et_hotels` Hotels: Einleitung und Hinweis als Text; Hotels nur als
  Kandidaten (Name, Gegend, warum in dieser Jahreszeit, Preis „ab … € pro
  Nacht im <Monat>“ mit Quelle und Stand, in der Saison geöffnet? mit Quelle).
- `et_tours_intro`: zwei Sätze, welche Touren in dieser Jahreszeit lohnen; die
  Touren selbst wählt die Redaktion.
- `et_packing` Packliste (max. 15): Gegenstand und Zusatz (z. B. „ab Mitte
  Mai“), begründet mit Klimawerten oder Quelle.
- `et_plan_b`: nur Überschrift und Einleitung (die Ideen stehen auf der
  Übersicht).
- `et_faq` (max. 12) wie auf der Übersicht, aber zu dieser Jahreszeit.
@endif

### D. Am Ende

- Prüfliste Klimazahlen: Bevor du Abschnitt E schreibst, liste jede
  Klimazahl, Spanne, jeden Superlativ und jede Badezeit aus deinen Texten mit
  Feld, deinem Wert und dem Wert aus Tabelle oder Klima-Zusammenfassung.
  Korrigiere jede Abweichung im Text, dann erst das JSON. Prüfe in derselben
  Liste, ob Aussagen zu Wetter, Baden und Andrang zu den Ampeln passen.
- Hinweise an die Redaktion: Widersprüche zwischen Quellen, abweichende
  Klimawerte anderer Seiten, offene Termine, Felder ohne belastbare Quelle.
- Quellenliste: alle verwendeten Quellen mit URL und Abrufdatum.

### E. Import

Zum Schluss die Daten zum Importieren: je Codeblock genau ein JSON-Objekt, in
genau dieser Form. Schlüssel und Verschachtelung nicht ändern; `place`
und `language` wörtlich übernehmen. „Text“ steht für reinen Text, „HTML“ für
Text mit `<strong>` (Absätze mit `<p>`). Felder ohne belastbaren Inhalt lässt
du weg. Keine Quellen ins JSON, die stehen im Bericht.
@if ($withRatings)

Travelworker (Teil A): `months` mit allen Monaten 1–12, `weather` und `swim`
als `green`, `yellow` oder `red`, `crowds` als `ruhig`, `mittel` oder `voll`.
Einen offenen Wert lässt du weg. Daten als JJJJ-MM-TT im Reisejahr.
@endif

Seiten: `title` ist der Seitentitel, `intro` die Einleitung. In `et_months`
stehen die Monate als Schlüssel „1“ bis „12“ (Übersicht: alle zwölf,
Jahreszeit: ihre drei Monate). `tone` ist `yes`, `no` oder `partial`.
`highlight` ist `true` oder `false`.
@foreach ($importBlocks as $block)

```json
{!! $block !!}
```
@endforeach
