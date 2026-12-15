<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Text;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Text\PassiveDetector;

final class PassiveDetectorTest extends TestCase
{
    public function testGermanPassive(): void
    {
        self::assertTrue(PassiveDetector::isPassive('Die Tabletten werden täglich eingenommen.', 'de'));
        self::assertTrue(PassiveDetector::isPassive('Der Wert wurde gemessen.', 'de'));
        self::assertTrue(PassiveDetector::isPassive('Die Dosis wird angepasst.', 'de'));
        self::assertTrue(PassiveDetector::isPassive('Das Produkt wird kontrolliert.', 'de'));
        self::assertTrue(PassiveDetector::isPassive('Der Test wird verbessert.', 'de'));
        self::assertTrue(PassiveDetector::isPassive('Die Daten werden verschlüsselt übertragen.', 'de'));
    }

    public function testGermanNotPassive(): void
    {
        self::assertFalse(PassiveDetector::isPassive('Das wird gut.', 'de'));
        self::assertFalse(PassiveDetector::isPassive('Wir würden gern helfen.', 'de'));
        self::assertFalse(PassiveDetector::isPassive('Es wird regnen.', 'de'));
        self::assertFalse(PassiveDetector::isPassive('Er hat es gemacht.', 'de'));
        foreach ([
            'Die Gesundheit wird besser.',
            'Das Gewicht wird sinken.',
            'Die Verfügbarkeit wird steigen.',
            'Wir werden gewinnen.',
            'Wir werden gehen.',
            'Wir werden geben.',
            'Wir werden bereit sein.',
            'Das Gerät wird morgen kommen.',
        ] as $s) {
            self::assertFalse(PassiveDetector::isPassive($s, 'de'), $s);
        }
    }

    public function testEnglish(): void
    {
        self::assertTrue(PassiveDetector::isPassive('The tablet is taken daily.', 'en'));
        self::assertTrue(PassiveDetector::isPassive('The test was clearly improved.', 'en'));
        self::assertFalse(PassiveDetector::isPassive('She takes it daily.', 'en'));
    }

    public function testOtherLanguage(): void
    {
        self::assertFalse(PassiveDetector::isPassive('Le test est fait.', 'fr'));
    }
}
