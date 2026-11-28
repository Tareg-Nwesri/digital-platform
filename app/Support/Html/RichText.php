<?php

namespace App\Support\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Server-side cleaning for rich text from the editor (LLD 10 §4): only the
 * tags the toolbar can produce survive, links are http(s) or mailto and
 * open safely. The client is never trusted to have done this.
 */
final class RichText
{
    private static ?HtmlSanitizer $sanitizer = null;

    public static function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        return self::sanitizer()->sanitize($html);
    }

    /**
     * Text typed or pasted into a plain text box, ready to show: blank lines
     * separate paragraphs, lines starting with "-" or "•" become a bullet
     * list, "1." or "1)" a numbered list, and a short line without closing
     * punctuation that opens a block becomes a heading. A list item that
     * starts with a short "Label:" gets the label in bold. Text that is
     * already HTML is only cleaned.
     */
    public static function fromText(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        if (preg_match('/<\/?(p|br|ul|ol|li|h[23]|strong|em|a)\b/i', $text) === 1) {
            return self::clean($text);
        }

        $blocks = preg_split('/\n\s*\n/', str_replace(["\r\n", "\r"], "\n", trim($text))) ?: [];

        return self::clean(implode('', array_map(self::block(...), $blocks)));
    }

    private static function block(string $block): string
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn (string $line): bool => $line !== ''));
        $html = '';

        if (count($lines) > 1 && self::isHeading($lines[0]) || count($lines) === 1 && self::isShout($lines[0])) {
            $html .= '<h3>'.self::escape(array_shift($lines)).'</h3>';
        }

        $list = null;
        $paragraph = [];

        $flushParagraph = function () use (&$paragraph, &$html): void {
            if ($paragraph !== []) {
                $html .= '<p>'.implode('<br>', array_map(self::escape(...), $paragraph)).'</p>';
                $paragraph = [];
            }
        };
        $closeList = function () use (&$list, &$html): void {
            if ($list !== null) {
                $html .= "</{$list}>";
                $list = null;
            }
        };

        foreach ($lines as $line) {
            $kind = match (true) {
                preg_match('/^[-•*–]\s+(.+)$/u', $line, $match) === 1 => 'ul',
                preg_match('/^\d{1,2}[.)]\s+(.+)$/u', $line, $match) === 1 => 'ol',
                default => null,
            };

            if ($kind === null) {
                $closeList();
                $paragraph[] = $line;

                continue;
            }

            $flushParagraph();

            if ($list !== $kind) {
                $closeList();
                $html .= "<{$kind}>";
                $list = $kind;
            }

            $html .= '<li>'.self::listItem($match[1]).'</li>';
        }

        $flushParagraph();
        $closeList();

        return $html;
    }

    private static function listItem(string $text): string
    {
        if (preg_match('/^([^:：]{1,32})[:：]\s+(.+)$/u', $text, $match) === 1) {
            return '<strong>'.self::escape($match[1]).'</strong>: '.self::escape($match[2]);
        }

        return self::escape($text);
    }

    /**
     * A short line that does not end like a sentence.
     */
    private static function isHeading(string $line): bool
    {
        return mb_strlen($line) <= 60
            && preg_match('/^([-•*–]|\d{1,2}[.)])\s/u', $line) !== 1
            && preg_match('/[.!?؟،,;]$/u', $line) !== 1;
    }

    /**
     * A short line on its own written in capitals, like "KEY RULES".
     */
    private static function isShout(string $line): bool
    {
        return self::isHeading($line) && preg_match('/\p{Lu}/u', $line) === 1 && mb_strtoupper($line) === $line;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowElement('p')
                ->allowElement('br')
                ->allowElement('h2')
                ->allowElement('h3')
                ->allowElement('strong')
                ->allowElement('b')
                ->allowElement('em')
                ->allowElement('i')
                ->allowElement('s')
                ->allowElement('ul')
                ->allowElement('ol')
                ->allowElement('li')
                ->allowElement('blockquote')
                ->allowElement('code')
                ->allowElement('pre')
                ->allowElement('hr')
                ->allowElement('a', ['href', 'title'])
                ->allowLinkSchemes(['http', 'https', 'mailto'])
                ->forceAttribute('a', 'rel', 'noopener noreferrer')
                ->forceAttribute('a', 'target', '_blank')
                ->withMaxInputLength(200_000),
        );
    }
}
