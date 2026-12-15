<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Readability;

use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\Text\SentenceSplitter;
use SeoAudit\Core\Text\Tokenizer;

/** Gemeinsame Textaufbereitung der Lesbarkeitsprüfungen. Zerlegt wird je Block, nie über Blockgrenzen. */
final class ReadabilityText
{
    /** Block-Tags, die als Fließtext zählen (Überschriften, th und figcaption nicht). */
    public const FLOW_TAGS = ['p', 'li', 'blockquote', 'td'];

    /** Sprachen, für die die Heuristiken (Sätze, Silben, Passiv) ausgelegt sind. */
    public static function supports(string $language): bool
    {
        return in_array(strtolower(substr($language, 0, 2)), ['de', 'en'], true);
    }

    /** @return list<string> Sätze aller Textblöcke im Hauptbereich, ohne Überschriften */
    public static function sentences(Document $doc, MainArea $main, string $language): array
    {
        return array_map(
            static fn (array $s): string => $s['text'],
            self::sentencesWithSlice($doc, $main, $language),
        );
    }

    /** @return list<array{text: string, slice: ?int}> Sätze wie in sentences(), je mit dem Slice ihres Blocks */
    public static function sentencesWithSlice(Document $doc, MainArea $main, string $language): array
    {
        $out = [];
        foreach ($doc->blocks($main->element) as $block) {
            if (preg_match('/^h[1-6]$/', $block['tag']) === 1) {
                continue;
            }
            foreach (SentenceSplitter::split($block['text'], $language) as $sentence) {
                $out[] = ['text' => $sentence, 'slice' => $block['slice']];
            }
        }

        return $out;
    }

    public static function wordCount(string $text): int
    {
        return count(Tokenizer::words($text));
    }

    /** Erste 80 Zeichen, bei Kürzung mit „…“. */
    public static function excerpt(string $text): string
    {
        $text = trim($text);

        return mb_strlen($text) > 80 ? rtrim(mb_substr($text, 0, 80)) . '…' : $text;
    }
}
