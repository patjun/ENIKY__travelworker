# Deployment und Server

Die Laravel-App läuft unter `https://bloghelper.eniky.net`, verwaltet über Ploi. Vor der App sitzt ein nginx-Passwortschutz (HTTP Basic Auth), deshalb antworten alle Seiten ohne Zugangsdaten mit `401`.

- Pfad: `/home/bloghelper-ev5vk/bloghelper.eniky.net`
- Benutzer: `bloghelper-ev5vk`
- PHP: **8.3** (`composer.json` verlangt seit 06.07.2026 `^8.3`)

## Deploy-Script (Ploi)

```bash
cd /home/bloghelper-ev5vk/bloghelper.eniky.net
git pull origin main

{SITE_COMPOSER} install --no-interaction --prefer-dist --optimize-autoloader --no-dev

npm ci
npm run build

{SITE_PHP} artisan migrate --force
{SITE_PHP} artisan optimize:clear
{SITE_PHP} artisan optimize
{SITE_PHP} artisan queue:restart

echo "" | sudo -S service php8.3-fpm reload
echo "🚀 Application deployed!"
```

- `migrate --force` läuft bei jedem Deploy automatisch. Ein Merge nach `main` mit neuer Migration wird also mit dem nächsten Deploy sofort migriert. Features mit festgelegter Release-Reihenfolge (z. B. [Artikeldatum und Cache](ARTIKELDATUM_UND_CACHE.md#release-reihenfolge)) erst mergen bzw. deployen, wenn die Vorbedingungen erfüllt sind.
- `optimize` cacht Config, Routen, Events und Views. `env()` darf deshalb nur in `config/` verwendet werden.
- `queue:restart` lädt laufende Queue-Worker mit dem neuen Code neu; ohne Worker schadet es nicht.
- Livewire- und Filament-Assets veröffentlicht `composer install` über `filament:upgrade` im Hook `post-autoload-dump`.

## Cronjobs (Ploi)

Alle Cronjobs laufen als `bloghelper-ev5vk` und **mit `php8.3`**. Mit `php8.2` bricht jeder Aufruf sofort an Composers Plattform-Prüfung ab („Your Composer dependencies require a PHP version >= 8.3.0“).

| Zeitplan | Befehl |
|----------|--------|
| `* * * * *` | `php8.3 /home/bloghelper-ev5vk/bloghelper.eniky.net/artisan schedule:run` |
| `*/5 * * * *` | `php8.3 /home/bloghelper-ev5vk/bloghelper.eniky.net/artisan dataforseo:check-pending` |
| `0 2 * * *` | `php8.3 /home/bloghelper-ev5vk/bloghelper.eniky.net/artisan locations:update-outdated …` |

`schedule:run` führt die Jobs aus `app/Console/Kernel.php` aus, derzeit den WordPress-Sync `attractions:sync-wordpress --language=both` täglich um 02:00. Die App läuft auf `UTC`, der Sync startet also um 02:00 UTC (03:00 MEZ, 04:00 MESZ). Ausgabe: `storage/logs/wp-sync.log`.

Bis 26.10.2026 fehlte der Cronjob für `schedule:run`, der nächtliche Sync lief bis dahin nie automatisch.

Auch beim Aufruf von `artisan` von Hand auf dem Server immer `php8.3` verwenden.

## Rollen und Berechtigungen

Zugang zum Filament-Panel haben nur Benutzer mit einer Rolle (`User::canAccessPanel`, siehe [Berechtigungsmatrix](BERECHTIGUNGSMATRIX.md)). Ohne Rolle meldet das Login „These credentials do not match our records.“, auch bei korrektem Passwort.

Die Migration legt die Rollentabellen nur leer an. Nach dem ersten Deploy einer neuen Umgebung bzw. wenn sich der Seeder ändert:

```bash
php8.3 artisan db:seed --class=RolePermissionSeeder --force
```

Der Seeder ist wiederholbar: Er legt fehlende Berechtigungen und Rollen an, setzt die Rechte pro Rolle fest und weist `jungbluth@eniky.com` die Rolle `super_admin` zu. Er löscht nichts und legt keine Benutzer an. Weitere Benutzer bekommen ihre Rolle im Admin unter Benutzer.

Auf dem Server fehlte der Seeder-Lauf vom Deploy am 27.04.2026 bis 26.10.2026; in dieser Zeit war kein Login möglich.

## Reisezeit-Klimadaten (Copernicus)

Travelworker holt Klimadaten für die Reisezeit-Orte (Filament: Places Management → Reisezeit-Orte) beim Copernicus Climate Data Store und pusht sie an das Plugin. Planung und Entscheidungen: [Spec Reisezeit](superpowers/specs/2026-12-09-reisezeit-design.md).

**`.env` auf dem Server** (nicht im Repo):

```
CDSAPI_URL=https://cds.climate.copernicus.eu/api
CDSAPI_KEY=<Personal Access Token aus dem CDS-Profil>
```

Der Token gehört zu Patricks CDS-Account; dort ist die Lizenz „CC-BY licence“ akzeptiert (10.12.2026). Ohne Lizenz lehnt das CDS jeden Abruf mit `403` ab, die Meldung steht dann in der Glocke und im Tab „Abrufe“. Nach dem Eintragen `php8.3 artisan optimize` ausführen, sonst bleibt die alte Config im Cache.

**Beim ersten Deploy:** Migrationen laufen automatisch. Den Seeder einmal laufen lassen, er legt die Berechtigungen `view/create/edit/delete places` an (siehe [Rollen und Berechtigungen](#rollen-und-berechtigungen)).

**Hintergrund-Abläufe**, kein zusätzlicher Cronjob nötig, beides läuft über `schedule:run`:

| Zeitplan | Befehl | Zweck |
|----------|--------|-------|
| alle 5 Minuten | `climate:check-pending` | fragt offene Abrufe beim CDS ab, lädt fertige Ergebnisse, bricht Abrufe nach 48 Stunden ab |
| am 10. jedes Monats, 03:00 UTC | `climate:update` | holt für jeden Ort mit Klimadaten die fehlenden Monate und die letzten 3 Monate neu, rechnet und pusht bei Änderung |

Die Jobs (`SubmitEra5Request`, `ProcessEra5Result`, `ComputeClimateNormals`) laufen auf der Queue `default` und bleiben unter 85 Sekunden. Ohne laufenden Queue-Worker bleiben Abrufe auf „Abgeschickt“ stehen und laufen nach 48 Stunden in die Zeitüberschreitung.

**Von Hand** (immer `php8.3`):

```bash
php8.3 artisan climate:check-pending          # offene Abrufe sofort abfragen
php8.3 artisan climate:update {key?}          # Nachhol-Lauf für alle Orte oder einen Ort
php8.3 artisan climate:reimport {key}         # gespeicherte Dateien neu einlesen und rechnen, ohne Download
php8.3 artisan travel:push {key?} --dry-run   # JSON für WordPress ansehen
php8.3 artisan travel:push {key?}             # an WordPress senden
```

**Speicher:** Die ZIP-Dateien liegen unter `storage/app/climate/{key}/{land|sea}/` und werden für `climate:reimport` aufbewahrt. Ein vollständiger Abruf ab 1991 braucht etwa 4 MB je Ort (Land) plus unter 1 MB (Meer), jeder Monatslauf einige hundert KB.

**Release-Reihenfolge:** Nach jeder Berechnung mit Status „OK“ oder „Freigegeben“ pusht Travelworker automatisch an `WORDPRESS_DE_API_URL/places/{key}` und, wenn `WORDPRESS_EN_*` gesetzt ist, an `WORDPRESS_EN_API_URL/places/{key}` (je Sprache mit eigenem Kategorie-Slug; eine nicht konfigurierte Sprache wird übersprungen). Dieser Endpunkt kommt mit dem Reisezeit-Modul des Plugins (Teil B). Bis das Plugin live ist, schlägt jeder Push mit `404` fehl und meldet sich in der Glocke. Daten werden dabei nicht verloren, sie gehen beim nächsten Push mit. Deshalb live erst Klimadaten abrufen, wenn das Plugin-Modul ausgerollt ist.

**Nach dem Plugin-Update** (Attraction Manager, eniky-travel) auf beiden Sites den WP-Rocket-Cache komplett leeren, inklusive verkleinerter CSS/JS-Dateien („Cache leeren“ in der Admin-Leiste je Site). Sonst liefert Rocket noch die alte `reisezeit.css` aus (bei der Abnahme B8 am 14.12.2026 lokal so passiert).

**Lokal** laufen Queue und Scheduler nicht von selbst. Zum Testen in zwei Terminals im Projektordner `php artisan queue:listen` und `php artisan schedule:work` starten; sonst bleibt ein Abruf auf „Abgeschickt“ stehen.

## Nach einem Deploy prüfen

```bash
cd /home/bloghelper-ev5vk/bloghelper.eniky.net
git log -1 --oneline
php8.3 artisan migrate:status | tail -5
php8.3 artisan schedule:list
```

Und einmal unter `/admin/login` anmelden.
