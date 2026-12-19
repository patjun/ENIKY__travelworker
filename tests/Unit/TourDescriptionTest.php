<?php

namespace Tests\Unit;

use App\Services\Tours\TourDescription;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TourDescriptionTest extends TestCase
{
    /**
     * @return array<string, array{?string, ?string}>
     */
    public static function sanitizedDescriptions(): array
    {
        return [
            'paragraph with strong' => ['<p>Mit <strong>Badestopp</strong></p>', '<p>Mit <strong>Badestopp</strong></p>'],
            'b becomes strong' => ['<p>Mit <b>Badestopp</b></p>', '<p>Mit <strong>Badestopp</strong></p>'],
            'https link gets rel and target' => [
                '<p><a href="https://www.vonortzuort.reisen/korfu/" class="x" onclick="evil()">Korfu</a></p>',
                '<p><a href="https://www.vonortzuort.reisen/korfu/" rel="nofollow noopener" target="_blank">Korfu</a></p>',
            ],
            'javascript link keeps its text only' => ['<p><a href="javascript:alert(1)">Klick</a></p>', '<p>Klick</p>'],
            'http link keeps its text only' => ['<p><a href="http://example.com/">Seite</a></p>', '<p>Seite</p>'],
            'link without href keeps its text only' => ['<p><a name="x">Anker</a></p>', '<p>Anker</p>'],
            'script and style are removed with their content' => ['<p>Text<script>alert(1)</script><style>p{}</style></p>', '<p>Text</p>'],
            'other tags are removed, their text stays' => ['<h2>Titel</h2><p><em>kursiv</em> <span style="color:red">rot</span></p>', '<p>Titel</p><p>kursiv rot</p>'],
            'trix divs become paragraphs and empty ones are dropped' => [
                '<div>Erster Absatz<br>zweite Zeile</div><div><br></div><div>Zweiter <strong>Absatz</strong></div>',
                '<p>Erster Absatz<br>zweite Zeile</p><p>Zweiter <strong>Absatz</strong></p>',
            ],
            'double line breaks in one trix div start a new paragraph' => [
                '<div>Absatz eins<br>Zeile zwei<br><br>Absatz zwei<br> <br><br>Absatz drei</div>',
                '<p>Absatz eins<br>Zeile zwei</p><p>Absatz zwei</p><p>Absatz drei</p>',
            ],
            'loose text becomes a paragraph' => ['Nur Text mit <strong>Fett</strong>', '<p>Nur Text mit <strong>Fett</strong></p>'],
            'umlauts and dashes survive' => ['<p>Größe – Ölbaum „Zitat“ &amp; mehr</p>', '<p>Größe – Ölbaum „Zitat“ &amp; mehr</p>'],
            'special characters are escaped' => ['<p>1 &lt; 2 &gt; 0</p>', '<p>1 &lt; 2 &gt; 0</p>'],
            'empty strong is dropped' => ['<p>Text<strong></strong></p>', '<p>Text</p>'],
            'only markup without text is null' => ['<div><br></div><p> </p><strong></strong>', null],
            'empty string is null' => ['', null],
            'null stays null' => [null, null],
        ];
    }

    #[DataProvider('sanitizedDescriptions')]
    public function test_sanitize_keeps_only_paragraphs_breaks_strong_and_https_links(?string $html, ?string $expected): void
    {
        $this->assertSame($expected, TourDescription::sanitize($html));
    }

    public function test_sanitize_is_idempotent_for_the_contract_description(): void
    {
        $html = '<p>Durch die Gassen der Altstadt mit <strong>Verkostung</strong> und Blick auf die <a href="https://www.vonortzuort.reisen/korfu/" rel="nofollow noopener" target="_blank">Alte Festung</a>.<br>Treffpunkt am Liston.</p><p>Zweiter Absatz.</p>';

        $this->assertSame($html, TourDescription::sanitize($html));
    }

    public function test_link_href_is_escaped(): void
    {
        $this->assertSame(
            '<p><a href="https://example.com/?a=1&amp;b=%22x%22" rel="nofollow noopener" target="_blank">Link</a></p>',
            TourDescription::sanitize('<p><a href="https://example.com/?a=1&amp;b=%22x%22">Link</a></p>'),
        );
    }

    public function test_plain_text_becomes_paragraphs_with_line_breaks(): void
    {
        $this->assertSame(
            '<p>Erste Zeile<br>zweite &lt;Zeile&gt; &amp; mehr</p><p>Neuer Absatz – Größe</p>',
            TourDescription::fromPlainText("Erste Zeile\r\nzweite <Zeile> & mehr\n\n\n  Neuer Absatz – Größe  \n"),
        );
        $this->assertSame('', TourDescription::fromPlainText("  \n\n "));
    }

    public function test_viator_text_survives_sanitizing_and_a_trix_round_trip(): void
    {
        $prefilled = TourDescription::sanitize(TourDescription::fromPlainText("Absatz eins\nZeile zwei\n\nAbsatz zwei"));
        $trix = '<div>Absatz eins<br>Zeile zwei<br><br></div><div>Absatz zwei <strong>neu</strong></div>';

        $this->assertSame('<p>Absatz eins<br>Zeile zwei</p><p>Absatz zwei</p>', $prefilled);
        $this->assertSame('<p>Absatz eins<br>Zeile zwei</p><p>Absatz zwei <strong>neu</strong></p>', TourDescription::sanitize($trix));
    }

    /**
     * @return array<string, array{?string, bool}>
     */
    public static function linkChecks(): array
    {
        return [
            'no link' => ['<p>Text</p>', true],
            'https link' => ['<p><a href="https://example.com/">x</a></p>', true],
            'uppercase https link' => ['<p><a href="HTTPS://example.com/">x</a></p>', true],
            'http link' => ['<p><a href="http://example.com/">x</a></p>', false],
            'relative link' => ['<p><a href="/korfu/">x</a></p>', false],
            'javascript link' => ['<div><a href="javascript:alert(1)">x</a></div>', false],
            'one bad link among good ones' => ['<p><a href="https://a.example/">a</a> <a href="mailto:x@example.com">b</a></p>', false],
            'empty' => [null, true],
        ];
    }

    #[DataProvider('linkChecks')]
    public function test_has_only_https_links(?string $html, bool $expected): void
    {
        $this->assertSame($expected, TourDescription::hasOnlyHttpsLinks($html));
    }
}
