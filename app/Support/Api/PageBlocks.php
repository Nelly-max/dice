<?php

namespace App\Support\Api;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Turns one of the website's information pages (resources/views/pages/{slug}.blade.php, rendered
 * to HTML) into simple blocks the app can draw with its own components, so the app shows the same
 * words as smartmarket.co.ke/{slug} without a web view:
 *
 *   {type: "h2"|"h3", text}
 *   {type: "p", lede: bool, spans: [{text, bold?, italic?, link?}]}
 *   {type: "list", ordered: bool, items: [[span, ...], ...]}
 *   {type: "faq", q, a}
 *   {type: "contact", title, text, icon, link}
 *
 * link is {page: "help"} for another information page, {screen: "products"} for the Products tab,
 * or {url: "..."} for tel:, mailto:, WhatsApp and other web addresses.
 */
class PageBlocks
{
    public static function fromHtml(string $html): array
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="sm-root">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();

        $root = (new DOMXPath($doc))->query('//div[@id="sm-root"]')->item(0);
        $blocks = [];
        if ($root) {
            self::walk($root, $blocks);
        }

        return $blocks;
    }

    private static function walk(DOMNode $parent, array &$blocks): void
    {
        foreach ($parent->childNodes as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($node->tagName);
            $class = ' ' . $node->getAttribute('class') . ' ';

            switch (true) {
                case $tag === 'nav':                    // "On this page" table of contents: the app scrolls instead
                case $tag === 'script' || $tag === 'style':
                    break;

                case $tag === 'h1' || $tag === 'h2':
                    self::push($blocks, ['type' => 'h2', 'text' => self::text($node)]);
                    break;

                case in_array($tag, ['h3', 'h4', 'h5'], true):
                    self::push($blocks, ['type' => 'h3', 'text' => self::text($node)]);
                    break;

                case $tag === 'p':
                    $spans = self::spans($node);
                    if ($spans) {
                        $blocks[] = ['type' => 'p', 'lede' => str_contains($class, ' sm-lede '), 'spans' => $spans];
                    }
                    break;

                case $tag === 'ul' || $tag === 'ol':
                    $items = [];
                    foreach ($node->childNodes as $li) {
                        if ($li instanceof DOMElement && strtolower($li->tagName) === 'li') {
                            $spans = self::spans($li);
                            if ($spans) {
                                $items[] = $spans;
                            }
                        }
                    }
                    if ($items) {
                        $blocks[] = ['type' => 'list', 'ordered' => $tag === 'ol', 'items' => $items];
                    }
                    break;

                case $tag === 'details':
                    $q = '';
                    $a = [];
                    foreach ($node->childNodes as $child) {
                        if ($child instanceof DOMElement && strtolower($child->tagName) === 'summary') {
                            $q = self::text($child);
                        } else {
                            $t = self::clean($child->textContent);
                            if ($t !== '') {
                                $a[] = $t;
                            }
                        }
                    }
                    if ($q !== '') {
                        $blocks[] = ['type' => 'faq', 'q' => $q, 'a' => implode("\n\n", $a)];
                    }
                    break;

                case $tag === 'a' && str_contains($class, ' sm-contact-card '):
                    $title = $node->getElementsByTagName('strong')->item(0);
                    $small = $node->getElementsByTagName('small')->item(0);
                    $icon = $node->getElementsByTagName('i')->item(0);
                    $blocks[] = [
                        'type' => 'contact',
                        'title' => $title ? self::text($title) : self::text($node),
                        'text' => $small ? self::text($small) : null,
                        'icon' => $icon ? trim($icon->getAttribute('class')) : null,
                        'link' => self::link($node->getAttribute('href')),
                    ];
                    break;

                case $tag === 'strong' || $tag === 'b' || $tag === 'span' || $tag === 'i' || $tag === 'small':
                    // loose inline text outside a paragraph (e.g. "On this page" labels): ignored unless it has words
                    $spans = self::spans($node);
                    if ($spans && $tag !== 'i' && $tag !== 'span') {
                        $blocks[] = ['type' => 'p', 'lede' => false, 'spans' => $spans];
                    }
                    break;

                default:                                 // div, section, article, aside: look inside
                    self::walk($node, $blocks);
            }
        }
    }

    private static function push(array &$blocks, array $block): void
    {
        if (($block['text'] ?? '') !== '') {
            $blocks[] = $block;
        }
    }

    /** inline text of a paragraph or list item, keeping bold, italics and links */
    private static function spans(DOMNode $node, array $style = []): array
    {
        $out = [];
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $text = preg_replace('/\s+/u', ' ', $child->textContent);
                if ($text !== '' && $text !== null) {
                    $out[] = ['text' => $text] + $style;
                }
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if ($tag === 'i' && trim($child->textContent) === '') {
                continue;                                // a Font Awesome icon
            }
            if ($tag === 'br') {
                $out[] = ['text' => "\n"] + $style;
                continue;
            }
            $inner = $style;
            if ($tag === 'strong' || $tag === 'b') {
                $inner['bold'] = true;
            } elseif ($tag === 'em' || $tag === 'i') {
                $inner['italic'] = true;
            } elseif ($tag === 'a') {
                $link = self::link($child->getAttribute('href'));
                if ($link) {
                    $inner['link'] = $link;
                }
            }
            array_push($out, ...self::spans($child, $inner));
        }

        // tidy the ends and merge neighbours with the same style
        $merged = [];
        foreach ($out as $span) {
            $last = count($merged) - 1;
            if ($last >= 0 && array_diff_key($merged[$last], ['text' => 1]) == array_diff_key($span, ['text' => 1])) {
                $merged[$last]['text'] .= $span['text'];
            } else {
                $merged[] = $span;
            }
        }
        if ($merged) {
            $merged[0]['text'] = ltrim($merged[0]['text']);
            $merged[count($merged) - 1]['text'] = rtrim($merged[count($merged) - 1]['text']);
        }

        return array_values(array_filter($merged, fn ($s) => $s['text'] !== ''));
    }

    private static function text(DOMNode $node): string
    {
        return self::clean($node->textContent);
    }

    private static function clean(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /** where a link on the page should take the app */
    public static function link(?string $href): ?array
    {
        $href = trim((string) $href);
        if ($href === '' || str_starts_with($href, '#')) {
            return null;
        }
        if (preg_match('/^(tel|mailto|sms):/i', $href)) {
            return ['url' => $href];
        }

        $site = parse_url((string) config('app.url'), PHP_URL_HOST);
        $host = parse_url($href, PHP_URL_HOST);
        if ($host === null || $host === $site) {
            $path = trim((string) parse_url($href, PHP_URL_PATH), '/');
            if (array_key_exists($path, (array) config('smartmarket.pages', []))) {
                return ['page' => $path];
            }
            if ($path === 'products') {
                return ['screen' => 'products'];
            }
            if ($path === 'setting') {
                return ['screen' => 'settings'];
            }
            if ($path === '') {
                return ['screen' => 'home'];
            }
        }

        return ['url' => $host === null ? url($href) : $href];
    }
}
