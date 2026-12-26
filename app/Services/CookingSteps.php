<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Splits a recipe's `instructions` HTML into steps for the cooking mode, without changing the
 * stored data: every `<li>` of a list is a step, other blocks (paragraphs, loose text) are one step
 * each, headings label the following steps (`section`). The output is rebuilt from text, only a few
 * inline tags survive (strong, em, u, sub, sup, br), so odd or hostile HTML cannot get through.
 * Durations in the text («45 Min.», «1 Std. 30 Min.», «10–12 Minuten», «eine halbe Stunde») become
 * timer buttons (`data-timer-seconds`, a range starts with its lower bound) and are listed in `timers`.
 */
class CookingSteps
{
    /**
     * Longest timer: two days (dough in the fridge, curing).
     */
    public const MAX_TIMER_SECONDS = 2 * 24 * 3600;

    private const INLINE = ['strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'u' => 'u', 'sub' => 'sub', 'sup' => 'sup'];

    private const BLOCKS = ['p', 'div', 'blockquote', 'pre', 'section', 'article', 'figure', 'table', 'tr', 'td', 'th', 'tbody', 'thead'];

    private const WORD_NUMBERS = [
        'ein' => 1, 'eine' => 1, 'einen' => 1, 'einem' => 1, 'zwei' => 2, 'drei' => 3, 'vier' => 4, 'fünf' => 5,
        'sechs' => 6, 'sieben' => 7, 'acht' => 8, 'neun' => 9, 'zehn' => 10, 'elf' => 11, 'zwölf' => 12,
        'fünfzehn' => 15, 'zwanzig' => 20, 'dreissig' => 30, 'vierzig' => 40, 'fünfzig' => 50, 'sechzig' => 60, 'neunzig' => 90,
    ];

    /**
     * @var list<array{html: string, text: string, section: ?string, timers: list<array{label: string, seconds: int}>}>
     */
    private array $steps = [];

    private ?string $section = null;

    /**
     * @return list<array{html: string, text: string, section: ?string, timers: list<array{label: string, seconds: int}>}>
     */
    public static function fromHtml(?string $html): array
    {
        $parser = new self;
        $html = trim((string) $html);

        if ($html === '') {
            return [];
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><body><div>'.$html.'</div></body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementsByTagName('body')->item(0)?->firstChild;

        if ($root instanceof DOMNode) {
            $parser->blocks($root);
        }

        return $parser->steps;
    }

    /**
     * The durations in a text: label as written and seconds (ranges: the lower bound).
     *
     * @return list<array{label: string, seconds: int, offset: int}>
     */
    public static function durations(string $text): array
    {
        if (preg_match_all(self::pattern(), $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return [];
        }

        $found = [];

        foreach ($matches as $match) {
            $seconds = self::seconds($match);

            if ($seconds !== null && $seconds > 0 && $seconds <= self::MAX_TIMER_SECONDS) {
                $found[] = ['label' => trim($match[0][0]), 'seconds' => $seconds, 'offset' => $match[0][1]];
            }
        }

        return $found;
    }

    private static function pattern(): string
    {
        $words = implode('|', array_keys(self::WORD_NUMBERS));
        $number = "(?:\\d+(?:[.,]\\d+)?\\s?½?|½|{$words})";
        $hours = '(?:std\\.?|stunden?|h)(?![\\p{L}])';
        $minutes = '(?:min\\.?|minuten?)(?![\\p{L}])';
        $seconds = '(?:sek\\.?|sekunden?)(?![\\p{L}])';
        $start = '(?<![\\p{L}\\d])';

        return '/'.$start.'(?:'
            .'(?<special>(?:eine\\s+)?(?:halbe\\s+stunde|viertelstunde|dreiviertelstunde)|(?:an|ein)derthalb\\s+stunden|eineinhalb\\s+stunden)'
            ."|(?<ch>{$number})\\s*{$hours}\\s*(?:und\\s+)?(?<cm>{$number})\\s*{$minutes}"
            ."|(?<r1>{$number})\\s*(?:–|—|-|bis)\\s*(?<r2>{$number})\\s*(?<ru>{$hours}|{$minutes}|{$seconds})"
            ."|(?<n>{$number})\\s*(?<u>{$hours}|{$minutes}|{$seconds})"
            .')/iu';
    }

    /**
     * @param  array<int|string, array{0: string, 1: int}>  $match
     */
    private static function seconds(array $match): ?int
    {
        $group = fn (string $name): string => isset($match[$name]) && $match[$name][1] >= 0 ? $match[$name][0] : '';

        if (($special = mb_strtolower($group('special'))) !== '') {
            return match (true) {
                str_contains($special, 'dreiviertel') => 45 * 60,
                str_contains($special, 'viertel') => 15 * 60,
                str_contains($special, 'halbe') => 30 * 60,
                default => 90 * 60,
            };
        }

        if ($group('ch') !== '') {
            return (int) round(self::amount($group('ch')) * 3600 + self::amount($group('cm')) * 60);
        }

        [$amount, $unit] = $group('r1') !== '' ? [$group('r1'), $group('ru')] : [$group('n'), $group('u')];
        $factor = match (true) {
            preg_match('/^(std|stund|h)/iu', $unit) === 1 => 3600,
            preg_match('/^min/iu', $unit) === 1 => 60,
            preg_match('/^sek/iu', $unit) === 1 => 1,
            default => null,
        };

        return $factor === null ? null : (int) round(self::amount($amount) * $factor);
    }

    private static function amount(string $value): float
    {
        $value = mb_strtolower(trim($value));

        if (isset(self::WORD_NUMBERS[$value])) {
            return self::WORD_NUMBERS[$value];
        }

        $half = str_contains($value, '½') ? 0.5 : 0.0;
        $number = trim(str_replace(['½', ','], ['', '.'], $value));

        return ($number === '' ? 0.0 : (float) $number) + $half;
    }

    /**
     * Walks block content: lists give one step per item, headings set the section, the rest is a step per block.
     */
    private function blocks(DOMNode $parent): void
    {
        $loose = [];

        foreach ($parent->childNodes as $node) {
            $name = $node instanceof DOMElement ? strtolower($node->tagName) : null;

            if ($name === null || isset(self::INLINE[$name]) || in_array($name, ['a', 'span', 'br', 'code', 'small', 'mark'], true)) {
                $loose[] = $node;

                continue;
            }

            $this->flush($loose);
            $loose = [];

            if (in_array($name, ['script', 'style', 'template', 'iframe', 'object', 'embed', 'img', 'svg', 'noscript', 'head', 'title'], true)) {
                continue;
            }

            if (preg_match('/^h[1-6]$/', $name) === 1) {
                $title = trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
                $this->section = $title !== '' ? $title : $this->section;

                continue;
            }

            if ($name === 'ol' || $name === 'ul') {
                foreach ($node->childNodes as $item) {
                    if ($item instanceof DOMElement && strtolower($item->tagName) === 'li') {
                        $this->add([$item]);
                    } elseif ($item instanceof DOMElement) {
                        $this->blocks($item);
                    }
                }

                continue;
            }

            // A block with nested lists or blocks inside is walked, a plain one is a step.
            if ($this->hasBlocks($node)) {
                $this->blocks($node);
            } elseif (in_array($name, self::BLOCKS, true) || $name === 'li') {
                $this->add([$node]);
            } else {
                $this->blocks($node);
            }
        }

        $this->flush($loose);
    }

    /**
     * @param  list<DOMNode>  $nodes
     */
    private function flush(array $nodes): void
    {
        if ($nodes !== []) {
            $this->add($nodes);
        }
    }

    private function hasBlocks(DOMNode $node): bool
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && (in_array(strtolower($child->tagName), ['ol', 'ul', 'p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<DOMNode>  $nodes
     */
    private function add(array $nodes): void
    {
        $html = '';
        $text = '';

        foreach ($nodes as $node) {
            [$nodeHtml, $nodeText] = $this->inline($node);
            $html .= $nodeHtml;
            $text .= $nodeText;
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($text === '') {
            return;
        }

        $html = (string) preg_replace('/(<br>\s*){2,}/', '<br>', $html);
        $html = trim((string) preg_replace('/(<br>\s*)+$/', '', trim((string) preg_replace('/^(\s*<br>)+/', '', trim($html)))));

        $this->steps[] = [
            'html' => $this->withTimers($html),
            'text' => $text,
            'section' => $this->section,
            'timers' => array_map(fn (array $duration): array => ['label' => $duration['label'], 'seconds' => $duration['seconds']], self::durations($text)),
        ];
    }

    /**
     * Safe HTML and plain text of a node: escaped text, allowed inline tags, nested lists as lines.
     *
     * @return array{0: string, 1: string}
     */
    private function inline(DOMNode $node): array
    {
        if ($node instanceof DOMText) {
            $value = (string) preg_replace('/\s+/u', ' ', $node->wholeText);

            return [e($value), $value];
        }

        if (! $node instanceof DOMElement) {
            return ['', ''];
        }

        $name = strtolower($node->tagName);

        if (in_array($name, ['script', 'style', 'template', 'iframe', 'object', 'embed', 'img', 'svg', 'noscript'], true)) {
            return ['', ''];
        }

        if ($name === 'br') {
            return ['<br>', ' '];
        }

        $html = '';
        $text = '';

        foreach ($node->childNodes as $child) {
            [$childHtml, $childText] = $this->inline($child);
            $html .= $childHtml;
            $text .= $childText;
        }

        if (isset(self::INLINE[$name]) && trim($text) !== '') {
            $tag = self::INLINE[$name];

            return ["<{$tag}>{$html}</{$tag}>", $text];
        }

        // Nested lists, paragraphs and list items inside a step: on their own line.
        if (in_array($name, ['li', 'p', 'div', 'ol', 'ul'], true) && trim($text) !== '') {
            return ['<br>'.trim($html), ' '.$text.' '];
        }

        return [$html, $text];
    }

    /**
     * Wraps the durations of escaped text (outside tags) in timer buttons.
     */
    private function withTimers(string $html): string
    {
        $parts = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $result = '';

        foreach ($parts as $part) {
            if (str_starts_with($part, '<')) {
                $result .= $part;

                continue;
            }

            $text = html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $position = 0;

            foreach (self::durations($text) as $duration) {
                $before = substr($text, $position, $duration['offset'] - $position);
                $result .= e($before).sprintf(
                    '<button type="button" class="cook-timer" data-timer-seconds="%d" data-timer-label="%s">%s</button>',
                    $duration['seconds'],
                    e($duration['label']),
                    e($duration['label']),
                );
                $position = $duration['offset'] + strlen($duration['label']);
            }

            $result .= e(substr($text, $position));
        }

        return $result;
    }
}
