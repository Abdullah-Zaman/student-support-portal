<?php

namespace App\Support\Mailbox;

use Closure;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allow-list HTML sanitizer for received emails. Anything not listed is
 * removed (dangerous elements with their content, unknown ones unwrapped),
 * every attribute not listed is dropped, remote images are held back unless
 * the user asked for them, and links are rewritten through the link guard.
 * Nothing is fetched, proxied or stored.
 */
class EmailHtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'a', 'abbr', 'b', 'blockquote', 'br', 'caption', 'center', 'cite', 'code', 'col', 'colgroup', 'dd', 'del', 'div',
        'dl', 'dt', 'em', 'font', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'img', 'ins', 'li', 'ol', 'p', 'pre',
        'q', 's', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead',
        'tr', 'u', 'ul',
    ];

    private const REMOVE_WITH_CONTENT = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button',
        'select', 'textarea', 'option', 'link', 'meta', 'base', 'svg', 'math', 'audio', 'video', 'source', 'track',
        'canvas', 'template', 'noscript', 'head', 'title', 'xml',
    ];

    private const GLOBAL_ATTRIBUTES = ['title', 'dir', 'lang', 'align', 'valign', 'width', 'height', 'bgcolor', 'color', 'class', 'id', 'style', 'role', 'nowrap'];

    private const TAG_ATTRIBUTES = [
        'a' => ['href'],
        'img' => ['src', 'alt'],
        'font' => ['size', 'face'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan'],
        'table' => ['border', 'cellpadding', 'cellspacing'],
        'ol' => ['start', 'type'],
        'col' => ['span'],
        'colgroup' => ['span'],
    ];

    private int $blockedImages = 0;

    private EmailCssSanitizer $css;

    private bool $loadImages = false;

    /**
     * @param  Closure(string): string|null  $linkUrl  turns a checked link into the portal URL that shows the interstitial
     */
    public function __construct(private ?Closure $linkUrl = null) {}

    public function sanitize(string $html, bool $loadImages = false): SanitizedEmailHtml
    {
        $this->blockedImages = 0;
        $this->css = new EmailCssSanitizer;
        $this->loadImages = $loadImages;

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',
            LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $stylesheet = '';

        foreach (iterator_to_array($document->getElementsByTagName('style')) as $style) {
            $stylesheet .= $this->css->sanitizeStylesheet($style->textContent, $loadImages)."\n";
            $style->parentNode?->removeChild($style);
        }

        $body = $document->getElementsByTagName('body')->item(0);
        $clean = trim($stylesheet) !== '' ? '<style>'.$stylesheet.'</style>' : '';

        if ($body instanceof DOMElement) {
            $this->cleanChildren($body, $loadImages);

            foreach ($body->childNodes as $child) {
                $clean .= $document->saveHTML($child);
            }
        }

        return new SanitizedEmailHtml($clean, $this->blockedImages + $this->css->blockedUrls);
    }

    private function cleanChildren(DOMNode $parent, bool $loadImages): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                if ($child->nodeType !== XML_TEXT_NODE) {
                    $parent->removeChild($child);
                }

                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::REMOVE_WITH_CONTENT, true)) {
                $parent->removeChild($child);

                continue;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                $this->cleanChildren($child, $loadImages);

                while ($child->firstChild !== null) {
                    $parent->insertBefore($child->firstChild, $child);
                }

                $parent->removeChild($child);

                continue;
            }

            $this->cleanAttributes($child, $tag);

            if ($tag === 'img' && ! $this->cleanImage($child, $loadImages)) {
                $parent->removeChild($child);

                continue;
            }

            if ($tag === 'a') {
                $this->cleanLink($child);
            }

            $this->cleanChildren($child, $loadImages);
        }
    }

    private function cleanAttributes(DOMElement $element, string $tag): void
    {
        $allowed = [...self::GLOBAL_ATTRIBUTES, ...(self::TAG_ATTRIBUTES[$tag] ?? [])];

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);

            if (! in_array($name, $allowed, true)) {
                $element->removeAttributeNode($attribute);
            } elseif ($name === 'style') {
                $style = $this->css->sanitizeDeclarations($attribute->value, $this->loadImages);

                $style === '' ? $element->removeAttribute('style') : $element->setAttribute('style', $style);
            }
        }
    }

    /**
     * Keep only inline raster images, or remote http(s) images when the user
     * chose to load them. Returns false when the image must go.
     */
    private function cleanImage(DOMElement $image, bool $loadImages): bool
    {
        $source = trim($this->stripControlCharacters($image->getAttribute('src')));

        if (preg_match('#^data:image/(png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=]+$#i', $source) === 1) {
            return true;
        }

        if (preg_match('#^https?://#i', $source) !== 1) {
            return false;
        }

        if (! $loadImages) {
            $this->blockedImages++;

            return false;
        }

        $image->setAttribute('src', $source);
        $image->setAttribute('referrerpolicy', 'no-referrer');
        $image->setAttribute('loading', 'lazy');

        return true;
    }

    private function cleanLink(DOMElement $link): void
    {
        $target = $this->linkTarget($link->getAttribute('href'));

        $link->removeAttribute('href');

        if ($target === null) {
            return;
        }

        $link->setAttribute('href', $this->linkUrl !== null ? ($this->linkUrl)($target) : $target);
        $link->setAttribute('target', '_blank');
        $link->setAttribute('rel', 'noopener noreferrer nofollow');
    }

    /**
     * The link's address when it is http, https or mailto, else null.
     */
    private function linkTarget(string $href): ?string
    {
        $href = trim($this->stripControlCharacters($href));

        if (preg_match('#^(https?://[^\s\\\\]+|mailto:[^\s\\\\]+)$#i', $href) !== 1) {
            return null;
        }

        return strlen($href) > 2000 ? null : $href;
    }

    private function stripControlCharacters(string $value): string
    {
        return (string) preg_replace('/[\x00-\x20\x7F]+/', ' ', $value);
    }
}
