<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Check;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Check\StructuredTypes;
use SeoAudit\Core\Html\Document;

final class StructuredTypesTest extends TestCase
{
    private static function doc(string $head, string $body = ''): Document
    {
        return Document::fromHtml('<!doctype html><html><head>' . $head . '</head><body>' . $body . '</body></html>');
    }

    private static function ld(string $json): string
    {
        return '<script type="application/ld+json">' . $json . '</script>';
    }

    public function testNestedVideoObjectIsFound(): void
    {
        $present = StructuredTypes::present(self::doc(self::ld('{"@type":"WebPage","video":{"@type":"VideoObject"}}')));
        self::assertContains('VideoObject', $present);
        self::assertContains('WebPage', $present);
    }

    public function testGraphAndListAreFound(): void
    {
        self::assertContains('BreadcrumbList', StructuredTypes::present(self::doc(self::ld('{"@graph":[{"@type":"BreadcrumbList"}]}'))));
        self::assertContains('BreadcrumbList', StructuredTypes::present(self::doc(self::ld('[{"@type":"BreadcrumbList"}]'))));
    }

    public function testMicrodataIsFound(): void
    {
        $doc = self::doc('', '<ol itemscope itemtype="https://schema.org/BreadcrumbList"></ol>');
        self::assertContains('BreadcrumbList', StructuredTypes::present($doc));
    }

    public function testMultipleMicrodataTypesAreSplit(): void
    {
        $doc = self::doc('', '<div itemscope itemtype="https://schema.org/Organization http://schema.org/LocalBusiness"></div>');
        $present = StructuredTypes::present($doc);
        self::assertContains('Organization', $present);
        self::assertContains('LocalBusiness', $present);
    }

    public function testInvalidBlockIsIgnored(): void
    {
        self::assertSame([], StructuredTypes::present(self::doc(self::ld('{"@type": '))));
    }

    public function testHasMatchesExactTypes(): void
    {
        self::assertTrue(StructuredTypes::has(['VideoObject'], ['VideoObject']));
        self::assertFalse(StructuredTypes::has(['Organization'], ['Person']));
    }

    public function testStarMeansSuffixMatch(): void
    {
        self::assertTrue(StructuredTypes::has(['MedicalOrganization'], ['*Organization']));
        self::assertTrue(StructuredTypes::has(['MusicEvent'], ['*Event']));
        self::assertFalse(StructuredTypes::has(['LocalBusiness'], ['*Organization']));
        self::assertTrue(StructuredTypes::has(['LocalBusiness'], ['*Organization', '*Business']));
    }
}
