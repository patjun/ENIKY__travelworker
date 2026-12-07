<?php

namespace App\Console\Commands;

use App\Enums\FactsTopic;
use App\Models\Attraction;
use Illuminate\Console\Command;

class PrefillFactsTopics extends Command
{
    /**
     * @var string
     */
    protected $signature = 'attractions:prefill-facts-topics {--dry-run : Only list the topics, save nothing}';

    /**
     * @var string
     */
    protected $description = 'One-time: choose the facts bar topics for attractions without a choice, by priority (admission, opening hours, address, transit, rating, accessibility, contact)';

    public function handle(): int
    {
        $isDryRun = (bool) $this->option('dry-run');
        $rows = [];
        $withoutEnoughData = 0;

        Attraction::query()
            ->whereNull('facts_topics')
            ->with(['city.country', 'accessibilityAttributes'])
            ->orderBy('id')
            ->each(function (Attraction $attraction) use ($isDryRun, &$rows, &$withoutEnoughData): void {
                $topics = $attraction->suggestedFactsTopics();

                if ($topics === null) {
                    $withoutEnoughData++;

                    return;
                }

                $rows[] = [
                    $attraction->id,
                    $attraction->name,
                    implode(', ', array_map(fn (FactsTopic $topic): string => $topic->label(), $topics)),
                ];

                if (! $isDryRun) {
                    $attraction->facts_topics = array_map(fn (FactsTopic $topic): string => $topic->value, $topics);
                    $attraction->saveQuietly();
                }
            });

        $this->table(['ID', 'Name', 'Themen'], $rows);
        $this->info(sprintf(
            '%s: %d mit Themen, %d ohne genug Daten (weniger als zwei Themen in DE und EN).',
            $isDryRun ? 'Probelauf, nichts gespeichert' : 'Gespeichert',
            count($rows),
            $withoutEnoughData
        ));

        if (! $isDryRun && $rows !== []) {
            $this->line('Danach im Admin „Renew all widgets“ ausführen, damit die Leisten erzeugt und gesendet werden.');
        }

        return self::SUCCESS;
    }
}
