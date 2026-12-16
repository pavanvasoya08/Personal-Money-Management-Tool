<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use HTMLPurifier;
use HTMLPurifier_Config;
use Throwable;

/**
 * Rich text from the Quill editor (D-18), cleaned on the server with HTML Purifier before it is stored, so the
 * stored HTML is safe to print as it is. Whatever the browser sends is treated as untrusted.
 *
 * - notes: paragraphs, headings, bold / italic / underline / strike, lists, quotes, code and links
 * - help: the same plus images, and only images served by the Help media route (/help/media/<id>)
 *
 * Links open in a new tab with rel="noopener noreferrer nofollow"; only http, https and mailto links survive.
 * Quill 2 writes every list as <ol> with data-list on each item; those are turned into <ul> / <ol> first.
 */
final class RichText
{
    public const MAX_LENGTH = 200000;

    private const ALLOWED = 'p,br,strong,b,em,i,u,s,blockquote,ul,ol,li,h2,h3,pre,code,a[href|title]';

    /** @var array<string, HTMLPurifier> */
    private static array $purifiers = [];

    /** @return array{html: string, text: string} */
    public static function clean(?string $html, string $profile = 'notes'): array
    {
        $html = (string) $html;
        if (trim($html) !== '' && ! str_contains($html, '<')) {
            // Plain text (the form without JavaScript): paragraphs and line breaks.
            $paragraphs = preg_split("/\R{2,}/", trim($html)) ?: [];
            $html = implode('', array_map(fn ($p) => '<p>'.nl2br(htmlspecialchars($p, ENT_QUOTES, 'UTF-8'), false).'</p>', $paragraphs));
        }
        $html = self::normaliseLists($html);
        $clean = self::purifier($profile)->purify($html);
        if ($profile === 'help') {
            $clean = self::keepOwnImages($clean);
        }
        $clean = trim(preg_replace('#^(<p><br\s*/?></p>\s*)+|(<p><br\s*/?></p>\s*)+$#i', '', $clean) ?? '');

        return ['html' => $clean, 'text' => self::text($clean)];
    }

    /** Plain text for search and previews: block ends become line breaks. */
    public static function text(string $html): string
    {
        $text = preg_replace('#<(br|/p|/li|/h2|/h3|/blockquote|/pre)\b[^>]*>#i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text) ?? $text;

        return trim(preg_replace("/\n\s*\n+/", "\n", $text) ?? $text);
    }

    private static function purifier(string $profile): HTMLPurifier
    {
        if (isset(self::$purifiers[$profile])) {
            return self::$purifiers[$profile];
        }
        $config = HTMLPurifier_Config::createDefault();
        try {
            $cache = storage_path('framework/cache/htmlpurifier');
            if (! is_dir($cache)) {
                @mkdir($cache, 0775, true);
            }
        } catch (Throwable) {
            $cache = null; // outside the application (pure unit tests): no definition cache
        }
        $config->set('Cache.SerializerPath', $cache !== null && is_dir($cache) && is_writable($cache) ? $cache : null);
        $config->set('Core.Encoding', 'UTF-8');
        // The same line breaks on every server (the default is PHP_EOL, \r\n on Windows).
        $config->set('Output.Newline', "\n");
        $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
        $config->set('HTML.Allowed', self::ALLOWED.($profile === 'help' ? ',img[src|alt]' : ''));
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('HTML.TargetBlank', true);
        $config->set('HTML.TargetNoopener', true);
        $config->set('HTML.TargetNoreferrer', true);
        $config->set('HTML.Nofollow', true);
        $config->set('AutoFormat.RemoveEmpty', false);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('HTML.DefinitionID', 'pmm-'.$profile);
        $config->set('HTML.DefinitionRev', 1);

        return self::$purifiers[$profile] = new HTMLPurifier($config);
    }

    /** Quill 2 lists: <ol><li data-list="bullet|ordered|checked|unchecked"> → runs of <ul> and <ol>. */
    private static function normaliseLists(string $html): string
    {
        if (! str_contains($html, 'data-list')) {
            return $html;
        }
        [$doc, $root] = self::load($html);
        foreach (iterator_to_array($doc->getElementsByTagName('ol')) as $list) {
            /** @var DOMElement $list */
            $runs = [];
            foreach (iterator_to_array($list->childNodes) as $child) {
                if (! $child instanceof DOMElement || strtolower($child->tagName) !== 'li') {
                    continue;
                }
                $type = $child->getAttribute('data-list') === 'ordered' || $child->getAttribute('data-list') === '' ? 'ol' : 'ul';
                if ($runs === [] || end($runs)[0] !== $type) {
                    $runs[] = [$type, []];
                }
                $runs[count($runs) - 1][1][] = $child;
            }
            foreach ($runs as [$type, $items]) {
                $new = $doc->createElement($type);
                foreach ($items as $item) {
                    $item->removeAttribute('data-list');
                    $new->appendChild($item);
                }
                $list->parentNode?->insertBefore($new, $list);
            }
            $list->parentNode?->removeChild($list);
        }

        return self::save($doc, $root);
    }

    /** Help articles may show only screenshots uploaded to the Help media library. */
    private static function keepOwnImages(string $html): string
    {
        if (! str_contains($html, '<img')) {
            return $html;
        }
        [$doc, $root] = self::load($html);
        foreach (iterator_to_array($doc->getElementsByTagName('img')) as $img) {
            /** @var DOMElement $img */
            if (preg_match('#^(/[A-Za-z0-9._-]+)*/help/media/[0-9A-Za-z]{26}$#', $img->getAttribute('src')) !== 1) {
                $img->parentNode?->removeChild($img);
            }
        }

        return self::save($doc, $root);
    }

    /** @return array{0: DOMDocument, 1: DOMElement} */
    private static function load(string $html): array
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="pmm-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = (new DOMXPath($doc))->query('//div[@id="pmm-root"]')->item(0);

        return [$doc, $root instanceof DOMElement ? $root : $doc->createElement('div')];
    }

    private static function save(DOMDocument $doc, DOMElement $root): string
    {
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }
}
