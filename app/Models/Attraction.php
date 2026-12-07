<?php

namespace App\Models;

use App\Enums\FactsTopic;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Attraction extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'city_id', 'name', 'street', 'zip', 'latitude', 'longitude',
        'cid', 'place_id', 'task_id', 'task_post_output', 'task_get_output',
        'location_code', 'language_code', 'business_data', 'last_dataforseo_update',
        'job_status', 'post_attempts', 'get_attempts', 'email', 'website',
        'website_opening_hours', 'website_pricing',
        'description', 'category', 'rating_value', 'rating_votes_count', 'rating_text', 'en_rating_text',
        'opening_hours', 'accessibility', 'main_image_url', 'is_claimed',
        'price_level', 'additional_categories', 'opening_hours_html', 'structured_data',
        'contact_info_html', 'rating_html', 'accessibility_html', 'manual_opening_hours',
        'en_name', 'en_website',
        'en_website_opening_hours', 'en_website_pricing',
        'en_description', 'en_category', 'en_opening_hours', 'en_accessibility',
        'en_main_image_url', 'en_price_level', 'en_additional_categories',
        'en_opening_hours_html', 'en_structured_data', 'en_contact_info_html', 'en_rating_html', 'en_accessibility_html',
        'en_task_id', 'en_task_post_output', 'en_task_get_output', 'en_business_data',
        'en_last_dataforseo_update', 'en_job_status', 'en_post_attempts', 'en_get_attempts',
        'wp_de_last_sync', 'wp_de_id', 'wp_en_last_sync', 'wp_en_id',
        'prices', 'price_currency', 'price_intro', 'en_price_intro', 'price_footer', 'en_price_footer',
        'price_valid_from', 'price_ticket_url', 'prices_html', 'en_prices_html',
        'prices_changed_at', 'en_prices_changed_at',
        'facts_html', 'en_facts_html', 'facts_changed_at', 'en_facts_changed_at',
        'transit_lines', 'en_transit_lines', 'transit_stop', 'en_transit_stop', 'parking', 'en_parking',
        'facts_topics',
    ];

    /**
     * Currencies looked up while formatting prices, keyed by ISO code.
     *
     * @var array<string, Currency|null>
     */
    private array $priceCurrencyFormats = [];

    protected $casts = [
        'task_post_output' => 'array',
        'task_get_output' => 'array',
        'business_data' => 'array',
        'last_dataforseo_update' => 'datetime',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'opening_hours' => 'array',
        'accessibility' => 'array',
        'additional_categories' => 'array',
        'is_claimed' => 'boolean',
        'manual_opening_hours' => 'array',
        'en_opening_hours' => 'array',
        'en_accessibility' => 'array',
        'en_additional_categories' => 'array',
        'en_task_post_output' => 'array',
        'en_task_get_output' => 'array',
        'en_business_data' => 'array',
        'en_last_dataforseo_update' => 'datetime',
        'wp_de_last_sync' => 'datetime',
        'wp_en_last_sync' => 'datetime',
        'contact_info_changed_at' => 'datetime',
        'rating_changed_at' => 'datetime',
        'opening_hours_changed_at' => 'datetime',
        'accessibility_changed_at' => 'datetime',
        'structured_data_changed_at' => 'datetime',
        'en_contact_info_changed_at' => 'datetime',
        'en_rating_changed_at' => 'datetime',
        'en_opening_hours_changed_at' => 'datetime',
        'en_accessibility_changed_at' => 'datetime',
        'en_structured_data_changed_at' => 'datetime',
        'prices' => 'array',
        'price_valid_from' => 'date',
        'prices_changed_at' => 'datetime',
        'en_prices_changed_at' => 'datetime',
        'facts_changed_at' => 'datetime',
        'en_facts_changed_at' => 'datetime',
        'facts_topics' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (Attraction $attraction): void {
            $attraction->assignMissingPriceRowIds();
        });
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'price_currency', 'code');
    }

    public function accessibilityAttributes(): BelongsToMany
    {
        return $this->belongsToMany(AccessibilityAttribute::class, 'attraction_accessibility_attribute');
    }

    /**
     * Map WordPress API fields to the HTML column, its change timestamp column
     * and the generator method for the given language.
     *
     * @return array<string, array{html: string, changed_at: string, generator: string}>
     */
    public static function widgetMap(string $language): array
    {
        $prefix = $language === 'en' ? 'en_' : '';

        return [
            'widget_contact' => ['html' => "{$prefix}contact_info_html", 'changed_at' => "{$prefix}contact_info_changed_at", 'generator' => 'generateContactInfoHtml'],
            'widget_rating' => ['html' => "{$prefix}rating_html", 'changed_at' => "{$prefix}rating_changed_at", 'generator' => 'generateRatingHtml'],
            'widget_opening_hours' => ['html' => "{$prefix}opening_hours_html", 'changed_at' => "{$prefix}opening_hours_changed_at", 'generator' => 'generateOpeningHoursHtml'],
            'widget_prices' => ['html' => "{$prefix}prices_html", 'changed_at' => "{$prefix}prices_changed_at", 'generator' => 'generatePricesHtml'],
            'widget_accessibility' => ['html' => "{$prefix}accessibility_html", 'changed_at' => "{$prefix}accessibility_changed_at", 'generator' => 'generateAccessibilityHtml'],
            'widget_facts' => ['html' => "{$prefix}facts_html", 'changed_at' => "{$prefix}facts_changed_at", 'generator' => 'generateFactsBarHtml'],
            'json_ld' => ['html' => "{$prefix}structured_data", 'changed_at' => "{$prefix}structured_data_changed_at", 'generator' => 'generateStructuredData'],
        ];
    }

    /**
     * Copies the attraction with „Kopie “ before the German and „Copy “ before the
     * English name, including its accessibility features. The copy gets its own
     * WordPress rows, widgets and DataForSEO jobs; Google IDs (`cid`, `place_id`)
     * and fetched Google data are copied and belong to the original place until
     * they are replaced.
     */
    public function duplicate(): self
    {
        $widgetColumns = collect(['de', 'en'])
            ->flatMap(fn (string $language): array => array_values(self::widgetMap($language)))
            ->flatMap(fn (array $definition): array => [$definition['html'], $definition['changed_at']])
            ->all();

        return DB::transaction(function () use ($widgetColumns): self {
            $copy = $this->replicate([
                'wp_de_id', 'wp_en_id', 'wp_de_last_sync', 'wp_en_last_sync',
                'task_id', 'en_task_id', 'job_status', 'en_job_status',
                'post_attempts', 'get_attempts', 'en_post_attempts', 'en_get_attempts',
                ...$widgetColumns,
            ]);
            $copy->name = 'Kopie '.$this->name;
            $copy->en_name = filled($this->en_name) ? 'Copy '.$this->en_name : $this->en_name;
            $copy->save();
            $copy->accessibilityAttributes()->sync($this->accessibilityAttributes()->pluck('accessibility_attributes.id'));

            $copy->setRelations([]);
            $copy->generateWidgets();
            $copy->save();

            return $copy;
        });
    }

    /**
     * Uses the manually entered seasons as opening hours in both languages.
     */
    public function applyManualOpeningHours(): void
    {
        if (! empty($this->manual_opening_hours)) {
            $this->opening_hours = ['seasons' => $this->manual_opening_hours];
            $this->en_opening_hours = ['seasons' => $this->manual_opening_hours];
        }
    }

    public function generateWidgets(): void
    {
        // Ensure relationships are loaded
        $this->loadMissing(['city.country', 'accessibilityAttributes']);

        $this->applyManualOpeningHours();

        // Extract accessibility data from business_data if accessibility columns are empty
        if (empty($this->accessibility) && ! empty($this->business_data)) {
            $attributes = $this->business_data['items'][0]['attributes'] ?? null;
            if ($attributes) {
                $this->accessibility = $attributes;
            }
        }

        if (empty($this->en_accessibility) && ! empty($this->en_business_data)) {
            $enAttributes = $this->en_business_data['items'][0]['attributes'] ?? null;
            if ($enAttributes) {
                $this->en_accessibility = $enAttributes;
            }
        }

        foreach (['de', 'en'] as $language) {
            foreach (self::widgetMap($language) as $definition) {
                $this->assignWidgetHtml(
                    $definition['html'],
                    $definition['changed_at'],
                    (string) $this->{$definition['generator']}($language)
                );
            }
        }
    }

    /**
     * Regenerate all widgets after a structural change without counting it as a
     * content change, so the sync does not date any post.
     */
    public function regenerateWidgetsKeepingChangeDates(): void
    {
        $changeDateColumns = collect(['de', 'en'])
            ->flatMap(fn (string $language): array => array_column(self::widgetMap($language), 'changed_at'))
            ->all();
        $changeDates = $this->only($changeDateColumns);

        $this->generateWidgets();

        $this->forceFill($changeDates);
    }

    /**
     * Regenerate only the JSON-LD in both languages.
     *
     * A changed JSON-LD clears the cache of the affected posts but does not date
     * them, unlike the visible widgets that generateWidgets() would also refresh.
     */
    public function refreshStructuredData(): void
    {
        foreach (['de', 'en'] as $language) {
            $definition = self::widgetMap($language)['json_ld'];

            $this->assignWidgetHtml(
                $definition['html'],
                $definition['changed_at'],
                (string) $this->{$definition['generator']}($language)
            );
        }
    }

    /**
     * Collapse whitespace so purely cosmetic differences are not treated as changes.
     */
    public static function normalizeHtml(string $html): string
    {
        $html = (string) preg_replace('/>\s+</', '><', $html);

        return trim((string) preg_replace('/\s+/', ' ', $html));
    }

    /**
     * Store generated widget HTML and stamp the change time when the content differs.
     */
    private function assignWidgetHtml(string $htmlColumn, string $changedAtColumn, string $html): void
    {
        if (self::normalizeHtml((string) $this->{$htmlColumn}) !== self::normalizeHtml($html)) {
            $this->{$changedAtColumn} = now();
        }

        $this->{$htmlColumn} = $html;
    }

    public function generateContactInfoHtml($language = 'de')
    {
        $isEnglish = $language === 'en';
        $name = $isEnglish ? ($this->en_name ?: $this->name) : $this->name;

        $cityModel = $this->city()->first();
        $city = $cityModel ? ($isEnglish ? $cityModel->name_en : $cityModel->name_de) : null;
        $country = $cityModel && $cityModel->country ? ($isEnglish ? $cityModel->country->name_en : $cityModel->country->name_de) : null;

        $website = $isEnglish ? ($this->en_website ?: $this->website) : $this->website;

        $addressLines = array_filter([
            $this->street,
            trim(($this->zip ?? '').' '.($city ?? '')),
            $country,
        ]);

        $rows = '';

        if ($addressLines !== []) {
            $rows .= $this->renderWidgetRow(
                $isEnglish ? 'Address' : 'Adresse',
                implode('<br>', array_map('e', $addressLines))
            );
        }

        if ($website) {
            $host = preg_replace('/^www\./', '', (string) parse_url($website, PHP_URL_HOST)) ?: $website;
            $rows .= $this->renderWidgetRow(
                'Website',
                '<a class="am-link" href="'.e($website).'" target="_blank" rel="noopener">'.e($host).' ↗</a>'
            );
        }

        if ($this->email) {
            $rows .= $this->renderWidgetRow(
                $isEnglish ? 'Email' : 'E-Mail',
                '<a class="am-link am-break" href="mailto:'.e($this->email).'">'.e($this->email).'</a>'
            );
        }

        $html = $this->renderWidgetHead('contact', $isEnglish ? 'Contact' : 'Kontakt', (string) $name);

        return $html."  <dl class=\"am-rows\">\n{$rows}  </dl>\n</section>";
    }

    public function generateAccessibilityHtml($language = 'de')
    {
        $attributes = $this->accessibilityAttributes;

        if ($attributes->isEmpty()) {
            return null;
        }

        $isEnglish = $language === 'en';

        $html = $this->renderWidgetHead(
            'accessibility',
            $isEnglish ? 'Accessibility' : 'Barrierefreiheit',
            $isEnglish ? 'Easy to access?' : 'Gut zugänglich?'
        );
        $html .= "  <ul class=\"am-checks\">\n";

        foreach ($attributes as $attribute) {
            $label = $isEnglish ? $attribute->name_en : $attribute->name_de;

            $html .= '    <li class="am-check am-ok"><span class="am-mark" aria-hidden="true">✓</span>'
                .'<span class="am-check-label">'.e($label)."</span></li>\n";
        }

        return $html."  </ul>\n</section>";
    }

    public function generateRatingHtml($language = 'de')
    {
        if (! $this->rating_value || ! $this->rating_votes_count) {
            return null;
        }

        $isEnglish = $language === 'en';
        $rating = (float) $this->rating_value;
        $ratingText = $isEnglish ? ($this->en_rating_text ?: $this->rating_text) : $this->rating_text;

        $stars = '';
        for ($i = 1; $i <= 5; $i++) {
            $stars .= $i <= round($rating)
                ? '<span class="am-star am-star-full">★</span>'
                : '<span class="am-star am-star-empty">★</span>';
        }

        $html = $this->renderWidgetHead(
            'rating',
            $isEnglish ? 'Our rating' : 'Unsere Bewertung',
            $isEnglish ? 'Worth a visit?' : 'Lohnt sich der Besuch?'
        );
        $html .= "  <div class=\"am-score\">\n";
        $html .= '    <span class="am-number">'.number_format($rating, 1, $isEnglish ? '.' : ',', '')."</span>\n";
        $html .= "    <div class=\"am-score-details\">\n";
        $html .= "      <span class=\"am-stars\" role=\"img\" aria-label=\"{$rating} / 5\">{$stars}</span>\n";
        $html .= '      <span class="am-out-of">'.($isEnglish ? 'out of 5 points' : 'von 5 Punkten')."</span>\n";
        $html .= "    </div>\n";
        $html .= "  </div>\n";

        if ($ratingText) {
            $html .= '  <p class="am-text">'.e($ratingText)."</p>\n";
        }

        return $html.'</section>';
    }

    public function generateOpeningHoursHtml($language = 'de')
    {
        $openingHours = $language === 'en' ? $this->en_opening_hours : $this->opening_hours;

        if (! $openingHours || empty($openingHours['seasons'])) {
            return null;
        }

        $isEnglish = $language === 'en';

        $dayNames = $isEnglish ? [
            'monday' => 'Monday',
            'tuesday' => 'Tuesday',
            'wednesday' => 'Wednesday',
            'thursday' => 'Thursday',
            'friday' => 'Friday',
            'saturday' => 'Saturday',
            'sunday' => 'Sunday',
        ] : [
            'monday' => 'Montag',
            'tuesday' => 'Dienstag',
            'wednesday' => 'Mittwoch',
            'thursday' => 'Donnerstag',
            'friday' => 'Freitag',
            'saturday' => 'Samstag',
            'sunday' => 'Sonntag',
        ];

        $closedText = $isEnglish ? 'closed' : 'geschlossen';
        $todayText = $isEnglish ? 'Today' : 'Heute';

        $sortedSeasons = $this->sortSeasonsByDate($openingHours['seasons']);
        $activeSeason = $this->getActiveOrNextSeason($sortedSeasons);
        $timezone = $this->resolveTimezone();

        $html = $this->renderWidgetHead(
            'hours',
            $isEnglish ? 'Opening hours' : 'Öffnungszeiten',
            $isEnglish ? 'When is it open?' : 'Wann geöffnet?',
            ' data-today-label="'.e($todayText).'"'.($timezone ? ' data-timezone="'.e($timezone).'"' : '')
        );

        foreach ($sortedSeasons as $season) {
            $isActiveSeason = $activeSeason &&
                ($season['is_year_round'] ?? false) === ($activeSeason['is_year_round'] ?? false) &&
                ($season['start_date'] ?? null) === ($activeSeason['start_date'] ?? null) &&
                ($season['end_date'] ?? null) === ($activeSeason['end_date'] ?? null);

            if ($season['is_year_round'] ?? false) {
                $seasonTitle = $season['name'] ?: ($isEnglish ? 'Year-round' : 'Ganzjährig');
            } else {
                $dateRange = $this->formatDateRange($season['start_date'] ?? null, $season['end_date'] ?? null, $language);
                $seasonTitle = $season['name']
                    ? $season['name'].($dateRange ? ' ('.$dateRange.')' : '')
                    : $dateRange;
            }

            $timetable = $this->transformManualOpeningHoursToTimetable($season['time_slots'] ?? []);

            $html .= '  <details class="am-season"'.($isActiveSeason ? ' open' : '').">\n";
            $html .= '    <summary class="am-season-toggle"><span>'.e($seasonTitle)."</span></summary>\n";
            $html .= "    <div class=\"am-days\">\n";

            foreach ($dayNames as $day => $dayLabel) {
                $time = empty($timetable[$day])
                    ? '<span class="am-time am-closed">'.$closedText.'</span>'
                    : '<span class="am-time">'.e($this->formatOpeningSlots($timetable[$day], $isEnglish)).'</span>';

                $html .= "      <div class=\"am-day\" data-day=\"{$day}\"><span class=\"am-day-name\">{$dayLabel}</span>{$time}</div>\n";
            }

            $html .= "    </div>\n";
            $html .= "  </details>\n";
        }

        return $html.'</section>';
    }

    public function generatePricesHtml($language = 'de'): ?string
    {
        $isEnglish = $language === 'en';

        $sections = [];

        foreach ($this->prices ?? [] as $section) {
            $rows = array_values(array_filter(
                $section['rows'] ?? [],
                fn (mixed $row): bool => is_array($row) && $this->hasUsablePrice($row)
            ));

            if ($rows !== []) {
                $sections[] = ['section' => $section, 'rows' => $rows];
            }
        }

        if ($sections === []) {
            return null;
        }

        $html = $this->renderWidgetHead(
            'prices',
            $isEnglish ? 'Prices' : 'Preise',
            $isEnglish ? 'What does it cost?' : 'Was kostet es?'
        );

        $intro = $isEnglish ? ($this->en_price_intro ?: $this->price_intro) : ($this->price_intro ?: $this->en_price_intro);

        if ($intro) {
            $html .= '  <p class="am-price-intro">'.nl2br(e($intro))."</p>\n";
        }

        foreach ($sections as $index => $entry) {
            $section = $entry['section'];
            $name = $this->priceText($section, 'name', $language) ?? ($isEnglish ? 'Prices' : 'Preise');
            $hasSeasonDates = ! empty($section['start_date']) && ! empty($section['end_date']);
            $dateRange = $this->formatDateRange($section['start_date'] ?? null, $section['end_date'] ?? null, $language);
            $title = $name.($dateRange ? ' ('.$dateRange.')' : '');
            $seasonAttributes = $hasSeasonDates
                ? ' data-season-start="'.e($section['start_date']).'" data-season-end="'.e($section['end_date']).'"'
                : '';

            $html .= '  <details class="am-season"'.($index === 0 ? ' open' : '').$seasonAttributes.">\n";
            $html .= '    <summary class="am-season-toggle"><span>'.e($title)."</span></summary>\n";
            $html .= "    <div class=\"am-price-rows\">\n";

            foreach ($entry['rows'] as $row) {
                $amount = ($row['is_free'] ?? false)
                    ? ($isEnglish ? 'free' : 'gratis')
                    : $this->formatPrice($row['amount'], $language);

                $html .= '      <div class="am-price-row"><span class="am-price-label">'
                    .e($this->priceText($row, 'label', $language))
                    .'</span><span class="am-price-amount">'.e($amount)."</span></div>\n";
            }

            $html .= "    </div>\n";
            $html .= "  </details>\n";
        }

        $footer = $isEnglish ? ($this->en_price_footer ?: $this->price_footer) : ($this->price_footer ?: $this->en_price_footer);

        if ($footer) {
            $html .= '  <p class="am-price-footer">'.nl2br(e($footer))."</p>\n";
        }

        $meta = '';

        if ($this->price_valid_from) {
            $meta .= '<span>'.($isEnglish
                ? 'As of '.$this->price_valid_from->format('M j, Y')
                : 'Stand: '.$this->price_valid_from->format('d.m.Y')).'</span>';
        }

        if ($this->price_ticket_url) {
            $meta .= '<a class="am-link" href="'.e($this->price_ticket_url).'" target="_blank" rel="noopener">'
                .($isEnglish ? 'Online tickets' : 'Online-Tickets').'</a>';
        }

        if ($meta !== '') {
            $html .= '  <div class="am-price-meta">'.$meta."</div>\n";
        }

        return $html.'</section>';
    }

    /**
     * Compact facts widget: the given topic cells (by default address, opening
     * hours, admission and transit) and a link to the website.
     *
     * Every season is rendered; the plugin script shows the one valid today, the
     * block rendered without `am-facts-inactive` is only a date-independent default.
     *
     * @param  list<FactsTopic>|null  $topics
     */
    public function generateFactsHtml(string $language = 'de', ?array $topics = null): ?string
    {
        $isEnglish = $language === 'en';
        $topics ??= [FactsTopic::Address, FactsTopic::OpeningHours, FactsTopic::Admission, FactsTopic::Transit];

        $cells = implode('', array_map(
            fn (FactsTopic $topic): string => $this->renderFactsCell($topic, $language),
            $topics
        ));

        $website = $isEnglish ? ($this->en_website ?: $this->website) : $this->website;

        if ($cells === '' && ! $website) {
            return null;
        }

        $html = "<section class=\"am-widget am-facts\">\n";

        if ($cells !== '') {
            $html .= "  <dl class=\"am-facts-grid\">\n{$cells}  </dl>\n";
        }

        if ($website) {
            $name = $isEnglish ? ($this->en_name ?: $this->name) : $this->name;
            $linkLabel = $isEnglish ? 'Official website →' : 'Offizielle Webseite →';
            $ariaLabel = $isEnglish
                ? "Official website of {$name} (opens in a new tab)"
                : "Offizielle Webseite von {$name} (öffnet in neuem Tab)";

            $html .= '  <div class="am-facts-more"><span>'.($isEnglish ? 'More info' : 'Mehr Infos').'</span>'
                .'<a class="am-link" href="'.e($website).'" target="_blank" rel="noopener" aria-label="'.e($ariaLabel).'">'
                .e($linkLabel)."</a></div>\n";
        }

        return $html.'</section>';
    }

    /**
     * Complete facts bar (`widget_facts`), output by WordPress as it is: below
     * „Kurz gesagt“ in posts and later in the listicle elements.
     *
     * Shows the two or three topics chosen in the „Fakten“ tab in their order.
     * Without at least two different topics, or when one of them has no data in
     * the language, there is no bar.
     *
     * @param  array<int, mixed>|null  $topics  Topics to use instead of the stored ones, e.g. for the admin preview.
     */
    public function generateFactsBarHtml(string $language = 'de', ?array $topics = null): ?string
    {
        $chosenTopics = self::validFactsTopics($topics ?? $this->facts_topics);

        if ($chosenTopics === null) {
            return null;
        }

        foreach ($chosenTopics as $topic) {
            if ($this->renderFactsCell($topic, $language) === '') {
                return null;
            }
        }

        return '<div class="am-facts-bar">'.$this->generateFactsHtml($language, $chosenTopics).'</div>';
    }

    /**
     * Chosen topics without data, per language; empty when nothing is missing
     * or fewer than two different topics are chosen.
     *
     * @param  array<int, mixed>|null  $topics
     * @return list<array{topic: FactsTopic, language: string}>
     */
    public function missingFactsTopics(?array $topics = null): array
    {
        $missing = [];

        foreach (self::validFactsTopics($topics ?? $this->facts_topics) ?? [] as $topic) {
            foreach (['de', 'en'] as $language) {
                if ($this->renderFactsCell($topic, $language) === '') {
                    $missing[] = ['topic' => $topic, 'language' => $language];
                }
            }
        }

        return $missing;
    }

    /**
     * The three most important topics (`FactsTopic::byPriority()`) with data in
     * DE and EN, two if only two have data, otherwise null. Uses the manual
     * opening hours like `generateWidgets()` without changing the attraction.
     *
     * @return list<FactsTopic>|null
     */
    public function suggestedFactsTopics(): ?array
    {
        $candidate = clone $this;
        $candidate->applyManualOpeningHours();

        $topics = [];

        foreach (FactsTopic::byPriority() as $topic) {
            if ($candidate->renderFactsCell($topic, 'de') !== '' && $candidate->renderFactsCell($topic, 'en') !== '') {
                $topics[] = $topic;
            }

            if (count($topics) === 3) {
                break;
            }
        }

        return count($topics) >= 2 ? $topics : null;
    }

    /**
     * Two or three different known topics, or null.
     *
     * @return list<FactsTopic>|null
     */
    public static function validFactsTopics(mixed $topics): ?array
    {
        if (! is_array($topics) || count($topics) < 2 || count($topics) > 3) {
            return null;
        }

        $chosenTopics = [];

        foreach (array_values($topics) as $value) {
            $topic = is_string($value) ? FactsTopic::tryFrom($value) : ($value instanceof FactsTopic ? $value : null);

            if ($topic === null || in_array($topic, $chosenTopics, true)) {
                return null;
            }

            $chosenTopics[] = $topic;
        }

        return $chosenTopics;
    }

    private function renderFactsCell(FactsTopic $topic, string $language): string
    {
        return match ($topic) {
            FactsTopic::Address => $this->renderFactsAddressCell($language),
            FactsTopic::OpeningHours => $this->renderFactsHoursCell($language),
            FactsTopic::Admission => $this->renderFactsPriceCell($language),
            FactsTopic::Transit => $this->renderFactsTransitCell($language),
            FactsTopic::Contact => $this->renderFactsContactCell($language),
            FactsTopic::Rating => $this->renderFactsRatingCell($language),
            FactsTopic::Accessibility => $this->renderFactsAccessibilityCell($language),
        };
    }

    private function renderFactsAddressCell(string $language): string
    {
        $isEnglish = $language === 'en';

        $cityModel = $this->city()->first();
        $city = $cityModel ? ($isEnglish ? $cityModel->name_en : $cityModel->name_de) : null;
        $zipAndCity = trim(($this->zip ?? '').' '.($city ?? ''));
        $address = implode(', ', array_filter([$this->street, $zipAndCity]));

        if (! $this->street && ! $this->zip) {
            return '';
        }

        $destination = $this->latitude !== null && $this->longitude !== null
            ? "{$this->latitude},{$this->longitude}"
            : $address;

        $query = ['api' => 1, 'destination' => $destination];

        if ($this->place_id) {
            $query['destination_place_id'] = $this->place_id;
        }

        $routeUrl = 'https://www.google.com/maps/dir/?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return '    <div class="am-facts-cell am-facts-address"><dt>'.($isEnglish ? 'Address' : 'Adresse').'</dt>'
            .'<dd>'.e($address).'</dd>'
            .'<dd class="am-facts-route"><a class="am-link" href="'.e($routeUrl).'" target="_blank" rel="noopener">'
            .($isEnglish ? 'Plan route →' : 'Route planen →')."</a></dd></div>\n";
    }

    private function renderFactsHoursCell(string $language): string
    {
        $isEnglish = $language === 'en';
        $openingHours = $isEnglish ? $this->en_opening_hours : $this->opening_hours;

        if (! $openingHours || empty($openingHours['seasons'])) {
            return '';
        }

        $seasons = $this->sortSeasonsByDate($openingHours['seasons']);
        $defaultIndex = $this->defaultVisibleSeasonIndex($seasons);
        $blocks = '';

        foreach ($seasons as $index => $season) {
            $isDated = ! ($season['is_year_round'] ?? false) && ! empty($season['start_date']) && ! empty($season['end_date']);
            $pairs = [];

            foreach ($this->compactDayLines(
                $this->transformManualOpeningHoursToTimetable($season['time_slots'] ?? []),
                $isEnglish
            ) as [$days, $time]) {
                $pairs[] = '<span class="am-facts-day">'.e($days).'</span> <span class="am-facts-time">'.e($time).'</span>';
            }

            $content = '<span class="am-facts-schedule">'.implode(' ', $pairs).'</span>';

            if ($isDated) {
                $dateRange = $this->formatDateRange($season['start_date'], $season['end_date'], $language);
                $title = ! empty($season['name'])
                    ? $season['name'].($dateRange ? ' ('.$dateRange.')' : '')
                    : $dateRange;

                if ($title !== '') {
                    $content = '<span class="am-facts-season-title">'.e($title).'</span> '.$content;
                }
            }

            $blocks .= $this->renderFactsSeasonBlock(
                $content,
                $index !== $defaultIndex,
                $isDated ? $season['start_date'] : null,
                $isDated ? $season['end_date'] : null
            );
        }

        return '    <div class="am-facts-cell am-facts-hours"><dt>'.($isEnglish ? 'Opening hours' : 'Öffnungszeiten').'</dt>'
            .$blocks."</div>\n";
    }

    private function renderFactsPriceCell(string $language): string
    {
        $isEnglish = $language === 'en';
        $blocks = '';

        foreach ($this->prices ?? [] as $section) {
            $row = collect($section['rows'] ?? [])
                ->first(fn (mixed $candidate): bool => is_array($candidate) && $this->hasUsablePrice($candidate));

            if ($row === null) {
                continue;
            }

            $amount = ($row['is_free'] ?? false)
                ? ($isEnglish ? 'free' : 'gratis')
                : $this->formatPrice($row['amount'], $language);
            $label = $this->priceText($row, 'label', $language);
            $hasSeasonDates = ! empty($section['start_date']) && ! empty($section['end_date']);

            $blocks .= $this->renderFactsSeasonBlock(
                '<strong>'.e($amount).'</strong>'.($label !== null ? ' '.e($label) : ''),
                $blocks !== '',
                $hasSeasonDates ? $section['start_date'] : null,
                $hasSeasonDates ? $section['end_date'] : null
            );
        }

        if ($blocks === '') {
            return '';
        }

        $footer = $isEnglish ? ($this->en_price_footer ?: $this->price_footer) : ($this->price_footer ?: $this->en_price_footer);

        if ($footer) {
            $blocks .= '<dd class="am-facts-note">'.nl2br(e($footer)).'</dd>';
        }

        return '    <div class="am-facts-cell am-facts-price"><dt class="am-facts-price-label">'
            .($isEnglish ? 'Admission' : 'Eintritt').'</dt>'.$blocks."</div>\n";
    }

    private function renderFactsTransitCell(string $language): string
    {
        $isEnglish = $language === 'en';
        $prefix = $isEnglish ? 'en_' : '';
        $lines = $this->{$prefix.'transit_lines'};
        $stop = $this->{$prefix.'transit_stop'};
        $parking = $this->{$prefix.'parking'};

        if (blank($lines) && blank($stop) && blank($parking)) {
            return '';
        }

        $content = filled($lines) ? '<dd>'.nl2br(e($lines)).'</dd>' : '';

        if (filled($stop)) {
            $content .= '<dd class="am-facts-note">'.($isEnglish ? 'Stop ' : 'Haltestelle ').nl2br(e($stop)).'</dd>';
        }

        if (filled($parking)) {
            $content .= '<dd class="am-facts-note">'.($isEnglish ? 'Parking: ' : 'Parken: ').nl2br(e($parking)).'</dd>';
        }

        return '    <div class="am-facts-cell am-facts-transit"><dt>'.($isEnglish ? 'Getting there' : 'Anfahrt').'</dt>'
            .$content."</div>\n";
    }

    private function renderFactsContactCell(string $language): string
    {
        $isEnglish = $language === 'en';
        $website = $isEnglish ? ($this->en_website ?: $this->website) : $this->website;
        $content = '';

        if ($website) {
            $host = preg_replace('/^www\./', '', (string) parse_url($website, PHP_URL_HOST)) ?: $website;
            $content .= '<dd><a class="am-link" href="'.e($website).'" target="_blank" rel="noopener">'.e($host).' ↗</a></dd>';
        }

        if ($this->email) {
            $content .= '<dd><a class="am-link am-break" href="mailto:'.e($this->email).'">'.e($this->email).'</a></dd>';
        }

        if ($content === '') {
            return '';
        }

        return '    <div class="am-facts-cell am-facts-contact"><dt>'.($isEnglish ? 'Contact' : 'Kontakt').'</dt>'
            .$content."</div>\n";
    }

    private function renderFactsRatingCell(string $language): string
    {
        if (! $this->rating_value || ! $this->rating_votes_count) {
            return '';
        }

        $isEnglish = $language === 'en';
        $rating = (float) $this->rating_value;
        $stars = '';

        for ($i = 1; $i <= 5; $i++) {
            $stars .= '<span class="am-star am-star-'.($i <= round($rating) ? 'full' : 'empty').'">★</span>';
        }

        return '    <div class="am-facts-cell am-facts-rating"><dt>'.($isEnglish ? 'Rating' : 'Bewertung').'</dt>'
            .'<dd><strong>'.number_format($rating, 1, $isEnglish ? '.' : ',', '').'</strong>'
            .($isEnglish ? ' of 5 ' : ' von 5 ')
            .'<span class="am-facts-stars" role="img" aria-label="'.$rating.' / 5">'.$stars."</span></dd></div>\n";
    }

    /**
     * Up to three features; the rest is shown as a count.
     */
    private function renderFactsAccessibilityCell(string $language): string
    {
        $attributes = $this->accessibilityAttributes;

        if ($attributes->isEmpty()) {
            return '';
        }

        $isEnglish = $language === 'en';
        $content = '';

        foreach ($attributes->take(3) as $attribute) {
            $content .= '<dd class="am-facts-check"><span class="am-mark" aria-hidden="true">✓</span> '
                .e($isEnglish ? $attribute->name_en : $attribute->name_de).'</dd>';
        }

        $remaining = $attributes->count() - 3;

        if ($remaining > 0) {
            $content .= '<dd class="am-facts-note">+ '.$remaining.($isEnglish ? ' more' : ' weitere').'</dd>';
        }

        return '    <div class="am-facts-cell am-facts-accessibility"><dt>'.($isEnglish ? 'Accessibility' : 'Barrierefreiheit').'</dt>'
            .$content."</div>\n";
    }

    /**
     * One selectable season block; the plugin script toggles `am-facts-inactive` by date.
     */
    private function renderFactsSeasonBlock(string $contentHtml, bool $isInactive, ?string $start, ?string $end): string
    {
        $class = 'am-facts-season'.($isInactive ? ' am-facts-inactive' : '');
        $dates = $start !== null && $end !== null
            ? ' data-season-start="'.e($start).'" data-season-end="'.e($end).'"'
            : '';

        return "<dd class=\"{$class}\"{$dates}>{$contentHtml}</dd>";
    }

    /**
     * Index of the season block rendered without `am-facts-inactive`: the first year-round
     * (undated) block, else the first block. Deliberately independent of the current date,
     * so regenerating the widget in another season does not change the stored HTML.
     *
     * @param  list<array<string, mixed>>  $seasons
     */
    private function defaultVisibleSeasonIndex(array $seasons): int
    {
        foreach ($seasons as $index => $season) {
            if (($season['is_year_round'] ?? false) || empty($season['start_date']) || empty($season['end_date'])) {
                return $index;
            }
        }

        return array_key_first($seasons) ?? 0;
    }

    /**
     * Groups days with equal opening times as pairs of days and times,
     * e.g. [["Mo", "geschlossen"], ["Di–Do", "9–17 Uhr"]].
     *
     * @param  array<string, array<int, array<string, mixed>>>  $timetable
     * @return list<array{0: string, 1: string}>
     */
    private function compactDayLines(array $timetable, bool $isEnglish): array
    {
        $dayLabels = $isEnglish
            ? ['monday' => 'Mon', 'tuesday' => 'Tue', 'wednesday' => 'Wed', 'thursday' => 'Thu', 'friday' => 'Fri', 'saturday' => 'Sat', 'sunday' => 'Sun']
            : ['monday' => 'Mo', 'tuesday' => 'Di', 'wednesday' => 'Mi', 'thursday' => 'Do', 'friday' => 'Fr', 'saturday' => 'Sa', 'sunday' => 'So'];
        $closedText = $isEnglish ? 'closed' : 'geschlossen';

        $valuesByDay = [];

        foreach (array_keys($dayLabels) as $day) {
            $valuesByDay[$day] = empty($timetable[$day])
                ? $closedText
                : $this->formatOpeningSlots($timetable[$day], $isEnglish);
        }

        $distinctValues = array_unique($valuesByDay);

        if (count($distinctValues) === 1 && reset($distinctValues) !== $closedText) {
            return [[$isEnglish ? 'Daily' : 'Täglich', reset($distinctValues)]];
        }

        $dayIndexesByValue = [];

        foreach (array_values($valuesByDay) as $dayIndex => $value) {
            $dayIndexesByValue[$value][] = $dayIndex;
        }

        $labels = array_values($dayLabels);
        $lines = [];

        foreach ($dayIndexesByValue as $value => $dayIndexes) {
            $runs = [];
            $runStart = $previous = null;

            foreach ($dayIndexes as $dayIndex) {
                if ($previous !== null && $dayIndex === $previous + 1) {
                    $previous = $dayIndex;

                    continue;
                }

                if ($runStart !== null) {
                    $runs[] = $runStart === $previous ? $labels[$runStart] : $labels[$runStart].'–'.$labels[$previous];
                }

                $runStart = $previous = $dayIndex;
            }

            $runs[] = $runStart === $previous ? $labels[$runStart] : $labels[$runStart].'–'.$labels[$previous];
            $lines[] = [implode(', ', $runs), (string) $value];
        }

        return $lines;
    }

    /**
     * Whether a price row shows something: the free marker or a numeric amount.
     *
     * @param  array<string, mixed>  $row
     */
    private function hasUsablePrice(array $row): bool
    {
        return ($row['is_free'] ?? false) || is_numeric($row['amount'] ?? null);
    }

    /**
     * Formats an amount in the currency of the attraction, e.g. "3,70 €" / "€3.70" or "250 CZK" / "CZK 250".
     */
    private function formatPrice(mixed $amount, string $language): string
    {
        $isEnglish = $language === 'en';
        $currency = $this->price_currency ?: 'EUR';
        $currencyFormat = $this->priceCurrencyFormat($currency);
        $decimals = $currencyFormat?->decimals ?? 2;
        $number = number_format((float) $amount, $decimals, $isEnglish ? '.' : ',', $isEnglish ? ',' : '.');
        $symbol = $currencyFormat?->symbol ?: null;

        if ($symbol !== null) {
            return $isEnglish ? $symbol.$number : $number.' '.$symbol;
        }

        return $isEnglish ? "{$currency} {$number}" : "{$number} {$currency}";
    }

    /**
     * Symbol and decimals of the given currency, loaded once per attraction and currency.
     */
    private function priceCurrencyFormat(string $code): ?Currency
    {
        if (! array_key_exists($code, $this->priceCurrencyFormats)) {
            $this->priceCurrencyFormats[$code] = Currency::query()->where('code', $code)->first();
        }

        return $this->priceCurrencyFormats[$code];
    }

    /**
     * Text of a price section or row in the given language, falling back to the other language.
     *
     * @param  array<string, mixed>  $item
     */
    private function priceText(array $item, string $key, string $language): ?string
    {
        $other = $language === 'en' ? 'de' : 'en';

        foreach ([$language, $other] as $candidate) {
            $text = trim((string) ($item["{$key}_{$candidate}"] ?? ''));

            if ($text !== '') {
                return $text;
            }
        }

        return null;
    }

    /**
     * Gives every price row without an id a UUID and leaves the others as they are.
     */
    private function assignMissingPriceRowIds(): void
    {
        if (! is_array($this->prices)) {
            return;
        }

        $prices = $this->prices;
        $hasAddedId = false;

        foreach ($prices as $sectionIndex => $section) {
            foreach ($section['rows'] ?? [] as $rowIndex => $row) {
                if (is_array($row) && empty($row['id'])) {
                    $prices[$sectionIndex]['rows'][$rowIndex]['id'] = (string) Str::uuid();
                    $hasAddedId = true;
                }
            }
        }

        if ($hasAddedId) {
            $this->prices = $prices;
        }
    }

    /**
     * Opens a widget card with its mono label and heading.
     */
    private function renderWidgetHead(string $type, string $label, string $title, string $attributes = ''): string
    {
        return "<section class=\"am-widget am-{$type}\"{$attributes}>\n"
            .'  <div class="am-label">'.e($label)."</div>\n"
            .'  <h3 class="am-title">'.e($title)."</h3>\n";
    }

    private function renderWidgetRow(string $label, string $valueHtml): string
    {
        return '    <div class="am-row"><dt>'.e($label).'</dt><dd>'.$valueHtml."</dd></div>\n";
    }

    /**
     * Formats the slots of one day, e.g. "9:30–12, 14–18 Uhr" or "9:30 am–12 pm, 2–6 pm".
     *
     * @param  array<int, array{open: array{hour: int, minute: int}, close: array{hour: int, minute: int}}>  $slots
     */
    private function formatOpeningSlots(array $slots, bool $isEnglish): string
    {
        $ranges = array_map(function (array $slot) use ($isEnglish): string {
            if ($isEnglish) {
                return $this->formatTime12Hour($slot['open']['hour'], $slot['open']['minute'])
                    .'–'.$this->formatTime12Hour($slot['close']['hour'], $slot['close']['minute']);
            }

            return $this->formatTime24Hour($slot['open']['hour'], $slot['open']['minute'])
                .'–'.$this->formatTime24Hour($slot['close']['hour'], $slot['close']['minute']);
        }, $slots);

        return implode(', ', $ranges).($isEnglish ? '' : ' Uhr');
    }

    private function formatTime24Hour(int $hour, int $minute): string
    {
        return $minute === 0 ? (string) $hour : sprintf('%d:%02d', $hour, $minute);
    }

    /**
     * IANA timezone of the attraction, only when its country has exactly one.
     */
    private function resolveTimezone(): ?string
    {
        $code = $this->city()->first()?->country?->code;

        if (! $code) {
            return null;
        }

        $zones = \DateTimeZone::listIdentifiers(\DateTimeZone::PER_COUNTRY, strtoupper($code));

        return count($zones) === 1 ? $zones[0] : null;
    }

    public function generateStructuredData($language = 'de')
    {
        $name = $language === 'en' ? ($this->en_name ?: $this->name) : $this->name;
        $street = $this->street;
        $zip = $this->zip;

        // Load city relationship if not loaded
        if (! $this->relationLoaded('city')) {
            $this->load('city.country');
        }

        $cityModel = $this->city()->first();
        $city = $cityModel ? ($language === 'en' ? $cityModel->name_en : $cityModel->name_de) : null;
        $country = $cityModel && $cityModel->country ? ($language === 'en' ? $cityModel->country->name_en : $cityModel->country->name_de) : null;

        $email = $this->email;
        $website = $language === 'en' ? ($this->en_website ?: $this->website) : $this->website;
        $description = $language === 'en' ? ($this->en_description ?: $this->description) : $this->description;
        $category = $language === 'en' ? ($this->en_category ?: $this->category) : $this->category;
        $openingHours = $language === 'en' ? $this->en_opening_hours : $this->opening_hours;
        $imageUrl = $language === 'en' ? ($this->en_main_image_url ?: $this->main_image_url) : $this->main_image_url;
        $priceLevel = $language === 'en' ? ($this->en_price_level ?: $this->price_level) : $this->price_level;

        $structuredData = [
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $name,
        ];

        if ($street || $city || $country || $zip) {
            $structuredData['address'] = [
                '@type' => 'PostalAddress',
            ];
            if ($street) {
                $structuredData['address']['streetAddress'] = $street;
            }
            if ($city) {
                $structuredData['address']['addressLocality'] = $city;
            }
            if ($country) {
                $structuredData['address']['addressCountry'] = $country;
            }
            if ($zip) {
                $structuredData['address']['postalCode'] = $zip;
            }
        }

        if ($email) {
            $structuredData['email'] = $email;
        }

        if ($website) {
            $structuredData['url'] = $website;
        }

        if ($this->rating_value && $this->rating_votes_count) {
            $structuredData['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => (float) $this->rating_value,
                'reviewCount' => (int) $this->rating_votes_count,
                'bestRating' => 5,
            ];
        }

        if ($priceLevel) {
            $structuredData['priceRange'] = $priceLevel;
        }

        if ($openingHours && isset($openingHours['seasons'])) {
            $structuredData['openingHoursSpecification'] = $this->generateOpeningHoursSpecification($openingHours);
        } elseif ($openingHours && isset($openingHours['work_hours']['timetable'])) {
            $structuredData['openingHoursSpecification'] = $this->generateOpeningHoursSpecification($openingHours['work_hours']['timetable']);
        }

        $jsonString = json_encode($structuredData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);

        return "<script type=\"application/ld+json\">\n{$jsonString}\n</script>";
    }

    private function generateOpeningHoursSpecification($openingHours)
    {
        $dayMapping = [
            'monday' => 'Monday',
            'tuesday' => 'Tuesday',
            'wednesday' => 'Wednesday',
            'thursday' => 'Thursday',
            'friday' => 'Friday',
            'saturday' => 'Saturday',
            'sunday' => 'Sunday',
        ];

        $specifications = [];

        // Check if we have the new seasons structure
        if (isset($openingHours['seasons'])) {
            $seasons = $openingHours['seasons'];

            foreach ($seasons as $season) {
                $timeSlots = $season['time_slots'] ?? [];
                $timetable = $this->transformManualOpeningHoursToTimetable($timeSlots);

                $groupedDays = [];

                // Collect all time slots for each day
                foreach ($timetable as $day => $timeSlots) {
                    if (! empty($timeSlots)) {
                        foreach ($timeSlots as $slot) {
                            $timeKey = sprintf('%02d:%02d-%02d:%02d',
                                $slot['open']['hour'],
                                $slot['open']['minute'],
                                $slot['close']['hour'],
                                $slot['close']['minute']
                            );
                            $groupedDays[$timeKey][] = $dayMapping[$day];
                        }
                    }
                }

                // Create specifications from grouped days
                foreach ($groupedDays as $timeRange => $days) {
                    [$openTime, $closeTime] = explode('-', $timeRange);

                    $spec = [
                        '@type' => 'OpeningHoursSpecification',
                        'dayOfWeek' => count($days) === 1 ? $days[0] : $days,
                        'opens' => $openTime,
                        'closes' => $closeTime,
                    ];

                    // Add validFrom and validThrough for seasonal hours
                    if (! ($season['is_year_round'] ?? false)) {
                        $seasonDates = $this->resolveSeasonOccurrence($season['start_date'] ?? null, $season['end_date'] ?? null);

                        if ($seasonDates !== null) {
                            $spec['validFrom'] = $seasonDates['from'];
                            $spec['validThrough'] = $seasonDates['through'];
                        }
                    }

                    $specifications[] = $spec;
                }
            }
        } else {
            // Legacy support for old timetable structure
            $timetable = $openingHours['work_hours']['timetable'] ?? [];
            $groupedDays = [];

            // Collect all time slots for each day
            foreach ($timetable as $day => $timeSlots) {
                if (! empty($timeSlots)) {
                    foreach ($timeSlots as $slot) {
                        $timeKey = sprintf('%02d:%02d-%02d:%02d',
                            $slot['open']['hour'],
                            $slot['open']['minute'],
                            $slot['close']['hour'],
                            $slot['close']['minute']
                        );
                        $groupedDays[$timeKey][] = $dayMapping[$day];
                    }
                }
            }

            // Create specifications from grouped days
            foreach ($groupedDays as $timeRange => $days) {
                [$openTime, $closeTime] = explode('-', $timeRange);

                $specifications[] = [
                    '@type' => 'OpeningHoursSpecification',
                    'dayOfWeek' => count($days) === 1 ? $days[0] : $days,
                    'opens' => $openTime,
                    'closes' => $closeTime,
                ];
            }
        }

        return $specifications;
    }

    /**
     * Resolve a recurring season to the dates of its running or next occurrence.
     *
     * Schema.org and Google expect full dates, so the year-less season has to be
     * pinned to a year. Returns null unless both dates are usable.
     *
     * @return array{from: string, through: string}|null
     */
    private function resolveSeasonOccurrence(?string $startDate, ?string $endDate): ?array
    {
        if (! $this->isValidSeasonDate($startDate) || ! $this->isValidSeasonDate($endDate)) {
            return null;
        }

        $today = now()->startOfDay();
        $spansNewYear = $startDate > $endDate;

        foreach ([$today->year - 1, $today->year, $today->year + 1] as $startYear) {
            $through = $this->seasonDateInYear($endDate, $spansNewYear ? $startYear + 1 : $startYear);

            if ($through->greaterThanOrEqualTo($today)) {
                return [
                    'from' => $this->seasonDateInYear($startDate, $startYear)->toDateString(),
                    'through' => $through->toDateString(),
                ];
            }
        }

        return null;
    }

    private function isValidSeasonDate(?string $date): bool
    {
        if ($date === null || preg_match('/^(\d{2})-(\d{2})$/', $date, $parts) !== 1) {
            return false;
        }

        return checkdate((int) $parts[1], (int) $parts[2], 2024);
    }

    /**
     * Pin a month-day string to a year, moving a leap day to Feb 28 in common years.
     */
    private function seasonDateInYear(string $date, int $year): Carbon
    {
        [$month, $day] = array_map('intval', explode('-', $date));
        $firstOfMonth = Carbon::create($year, $month, 1);

        return $firstOfMonth->day(min($day, $firstOfMonth->daysInMonth));
    }

    private function formatTime12Hour($hour, $minute)
    {
        $ampm = $hour >= 12 ? 'PM' : 'AM';
        $displayHour = $hour == 0 ? 12 : ($hour > 12 ? $hour - 12 : $hour);

        return sprintf('%d:%02d %s', $displayHour, $minute, $ampm);
    }

    private function transformManualOpeningHoursToTimetable(array $manualHours): array
    {
        $timetable = [
            'monday' => [],
            'tuesday' => [],
            'wednesday' => [],
            'thursday' => [],
            'friday' => [],
            'saturday' => [],
            'sunday' => [],
        ];

        foreach ($manualHours as $slot) {
            if (empty($slot['days']) || empty($slot['open_time']) || empty($slot['close_time'])) {
                continue;
            }

            // Parse open time
            $openParts = explode(':', $slot['open_time']);
            $openHour = (int) $openParts[0];
            $openMinute = (int) ($openParts[1] ?? 0);

            // Parse close time
            $closeParts = explode(':', $slot['close_time']);
            $closeHour = (int) $closeParts[0];
            $closeMinute = (int) ($closeParts[1] ?? 0);

            // Add this time slot to each selected day
            foreach ($slot['days'] as $day) {
                $timetable[$day][] = [
                    'open' => [
                        'hour' => $openHour,
                        'minute' => $openMinute,
                    ],
                    'close' => [
                        'hour' => $closeHour,
                        'minute' => $closeMinute,
                    ],
                ];
            }
        }

        // Sort each day's time slots by opening time
        foreach ($timetable as $day => $slots) {
            if (! empty($slots)) {
                usort($timetable[$day], function ($a, $b) {
                    // Compare hours first
                    if ($a['open']['hour'] !== $b['open']['hour']) {
                        return $a['open']['hour'] - $b['open']['hour'];
                    }

                    // If hours are equal, compare minutes
                    return $a['open']['minute'] - $b['open']['minute'];
                });
            }
        }

        return $timetable;
    }

    /**
     * Get the current active season based on today's date
     */
    private function getCurrentSeason(?array $seasons = null): ?array
    {
        if ($seasons === null) {
            $seasons = $this->manual_opening_hours ?? [];
        }

        if (empty($seasons)) {
            return null;
        }

        $today = now();
        $todayMd = $today->format('m-d');

        foreach ($seasons as $season) {
            // Year-round seasons are always active
            if ($season['is_year_round'] ?? false) {
                return $season;
            }

            // Check if today falls within the season's date range
            if (! empty($season['start_date']) && ! empty($season['end_date'])) {
                if ($this->isDateInRange($todayMd, $season['start_date'], $season['end_date'])) {
                    return $season;
                }
            }
        }

        // If no season matches, return year-round season if exists, otherwise first season
        foreach ($seasons as $season) {
            if ($season['is_year_round'] ?? false) {
                return $season;
            }
        }

        return $seasons[0] ?? null;
    }

    /**
     * Get the season to display (current or next upcoming)
     */
    private function getActiveOrNextSeason(?array $seasons = null): ?array
    {
        if ($seasons === null) {
            $seasons = $this->manual_opening_hours ?? [];
        }

        if (empty($seasons)) {
            return null;
        }

        // First, check if there's a current active season
        $currentSeason = $this->getCurrentSeason($seasons);

        // If there's a year-round season or currently active season, return it
        foreach ($seasons as $season) {
            if ($season['is_year_round'] ?? false) {
                return $season;
            }
        }

        if ($currentSeason !== null && ! ($currentSeason['is_year_round'] ?? false)) {
            // Check if it's actually in range
            $today = now();
            $todayMd = $today->format('m-d');
            if (! empty($currentSeason['start_date']) && ! empty($currentSeason['end_date'])) {
                if ($this->isDateInRange($todayMd, $currentSeason['start_date'], $currentSeason['end_date'])) {
                    return $currentSeason;
                }
            }
        }

        // No current season, find the next upcoming one
        $today = now();
        $todayMd = $today->format('m-d');

        $nextSeason = null;
        $minDaysUntilStart = PHP_INT_MAX;

        foreach ($seasons as $season) {
            if ($season['is_year_round'] ?? false) {
                continue; // Already checked above
            }

            if (empty($season['start_date'])) {
                continue;
            }

            $daysUntilStart = $this->calculateDaysUntilDate($todayMd, $season['start_date']);

            if ($daysUntilStart > 0 && $daysUntilStart < $minDaysUntilStart) {
                $minDaysUntilStart = $daysUntilStart;
                $nextSeason = $season;
            }
        }

        // If we found a next season, return it
        if ($nextSeason !== null) {
            return $nextSeason;
        }

        // Otherwise, return the first season
        return $seasons[0] ?? null;
    }

    /**
     * Calculate days until a target date (handles year wrap-around)
     */
    private function calculateDaysUntilDate(string $fromDate, string $toDate): int
    {
        try {
            $currentYear = now()->year;

            // Parse dates with current year
            $from = Carbon::createFromFormat('m-d', $fromDate)->year($currentYear);
            $to = Carbon::createFromFormat('m-d', $toDate)->year($currentYear);

            $diff = $from->diffInDays($to, false);

            // If the target date is in the past this year, check next year
            if ($diff < 0) {
                $to->addYear();
                $diff = $from->diffInDays($to, false);
            }

            return $diff;
        } catch (\Exception $e) {
            return PHP_INT_MAX;
        }
    }

    /**
     * Check if a date (MM-DD format) falls within a date range
     * Handles ranges that span year boundary (e.g., 12-15 to 01-31)
     */
    private function isDateInRange(string $date, string $startDate, string $endDate): bool
    {
        // Handle leap year dates (02-29)
        if ($date === '02-29' && ! now()->isLeapYear()) {
            return false;
        }

        if ($startDate <= $endDate) {
            // Range within same year (e.g., 03-01 to 10-31)
            return $date >= $startDate && $date <= $endDate;
        } else {
            // Range spans year boundary (e.g., 12-01 to 02-28)
            return $date >= $startDate || $date <= $endDate;
        }
    }

    /**
     * Sort seasons by start date
     */
    private function sortSeasonsByDate(array $seasons): array
    {
        usort($seasons, function ($a, $b) {
            // Year-round seasons come first
            if ($a['is_year_round'] ?? false) {
                return -1;
            }
            if ($b['is_year_round'] ?? false) {
                return 1;
            }

            // Sort by start date
            $startA = $a['start_date'] ?? '01-01';
            $startB = $b['start_date'] ?? '01-01';

            return strcmp($startA, $startB);
        });

        return $seasons;
    }

    /**
     * Format date range for display
     */
    private function formatDateRange(?string $startDate, ?string $endDate, string $language = 'de'): string
    {
        if (empty($startDate) || empty($endDate)) {
            return '';
        }

        try {
            // Parse dates (using a leap year as dummy year, so that 02-29 stays valid)
            $start = Carbon::createFromFormat('Y-m-d', '2024-'.$startDate);
            $end = Carbon::createFromFormat('Y-m-d', '2024-'.$endDate);

            if ($language === 'en') {
                return $start->format('M j').' - '.$end->format('M j');
            } else {
                return $start->format('d.m.').' - '.$end->format('d.m.');
            }
        } catch (\Exception $e) {
            return $startDate.' - '.$endDate;
        }
    }
}
