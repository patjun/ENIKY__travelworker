# Reisezeit-Seiten für einen Ort anlegen

Ablauf von „neuer Ort“ bis zu den fünf veröffentlichten Seiten je Sprache:
Übersicht („Beste Reisezeit für …“) und Frühling, Sommer, Herbst, Winter.
Deutsch auf vonortzuort.reisen, Englisch auf fromplacetoplace.travel.

Daten wie Klima, Monatsbewertungen, Events und Touren pflegst du in **Travelworker**.
Texte und Redaktionsfelder pflegst du in **WordPress** auf der jeweiligen Seite.

## 1. Ort in Travelworker anlegen

Places Management → **Reisezeit-Orte** → Neu.

| Feld | Hinweis |
|---|---|
| Schlüssel | z. B. `korfu`. Nicht mehr ändern, WordPress verknüpft die Seiten darüber. |
| Land, Name (DE), Name (EN), Zeitzone | |
| WordPress-Kategorie DE / EN (Slug) | Nur der Slug der Ortskategorie, z. B. `korfu` bzw. `corfu`, nicht `griechenland/korfu`. Die Kategorie muss in WordPress schon existieren. |
| Koordinaten Land / Meer | **Koordinaten suchen** trägt den Landpunkt ein (OpenStreetMap, sucht mit Name (EN) und Land). Danach auf der Karte „Landpunkt“ prüfen und die Karte „Meerpunkt“ ins Wasser schieben, einige Kilometer vor die Küste. Die Kartenmitte ist jeweils der Punkt. Copernicus nimmt für das Wasser den nächsten Rasterpunkt (alle 0,25°, etwa 25 km); unter der Karte steht, welcher das ist, mit Link zum Prüfen. Liegt er an Land, gibt es keine Wassertemperatur. Ohne Meerpunkt gibt es keine Wassertemperatur und keine Baden-Ampel. |
| Anbieter | Viator-Destination-ID, GetYourGuide-Umkreis, nur für die Tourensuche. |

## 2. Klimadaten abrufen

Kopfzeile → **Klimadaten abrufen**. Das Ergebnis kommt als Meldung in die Glocke.

- Status **OK**: Die Daten gehen automatisch an beide WordPress-Seiten.
- Status **Prüfen**: Die Werte und die „Hinweise der Prüfung“ ansehen, dann **Freigeben**.
  Erst danach werden die Klimawerte gesendet.

Kommt „CDSAPI_KEY is not set“, obwohl der Schlüssel in der `.env` steht, muss der Server
`config:cache` und `queue:restart` ausführen (siehe DEPLOYMENT.md).

## 3. Recherche mit der KI

Kopfzeile → **Recherche & WordPress** → **Recherche-Prompt**. Dort Sprache, Reisejahr und Seiten
wählen und auf **Kopieren** klicken. Den Prompt in Claude einfügen.

**Teil A (Bewertungen und Events) abfragen** ist bei Deutsch an und bei Englisch aus. Teil A
braucht es nur einmal je Ort.

Die Antwort ist Rohmaterial, gegliedert in fünf Teile:

- **A**: Daten für Travelworker, nämlich Monatsbewertungen und Events.
- **B**: Felder der Übersichtsseite.
- **C**: Felder der Jahreszeiten-Seiten.
- **D**: Hinweise und Quellen.
- **E**: Import, also die Texte und Daten als JSON-Blöcke zum Einfügen.

Im Bericht stehen je Feld, z. B. `et_verdict`, nur Quellen und Hinweise. Die Texte selbst
stehen nur im JSON. Für die Ampel gelten Standardregeln; weicht die KI für einen Monat ab,
begründet sie das unter „Hinweise an die Redaktion“.

Prüfen, bevor etwas übernommen wird:

