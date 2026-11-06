<?php

namespace App\Support\Mailbox;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Decides whether an already sanitized HTML email is simple enough to be
 * shown inline in the page at its natural height (only text-level markup:
 * no images, tables, styles or layout), and if so returns it with every
 * attribute removed except link targets, split into what the sender wrote
 * and the quoted history ("gmail_quote", Outlook reply blocks, blockquotes)
 * that goes behind a "..." toggle. Anything richer returns null and stays
 * in the sandboxed frame.
 */
final class SimpleEmailBody
{
    private const TEXT_TAGS = [
        'a', 'abbr', 'b', 'blockquote', 'br', 'cite', 'code', 'dd', 'del', 'div', 'dl', 'dt', 'em', 'h1', 'h2', 'h3',
        'h4', 'h5', 'h6', 'hr', 'i', 'ins', 'li', 'ol', 'p', 'pre', 'q', 's', 'small', 'span', 'strike', 'strong',
        'sub', 'sup', 'u', 'ul',
    ];

    private const QUOTE_XPATH = "//*[contains(@class,'gmail_quote') or contains(@class,'gmail_extra') or contains(@class,'yahoo_quoted') or @id='divRplyFwdMsg' or @id='appendonsend' or self::blockquote]";

    /**
     * @return array{visible: string, quoted: string}|null
     */
    public static function from(string $sanitizedHtml): ?array
    {
        if (stripos($sanitizedHtml, '<style') !== false) {
            return null;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$sanitizedHtml.'</body></html>', LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);

        if (! $body instanceof DOMElement) {
            return null;
        }

        foreach ((new DOMXPath($document))->query('//body//*') ?: [] as $element) {
            if ($element instanceof DOMElement && ! in_array(strtolower($element->tagName), self::TEXT_TAGS, true)) {
                return null;
            }
        }

        $matches = (new DOMXPath($document))->query('//body'.self::QUOTE_XPATH);
        $quoteStart = $matches !== false ? $matches->item(0) : null;
        $quotedNodes = $quoteStart instanceof DOMElement ? self::fromHere($quoteStart, $body) : [];

        $quoted = '';

        foreach ($quotedNodes as $node) {
            self::stripAttributes($node);
            $quoted .= $document->saveHTML($node);
        }

        foreach ($quotedNodes as $node) {
            $node->parentNode?->removeChild($node);
        }

        self::stripAttributes($body);
        $visible = '';

        foreach ($body->childNodes as $child) {
            $visible .= $document->saveHTML($child);
        }

        if (trim(strip_tags($visible)) === '') {
            $visible = $quoted;
            $quoted = '';
        }

        $visible = self::verified(trim($visible));
        $quoted = self::verified(trim($quoted));

        return $visible === null || $quoted === null ? null : ['visible' => $visible, 'quoted' => $quoted];
    }

    /**
     * The last line of defence before the markup is printed unescaped in the
     * portal page: parse the result again and accept it only if every
     * element is a plain text tag, every attribute is a link's href, target
     * or rel, and every href is a portal link page address. Anything else
     * sends the email to the sandboxed frame instead.
     */
    private static function verified(string $html): ?string
    {
        if ($html === '') {
            return '';
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $linkPrefixes = [route('mailbox.link'), route('mailbox.link', absolute: false)];

        foreach ((new DOMXPath($document))->query('//body//node()') ?: [] as $node) {
            if ($node instanceof DOMElement) {
                if (! in_array(strtolower($node->tagName), self::TEXT_TAGS, true)) {
                    return null;
                }

                foreach ($node->attributes as $attribute) {
                    $name = strtolower($attribute->name);

                    if (! in_array($name, ['href', 'target', 'rel'], true) || strtolower($node->tagName) !== 'a') {
                        return null;
                    }

                    if ($name === 'href' && ! array_any($linkPrefixes, fn (string $prefix): bool => str_starts_with($attribute->value, $prefix.'?'))) {
                        return null;
                    }
                }
            } elseif ($node->nodeType !== XML_TEXT_NODE) {
                return null;
            }
        }

        return $html;
    }

    /**
     * The quote node and everything after it, climbing out of its wrappers.
     *
     * @return list<DOMNode>
     */
    private static function fromHere(DOMElement $start, DOMElement $body): array
    {
        $nodes = [];

        for ($node = $start; $node !== null; $node = $node->nextSibling) {
            $nodes[] = $node;
        }

        for ($parent = $start->parentNode; $parent !== null && $parent !== $body; $parent = $parent->parentNode) {
            for ($node = $parent->nextSibling; $node !== null; $node = $node->nextSibling) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    private static function stripAttributes(DOMNode $node): void
    {
        if (! $node instanceof DOMElement) {
            return;
        }

        $keep = strtolower($node->tagName) === 'a' ? ['href', 'target', 'rel'] : [];

        foreach (iterator_to_array($node->attributes) as $attribute) {
            if (! in_array(strtolower($attribute->name), $keep, true)) {
                $node->removeAttributeNode($attribute);
            }
        }

        foreach ($node->childNodes as $child) {
            self::stripAttributes($child);
        }
    }
}
