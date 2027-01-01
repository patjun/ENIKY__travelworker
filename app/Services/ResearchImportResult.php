<?php

namespace App\Services;

/**
 * What a research import (part A) changed at a place, for the notification to the editor.
 */
class ResearchImportResult
{
    public int $valuesSet = 0;

    public int $valuesSkipped = 0;

    /**
     * @var list<string> e.g. "24.04.2027: Ostern auf Korfu"
     */
    public array $eventsCreated = [];

    public int $eventsSkipped = 0;

    /**
     * @var list<string> Values, months and events that were not taken over, with the reason.
     */
    public array $problems = [];

    public function summary(): string
    {
        $lines = [
            sprintf('Bewertungen: %d gesetzt, %d übersprungen (schon vorhanden).', $this->valuesSet, $this->valuesSkipped),
            sprintf(
                'Events: %d neu%s, %d schon vorhanden.',
                count($this->eventsCreated),
                $this->eventsCreated === [] ? '' : ' ('.implode('; ', $this->eventsCreated).')',
                $this->eventsSkipped,
            ),
        ];

        if ($this->problems !== []) {
            $lines[] = 'Nicht übernommen: '.implode(' ', $this->problems);
        }

        return implode("\n", $lines);
    }
}