- Stimmt die **Prüfliste Klimazahlen** im Bericht? Dort stehen jede Klimazahl, jede Spanne und jeder Superlativ aus den Texten neben dem Wert aus der Klimatabelle bzw. der Klima-Zusammenfassung. Die Zusammenfassung (Spannen je Jahreszeit, nassester und wärmster Monat, Badezeit) berechnet Travelworker selbst. Passen die Texte zu den Ampeln?
- Hat jede Zahl eine Quelle? Stichproben bei Preisen, Terminen und Fährzeiten.
- Sind die Termine für das Reisejahr richtig? Das gilt besonders für bewegliche Feste wie das orthodoxe Ostern.
- Was die Antwort mit „Von der Redaktion“ markiert, also eigene Erfahrungen, Fotos, Hotel- und Tourauswahl, schreibst du selbst.

Die englischen Seiten brauchen einen eigenen Prompt mit Sprache Englisch. Teil A kommt nur einmal
nach Travelworker, nicht doppelt.

## 4. Teil A in Travelworker eintragen

**Recherche & WordPress** → **Recherche importieren**. Den ganzen Abschnitt „E. Import“
einfügen; Travelworker nimmt sich den Block mit `"target": "travelworker"` heraus.

- Nur leere Werte werden gefüllt. Was schon eingetragen ist, bleibt. Soll ein Wert neu kommen,
  vorher in der Liste leeren.
- Ein Event wird nicht angelegt, wenn es schon eines mit gleichem Beginn und gleichem Titel (DE)
  gibt. Formuliert die KI den Titel anders, entsteht ein zweites; die Meldung listet die neuen
  Events, das doppelte dann löschen.
- Ungültige Werte und Daten außerhalb des Reisejahres werden übersprungen und gemeldet.
- Passt der Ort nicht, wird nichts gespeichert.

Von Hand geht es auf der Bearbeitungsseite des Orts, unten:

- **Monatsbewertungen**: je Monat Wetter, Baden und Andrang. Alle 12 Monate sind schon angelegt; die Werte wählst du direkt in der Liste, sie werden sofort gespeichert. Nur Monate mit allen drei Werten gehen an WordPress.
- **Events**: Titel DE und EN, Beginn und Ende.

Danach **Recherche & WordPress** → **An WordPress senden**. Das schickt Ort, Klima, Bewertungen
und Events an beide Seiten. Das muss vor dem Import in WordPress (Schritt 6) passieren.

## 5. Touren (optional)

Jede Tour gibt es je Ort nur einmal. Reiter **Touren**:

