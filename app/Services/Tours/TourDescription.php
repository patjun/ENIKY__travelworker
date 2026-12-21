<?php

namespace App\Services\Tours;

use Closure;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * The edited tour description per language (D86): paragraphs with bold text, line breaks and https links only.
 *
 * Filament's rich editor (Trix) writes paragraphs as top-level div elements or as double line breaks; both become p.
 * Everything else is removed and its text kept; script and style go with their content.
 */
class TourDescription
{
    public const HTTPS_LINKS_MESSAGE = 'Links müssen mit https:// beginnen';

    private const BLOCK_TAGS = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'ul', 'ol', 'li', 'pre', 'section', 'article', 'table', 'tr', 'figure', 'figcaption'];

    private const DROPPED_TAGS = ['script', 'style', 'template', 'noscript', 'iframe', 'object', 'svg', 'math', 'head', 'title'];

    private const BREAK = "\0break";

    private const LINE = "\0line";

    /**
     * Sanitized HTML, or null when no visible text remains.
     */
    public static function sanitize(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $paragraphs = self::paragraphs(self::tokens(self::body($html)));

        return $paragraphs === [] ? null : implode('', $paragraphs);
    }

    /**
     * Viator's plain text as paragraphs: blank lines separate paragraphs, single line breaks stay as br.
     */
    public static function fromPlainText(string $text): string
    {
        $paragraphs = preg_split('/\n\s*\n/', str_replace(["\r\n", "\r"], "\n", $text)) ?: [];
        $html = '';

        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph !== '') {
                $html .= '<p>'.str_replace("\n", '<br>', self::escapeText($paragraph)).'</p>';
            }
        }

        return $html;
    }

    /**
     * Whether every link in the HTML points to an https address (D7).
     */
    public static function hasOnlyHttpsLinks(?string $html): bool
    {
        if ($html === null || trim($html) === '') {
            return true;
        }

        foreach (self::body($html)->getElementsByTagName('a') as $link) {
            if ($link->hasAttribute('href') && ! self::isHttps($link->getAttribute('href'))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Validation rule for the description fields: rejects links without https:// (D7).
     */
    public static function httpsLinksRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! self::hasOnlyHttpsLinks(is_string($value) ? $value : null)) {
                $fail(self::HTTPS_LINKS_MESSAGE);
            }
        };
    }

    /**
     * Parses the fragment as UTF-8; without the charset hint DOMDocument reads ISO-8859-1 and breaks umlauts.
     */
    private static function body(string $html): DOMElement
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'.$html.'</body></html>',
            LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document->getElementsByTagName('body')->item(0) ?? $document->createElement('body');
    }

    /**
     * Flattens the tree into inline HTML pieces, line breaks and paragraph breaks.
     *
     * @return list<string>
     */
    private static function tokens(DOMNode $node): array
    {
        $tokens = [];

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $tokens[] = self::escapeText($child->textContent);

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROPPED_TAGS, true)) {
                continue;
            }

            if ($tag === 'br') {
                $tokens[] = self::LINE;
            } elseif (in_array($tag, self::BLOCK_TAGS, true)) {
                array_push($tokens, self::BREAK, ...self::tokens($child), ...[self::BREAK]);
            } else {
                $tokens[] = self::inline($child, false);
            }
        }

        return $tokens;
    }

    /**
     * Joins the tokens into paragraphs; two or more line breaks in a row also start a new paragraph.
     *
     * @param  list<string>  $tokens
     * @return list<string>
     */
    private static function paragraphs(array $tokens): array
    {
        $paragraphs = [];
        $current = [];
        $count = count($tokens);

        for ($index = 0; $index < $count; $index++) {
            $token = $tokens[$index];

            if ($token === self::LINE) {
                $next = $index + 1;

                while ($next < $count && $tokens[$next] !== self::LINE && $tokens[$next] !== self::BREAK && trim($tokens[$next]) === '') {
                    $next++;
                }

                if ($next < $count && $tokens[$next] === self::LINE) {
                    $token = self::BREAK;

                    while ($next < $count && ($tokens[$next] === self::LINE || ($tokens[$next] !== self::BREAK && trim($tokens[$next]) === ''))) {
                        $next++;
                    }

                    $index = $next - 1;
                } else {
                    $current[] = '<br>';

                    continue;
                }
            }

            if ($token === self::BREAK) {
                self::flush($current, $paragraphs);

                continue;
            }

            $current[] = $token;
        }

        self::flush($current, $paragraphs);

        return $paragraphs;
    }

    /**
     * @param  list<string>  $current
     * @param  list<string>  $paragraphs
     */
    private static function flush(array &$current, array &$paragraphs): void
    {
        $html = preg_replace('/^(?:\s|<br>)+|(?:\s|<br>)+$/u', '', implode('', $current)) ?? '';
        $current = [];

        if (self::hasVisibleText($html)) {
            $paragraphs[] = '<p>'.$html.'</p>';
        }
    }

    private static function inline(DOMNode $node, bool $insideLink): string
    {
        if ($node instanceof DOMText) {
            return self::escapeText($node->textContent);
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        $tag = strtolower($node->tagName);

        if (in_array($tag, self::DROPPED_TAGS, true)) {
            return '';
        }

        if ($tag === 'br') {
            return '<br>';
        }

        $isLink = $tag === 'a' && ! $insideLink && $node->hasAttribute('href') && self::isHttps($node->getAttribute('href'));
        $inner = '';

        foreach ($node->childNodes as $child) {
            $inner .= self::inline($child, $insideLink || $isLink);
        }

        if (! self::hasVisibleText($inner)) {
            return str_contains($inner, '<br>') || ! ($tag === 'strong' || $tag === 'b' || $isLink) ? $inner : '';
        }

        return match (true) {
            $tag === 'strong' || $tag === 'b' => '<strong>'.$inner.'</strong>',
            $isLink => '<a href="'.htmlspecialchars(trim($node->getAttribute('href')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" rel="nofollow noopener" target="_blank">'.$inner.'</a>',
            default => $inner,
        };
    }

    private static function isHttps(string $href): bool
    {
        $href = trim($href);

        return str_starts_with(strtolower($href), 'https://') && filled(parse_url($href, PHP_URL_HOST));
    }

    private static function hasVisibleText(string $html): bool
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\u{00A0}") !== '';
    }

    private static function escapeText(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
