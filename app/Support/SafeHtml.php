<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS - SafeHtml
//  Location: app/Support/SafeHtml.php
//
//  The note editors (Sales, Revenues, Expenses, Profitability dashboards and the
//  study introduction) let users format text: bold, lists, colours, tables.
//  The result is saved as HTML and shown to other users. Without cleaning, a user
//  could save <img src=x onerror=...> or <script> and it would RUN in the browser
//  of everybody who opens the note (stored XSS).
//
//  clean() keeps only a short list of harmless formatting tags and attributes and
//  removes everything else. The browser has a twin of this file:
//  resources/js/Utils/safeHtml.js (same lists - keep them identical).
// ══════════════════════════════════════════════════════════════════
final class SafeHtml
{
    /** Tags that are kept. Everything else is removed (its harmless text stays). */
    public const ALLOWED_TAGS = [
        'p', 'div', 'span', 'br', 'hr', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'del', 'sub', 'sup',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'font', 'a',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'colgroup', 'col', 'img',
    ];

    /** Tags removed together with everything inside them. */
    public const DROPPED_WITH_CONTENT = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template',
        'svg', 'math', 'form', 'input', 'button', 'select', 'textarea', 'link', 'meta', 'base', 'title', 'head',
        'audio', 'video', 'source', 'canvas', 'dialog', 'xmp', 'plaintext',
    ];

    /** Attributes that are kept (on the tags that make sense of them). */
    public const ALLOWED_ATTRIBUTES = [
        'style', 'colspan', 'rowspan', 'align', 'dir', 'color', 'face', 'size', 'href', 'src', 'alt', 'width', 'height', 'span',
    ];

    /** Style properties that are kept. */
    public const ALLOWED_STYLE_PROPERTIES = [
        'color', 'background', 'background-color', 'font-size', 'font-weight', 'font-style', 'font-family',
        'text-align', 'text-decoration', 'text-indent', 'line-height', 'vertical-align', 'white-space', 'direction',
        'border', 'border-top', 'border-right', 'border-bottom', 'border-left', 'border-collapse', 'border-color',
        'border-style', 'border-width', 'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left', 'width', 'height', 'min-width', 'list-style-type',
    ];

    public static function clean(?string $html): string
    {
        $html = (string) $html;

        if (trim($html) === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);

        $doc = new DOMDocument('1.0', 'UTF-8');
        // The wrapper keeps the fragment together and forces UTF-8.
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="safehtml-root">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('safehtml-root');

        if (! $root) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
        }

        self::cleanChildren($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    private static function cleanChildren(DOMNode $parent): void
    {
        // Copy first: the list changes while we edit it.
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node->nodeType === XML_COMMENT_NODE || $node->nodeType === XML_PI_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
                $parent->removeChild($node);

                continue;
            }

            if (! $node instanceof DOMElement) {
                continue;                                                    // plain text is safe: saveHTML escapes it
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, self::DROPPED_WITH_CONTENT, true)) {
                $parent->removeChild($node);

                continue;
            }

            self::cleanChildren($node);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                // Unknown tag: keep its (already cleaned) children, drop the tag itself.
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }

            self::cleanAttributes($node, $tag);
        }
    }

    private static function cleanAttributes(DOMElement $el, string $tag): void
    {
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name  = strtolower($attr->nodeName);
            $value = $attr->nodeValue ?? '';

            $keep = in_array($name, self::ALLOWED_ATTRIBUTES, true);

            if ($keep && $name === 'href') {
                $keep = $tag === 'a' && self::safeUrl($value, false);
            } elseif ($keep && $name === 'src') {
                $keep = $tag === 'img' && self::safeUrl($value, true);
            } elseif ($keep && $name === 'style') {
                $clean = self::cleanStyle($value);
                if ($clean === '') {
                    $keep = false;
                } else {
                    $el->setAttribute('style', $clean);
                }
            }

            if (! $keep) {
                $el->removeAttribute($attr->nodeName);
            }
        }

        if ($tag === 'a' && $el->hasAttribute('href')) {
            $el->setAttribute('rel', 'noopener noreferrer nofollow');
            $el->setAttribute('target', '_blank');
        }

        if ($tag === 'img' && ! $el->hasAttribute('src')) {
            $el->parentNode?->removeChild($el);
        }
    }

    private static function safeUrl(string $url, bool $image): bool
    {
        // Browsers ignore spaces, tabs and line breaks inside "java\nscript:".
        $compact = strtolower(preg_replace('/[\x00-\x20\x7f]+/u', '', $url) ?? '');

        if ($compact === '') {
            return false;
        }

        if ($image && preg_match('#^data:image/(png|jpe?g|gif|webp);base64,[a-z0-9+/=]+$#', $compact)) {
            return true;
        }

        if (preg_match('#^(https?:|mailto:)#', $compact)) {
            return ! $image || str_starts_with($compact, 'http');
        }

        // Relative address or page anchor: no scheme at all.
        return ! preg_match('#^[a-z][a-z0-9+.-]*:#', $compact) && ! str_starts_with($compact, '//');
    }

    private static function cleanStyle(string $style): string
    {
        $kept = [];

        foreach (explode(';', $style) as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }

            [$property, $value] = array_map('trim', explode(':', $declaration, 2));
            $property = strtolower($property);
            $lower    = strtolower($value);

            if (! in_array($property, self::ALLOWED_STYLE_PROPERTIES, true)) {
                continue;
            }

            // No functions that load things or run code, no escapes that hide them, no comments.
            if ($value === '' || preg_match('/url\s*\(|expression|javascript|behavior|binding|@import|\\\\|\/\*|<|>|&#|;/i', $lower)) {
                continue;
            }

            $kept[] = $property . ': ' . $value;
        }

        return implode('; ', $kept);
    }
}