- **Alle Touren** zeigt jede Tour einmal, mit den Seiten, auf denen sie steht.
- Je Seite und Sprache gibt es einen eigenen Reiter, z. B. „Sommer DE“ oder „Übersicht EN“. Dort sortierst du per Ziehen; die Reihenfolge gilt nur für diese Seite in dieser Sprache. Die ersten drei aktiven Touren werden gezeigt.
- **Touren suchen** (im Reiter einer Seite): Viator und GetYourGuide durchsuchen, das braucht die API-Schlüssel. Viator funktioniert live erst mit dem Produktionsschlüssel. Die Tour kommt nur auf diese Seite in dieser Sprache.
- **GYG-Tour hinzufügen** (im Reiter einer Seite): Eine GetYourGuide-Tour von Hand mit Adresse und Titel je Sprache anlegen. Ist sie schon eingetragen, wird sie nur auf die Seite gesetzt.
- **Bearbeiten**: Beschreibung DE und EN (Fett und Links, Links nur mit https://) und die Seiten je Sprache ankreuzen. Neue Viator-Touren bekommen die Beschreibung von Viator vorausgefüllt; **Beschreibung von Viator laden** ersetzt sie später auf Knopfdruck.
- **Von dieser Seite entfernen** nimmt die Tour nur von der Seite. **Löschen** löscht die Tour ganz, auf allen Seiten.

Nachts werden je Sprache nur Touren geprüft, die in dieser Sprache auf mindestens einer Seite stehen. Ändert sich ihr Status, sendet Travelworker selbst.

## 6. Seiten in WordPress anlegen

Auf vonortzuort.reisen: **Reisezeiten** → **Recherche importieren**. Den ganzen Abschnitt
„E. Import“ der deutschen Antwort einfügen. Das Plugin nimmt die Blöcke mit
`"target": "wordpress"` und der Sprache der Site:

- Fehlende Seiten entstehen als Entwurf mit Titel, Ort, Saison, Einleitung und Feldern.
- Bei vorhandenen Entwürfen werden nur leere Felder gefüllt.
- Veröffentlichte Seiten bleiben unverändert; die Liste zeigt, was gefüllt worden wäre.
- Bilder, Links, eigene Erfahrungen, Reisedaten, Hotelauswahl und Weiterlesen importiert das
  Plugin nie. Die trägst du selbst ein.
- Vorher offene Bearbeitungsseiten dieser Seiten schließen, sonst überschreibt das nächste
  Speichern dort den Import.

Danach jede Seite öffnen und wie unten fertig machen. Ohne Import: **Reisezeit-Seite
hinzufügen**, fünfmal für Übersicht, Frühling, Sommer, Herbst und Winter.

Nach einem Import sind Titel, Ort, Saison, Einleitung und Redaktionsfelder schon gesetzt; dann
nur prüfen und ab Punkt 4 ergänzen.

1. Titel eintragen, z. B. „Korfu im Herbst“ oder „Beste Reisezeit für Korfu“.
2. In der Box **Reisezeit** den **Ort** und die **Saison** wählen. Steht beim Ort „(not pushed)“,
   fehlt Schritt 2 oder 4.
3. Den Editor-Inhalt füllen. Das ist die Einleitung.
4. Die Redaktionsfelder aus Teil B bzw. C prüfen oder übertragen, dazu das, was die Redaktion
   selbst einträgt: eigene Erfahrungen, Bilder, Links, Hotels, Weiterlesen.
5. Beitragsbild, Auszug und Yoast-Titel bzw. Beschreibung setzen.
6. Vorschau ansehen und veröffentlichen.

Das passiert automatisch:

- **Kategorie und URL** kommen aus dem Ort, z. B. `/griechenland/korfu/reisezeit/herbst/`.
  Die Kategorie nicht von Hand ändern.
- **Klimawerte, Monatsbewertungen, Events und Touren** kommen aus Travelworker.
- **Kampagnen-ID** für Partnerlinks, z. B. `korfuherbst`.
- Je Ort und Saison darf nur **eine** Seite veröffentlicht sein. Eine zweite fällt auf
  „Entwurf“ zurück, mit Hinweis.

Warnungen in der Box:

| Warnung | Bedeutung |
|---|---|
| Travelworker has not pushed this place … | Ort noch nicht gesendet (Schritt 2 bzw. 4). |
| … no category slug for this place | Kategorie-Slug fehlt in Travelworker. |
| The category pushed … does not exist | Slug passt zu keiner Kategorie dieser Site. |

## 7. Englische Seiten

Dasselbe auf fromplacetoplace.travel mit dem englischen Prompt (ohne Teil A); für den Import den
Abschnitt „E. Import“ der englischen Antwort nehmen. Die URL sieht dann so aus:
`/…/corfu/best-time-to-visit/autumn/`.

Beim Veröffentlichen verknüpft das Plugin die Seite über MultilingualPress mit der deutschen
Seite gleichen Orts und gleicher Saison. Daraus entsteht hreflang. Das geschieht nur, wenn
beide Seiten veröffentlicht sind und noch keine Übersetzung haben.

## 8. Kontrolle nach dem Veröffentlichen

- Die URL und die Breadcrumb stimmen.
- Klimatabelle, Monatsampel und Events sind zu sehen.
- Die Links zwischen Übersicht und Jahreszeiten funktionieren.
- hreflang DE und EN steht im Quelltext.
- FAQ-Schema prüfen, z. B. mit dem Rich-Results-Test.

## Später ändern

- Klima, Bewertungen, Events: in Travelworker ändern und auf **An WordPress senden** klicken.
  Ein zweiter Import füllt nur, was noch leer ist, z. B. die Baden-Werte, wenn die
  Wassertemperatur nachkommt.
  Die Seiten zeigen den neuen Stand, das Änderungsdatum für Google zieht mit.
- Kategorie-Slug ändern: Alle Seiten des Orts bekommen eine neue URL, **ohne Weiterleitung**.
  Die Weiterleitung muss dann von Hand angelegt werden.
- Neues Reisejahr: neuen Prompt mit dem neuen Jahr erzeugen, Termine und Preise abgleichen.
