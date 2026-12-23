<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Reduces the text of the editor to what a group mail may hold: paragraphs, line breaks, bold, lists and links. Every
 * other element is removed (its text stays), as are all attributes but the address of a link. Builds the plain text
 * version from the same input.
 */
final class HtmlSanitizer
{
    /** Elements whose content is dropped as well. */
    private const DROPPED = ['script', 'style', 'head', 'title', 'template', 'noscript', 'iframe', 'object', 'embed', 'svg', 'math'];

    /** Elements that start a new line in the plain text. */
    private const BLOCKS = ['p', 'div', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'table', 'tr'];

    /**
     * @param string $html The input.
     *
     * @return array{html: string, text: string} The cleaned HTML and the plain text.
     */
    public function clean(string $html): array
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);
        [$clean, $text] = $body === null ? ['', ''] : $this->children($body);

        return ['html' => trim($clean), 'text' => trim((string) preg_replace(["/[ \t]+\n/", "/\n{3,}/"], ["\n", "\n\n"], $text))];
    }

    /**
     * @param DOMNode $node A node.
     *
     * @return array{string, string} HTML and plain text of its children.
     */
    private function children(DOMNode $node): array
    {
        $html     = '';
        $text     = '';
        $position = 0;
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $value = (string) preg_replace('/[\s\x{00A0}]+/u', ' ', $child->textContent);
                $html .= htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
                $text .= $text === '' || str_ends_with($text, "\n") ? ltrim($value) : $value;
                continue;
            }
            if (!$child instanceof DOMElement || in_array(strtolower($child->nodeName), self::DROPPED, true)) {
                continue;
            }
            $name              = strtolower($child->nodeName);
            [$inner, $content] = $this->children($child);
            if (in_array($name, self::BLOCKS, true) && $text !== '' && !str_ends_with($text, "\n")) {
                $text .= "\n";
            }
            if ($name === 'br') {
                $html .= '<br>';
                $text .= "\n";
            } elseif ($name === 'b' || $name === 'strong') {
                $html .= "<strong>{$inner}</strong>";
                $text .= $content;
            } elseif ($name === 'ul' || $name === 'ol') {
                $html .= "<{$name}>{$inner}</{$name}>";
                $text .= $content;
            } elseif ($name === 'li') {
                $html .= "<li>{$inner}</li>";
                $text .= ($node->nodeName === 'ol' ? ++$position . '. ' : '- ') . trim($content) . "\n";
            } elseif ($name === 'p' || $name === 'div') {
                // A wrapper around other blocks would give nested paragraphs.
                $html .= preg_match('#<(p|ul|ol)>#', $inner) === 1 ? $inner : "<p>{$inner}</p>";
                $text .= str_ends_with($content, "\n") ? $content : $content . "\n";
            } elseif ($name === 'a') {
                $href = trim($child->getAttribute('href'));
                if (preg_match('#^(https?://|mailto:)[^\s<>"]+$#i', $href) !== 1) {
                    $html .= $inner;
                    $text .= $content;
                    continue;
                }
                $html .= '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . "\">{$inner}</a>";
                $plain = preg_replace('#^mailto:#i', '', $href);
                $text .= trim($content) === $plain || trim($content) === $href ? $content : "{$content} ({$plain})";
            } else {
                $html .= $inner;
                $text .= $content;
            }
        }

        return [$html, $text];
    }
}
