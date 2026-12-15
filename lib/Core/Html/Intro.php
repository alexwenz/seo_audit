<?php

declare(strict_types=1);

namespace SeoAudit\Core\Html;

/** Die einleitenden Absätze einer Seite. Gemeinsame Regel für AnswerFirstCheck und die Description-Entwürfe. */
final class Intro
{
    /**
     * Die ersten drei p-Blöcke nach der H1 im Hauptbereich. Steht die H1 außerhalb (Hero), zählen die
     * ersten drei im Hauptbereich; nie Footer, Aside oder Consent. Ohne H1 die ersten drei im Hauptbereich.
     *
     * @return list<array{text: string, slice: ?int}>
     */
    public static function candidates(Document $doc, MainArea $main): array
    {
        $blocks = $doc->blocks($main->element);
        $hasH1 = false;
        foreach ($blocks as $block) {
            if ($block['tag'] === 'h1') {
                $hasH1 = true;
                break;
            }
        }
        $seen = !$hasH1;
        $out = [];
        foreach ($blocks as $block) {
            if ($block['tag'] === 'h1') {
                $seen = true;
            } elseif ($seen && $block['tag'] === 'p' && $block['text'] !== '') {
                $out[] = ['text' => $block['text'], 'slice' => $block['slice']];
                if (count($out) === 3) {
                    break;
                }
            }
        }

        return $out;
    }
}
