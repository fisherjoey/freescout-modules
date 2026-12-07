<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Mentions\Services;

/**
 * Finds, rewrites and strips mention markers in thread HTML.
 *
 * A marker is any <a> or <span> carrying data-mention-id="N", or an <a> whose
 * href is exactly "#mention-N". The editor inserts the first form. The body
 * that gets stored for a note only ever holds the canonical form,
 * <a href="#mention-N">@Full Name</a>, which survives FreeScout's HTML
 * purifier (it drops data-* attributes and classes but keeps a fragment href).
 *
 * Markup that only looks like a marker (escaped text, other attributes, other
 * tags) is never treated as one, because the body is parsed as HTML rather
 * than matched as text.
 */
class MentionParser
{
    const HREF_PREFIX = '#mention-';

    /**
     * Quick check that avoids parsing bodies that can't contain a marker.
     */
    public static function mayContainMarker($html)
    {
        return is_string($html) && $html !== '' && stripos($html, 'mention') !== false;
    }

    /**
     * Mentioned user ids, in order of first appearance, without duplicates.
     *
     * @return int[]
     */
    public static function extractIds($html)
    {
        if (!self::mayContainMarker($html)) {
            return [];
        }
        $ids = [];
        [$doc, $root] = self::load($html);
        foreach (self::markers($root) as $item) {
            if ($item['id'] && !in_array($item['id'], $ids, true)) {
                $ids[] = $item['id'];
            }
        }

        return $ids;
    }

    /**
     * Rewrite every marker in a note.
     *
     * $resolve receives a user id and returns the display name to show, or
     * null when that id may not be mentioned. Allowed markers become the
     * canonical anchor with the server's name for the user (whatever text the
     * client put inside is discarded). Refused markers become their plain text.
     */
    public static function normalize($html, callable $resolve)
    {
        if (!self::mayContainMarker($html)) {
            return $html;
        }
        [$doc, $root] = self::load($html);
        $markers = self::markers($root);
        if (!$markers) {
            return $html;
        }
        foreach ($markers as $item) {
            $el = $item['el'];
            $name = $item['id'] ? $resolve($item['id']) : null;
            if ($name !== null && $name !== '') {
                $a = $doc->createElement('a');
                $a->setAttribute('href', self::HREF_PREFIX . $item['id']);
                $a->appendChild($doc->createTextNode('@' . $name));
                $el->parentNode->replaceChild($a, $el);
            } else {
                $el->parentNode->replaceChild($doc->createTextNode($el->textContent), $el);
            }
        }

        return self::save($doc, $root);
    }

    /**
     * Remove every marker, keeping only its visible text. Used on
     * customer-visible threads so no user id or markup reaches the customer.
     */
    public static function strip($html)
    {
        return self::normalize($html, function () {
            return null;
        });
    }

    /**
     * Style mentions in already purified note HTML for display.
     *
     * Runs on the output of Thread::getBodyWithFormatedLinks(), where the
     * purifier has reduced markers to <a href="#mention-N">text</a>.
     * The visible text is re-escaped, so nothing inside the anchor survives as
     * markup.
     */
    public static function render($purified_html)
    {
        if (!self::mayContainMarker($purified_html)) {
            return $purified_html;
        }

        return preg_replace_callback(
            '#<a\b[^>]*\bhref="\#mention-(\d{1,10})"[^>]*>(.*?)</a>#is',
            function ($m) {
                $text = html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return '<span class="fs-mention" data-mention-id="' . (int) $m[1] . '">'
                    . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</span>';
            },
            $purified_html
        ) ?? $purified_html;
    }

    /**
     * Marker elements under $root, outermost first. A marker nested inside
     * another one is skipped, since replacing the outer one removes it.
     */
    private static function markers(\DOMNode $root)
    {
        $xpath = new \DOMXPath($root->ownerDocument);
        $nodes = $xpath->query('.//a[@data-mention-id] | .//span[@data-mention-id] | .//a[@href]', $root);
        $found = [];
        $elements = [];
        foreach ($nodes as $el) {
            $id = self::idOf($el);
            if ($id === false) {
                continue;
            }
            foreach ($elements as $outer) {
                if (self::contains($outer, $el)) {
                    continue 2;
                }
            }
            $elements[] = $el;
            $found[] = ['el' => $el, 'id' => $id];
        }

        return $found;
    }

    /**
     * Id carried by a marker element: a positive int, 0 for a marker with a
     * malformed id (still a marker, so it is rewritten to text), or false if
     * the element is not a marker at all.
     */
    private static function idOf(\DOMElement $el)
    {
        if ($el->hasAttribute('data-mention-id')) {
            $raw = trim($el->getAttribute('data-mention-id'));

            return preg_match('/^[1-9][0-9]{0,9}$/', $raw) ? (int) $raw : 0;
        }
        if (strtolower($el->tagName) === 'a') {
            $href = trim($el->getAttribute('href'));
            if (stripos($href, self::HREF_PREFIX) === 0) {
                $raw = substr($href, strlen(self::HREF_PREFIX));

                return preg_match('/^[1-9][0-9]{0,9}$/', $raw) ? (int) $raw : 0;
            }
        }

        return false;
    }

    private static function contains(\DOMNode $outer, \DOMNode $inner)
    {
        for ($n = $inner->parentNode; $n; $n = $n->parentNode) {
            if ($n === $outer) {
                return true;
            }
        }

        return false;
    }

    private static function load($html)
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"?><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return [$doc, $doc->getElementsByTagName('body')->item(0)];
    }

    private static function save(\DOMDocument $doc, \DOMNode $root)
    {
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }
}
