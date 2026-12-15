<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Pdf;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Pdf\PdfInfo;
use SeoAudit\Core\Pdf\PdfInfoReader;

final class PdfInfoReaderTest extends TestCase
{
    private static function read(string $name): PdfInfo
    {
        $bytes = file_get_contents(__DIR__ . '/../../fixtures/pdf/' . $name);
        self::assertIsString($bytes);

        return PdfInfoReader::fromBytes($bytes);
    }

    public function testInfoDictionaryTitle(): void
    {
        $i = self::read('with-info-title.pdf');
        self::assertSame('Packungsbeilage', $i->title);
        self::assertSame(PdfInfo::OK, $i->status);
    }

    public function testUtf16BeTitleWithBom(): void
    {
        self::assertSame('Größe', self::read('with-utf16-title.pdf')->title);
    }

    public function testXmpTitleWithEntity(): void
    {
        self::assertSame('Datenblatt & Hinweise', self::read('with-xmp-title.pdf')->title);
    }

    public function testInfoInCompressedObjectStream(): void
    {
        $i = self::read('with-objstm-title.pdf');
        self::assertSame('Objektstrom (komprimiert)', $i->title);
        self::assertSame(PdfInfo::OK, $i->status);
    }

    public function testEmptyTitleIsNull(): void
    {
        $i = self::read('no-title.pdf');
        self::assertNull($i->title);
        self::assertSame(PdfInfo::OK, $i->status);
    }

    public function testEncrypted(): void
    {
        $i = self::read('encrypted-marker.pdf');
        self::assertSame(PdfInfo::ENCRYPTED, $i->status);
        self::assertNull($i->title);
    }

    public function testGarbageIsUnreadableWithoutWarnings(): void
    {
        $i = self::read('garbage.pdf');
        self::assertSame(PdfInfo::UNREADABLE, $i->status);
        self::assertNull($i->title);
    }

    public function testBrokenDeflateStreamDoesNotWarn(): void
    {
        $pdf = "%PDF-1.5\n1 0 obj\n<< /Type /ObjStm /N 1 /First 4 /Filter /FlateDecode /Length 5 >>\nstream\nXXXXX\nendstream\nendobj\ntrailer\n<< /Info 7 0 R >>\n%%EOF";
        $i = PdfInfoReader::fromBytes($pdf);
        self::assertSame(PdfInfo::OK, $i->status);
        self::assertNull($i->title);
    }

    public function testTruncatedAndEmptyInput(): void
    {
        self::assertSame(PdfInfo::UNREADABLE, PdfInfoReader::fromBytes('')->status);
        $i = PdfInfoReader::fromBytes("%PDF-1.4\n5 0 obj\n<< /Title (offen");
        self::assertNull($i->title);
    }

    public function testLiteralEscapesAndNestedParentheses(): void
    {
        $pdf = <<<'PDF'
        %PDF-1.4
        5 0 obj
        << /Title (A \(B (C)\) \101\n\\) >>
        endobj
        trailer
        << /Info 5 0 R >>
        PDF;
        self::assertSame("A (B (C)) A\n\\", PdfInfoReader::fromBytes($pdf)->title);
    }

    public function testPdfDocEncodingFallsBackToLatin1(): void
    {
        $pdf = "%PDF-1.4\n5 0 obj\n<< /Title (Gr\xF6\xDFe) >>\nendobj\ntrailer\n<< /Info 5 0 R >>";
        self::assertSame('Größe', PdfInfoReader::fromBytes($pdf)->title);
    }

    public function testDocumentXmpWinsOverEmbeddedAssetXmp(): void
    {
        self::assertSame('Dokumenttitel', self::read('with-embedded-xmp.pdf')->title);
    }

    public function testUnreferencedXmpIsIgnored(): void
    {
        $xmp = '<dc:title><rdf:Alt><rdf:li>Logo</rdf:li></rdf:Alt></dc:title>';
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n2 0 obj\n<< /Length 0 >>\nstream\n$xmp\nendstream\nendobj\ntrailer\n<< /Root 1 0 R >>";
        self::assertNull(PdfInfoReader::fromBytes($pdf)->title);
    }

    public function testInfoTitleBeatsXmp(): void
    {
        $x = '<dc:title><rdf:Alt><rdf:li>Aus XMP</rdf:li></rdf:Alt></dc:title>';
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Metadata 2 0 R >>\nendobj\n2 0 obj\n<< /Length 0 >>\nstream\n$x\nendstream\nendobj\n3 0 obj\n<< /Title (Aus Info) >>\nendobj\ntrailer\n<< /Root 1 0 R /Info 3 0 R >>";
        self::assertSame('Aus Info', PdfInfoReader::fromBytes($pdf)->title);
    }

    public function testSelfClosingListItemDoesNotSwallowNext(): void
    {
        $x = '<dc:title><rdf:Alt><rdf:li xml:lang="en"/><rdf:li xml:lang="de">Deutsch</rdf:li></rdf:Alt></dc:title>';
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Metadata 2 0 R >>\nendobj\n2 0 obj\n<< /Length 0 >>\nstream\n$x\nendstream\nendobj\ntrailer\n<< /Root 1 0 R >>";
        self::assertSame('Deutsch', PdfInfoReader::fromBytes($pdf)->title);
    }

    public function testIndirectTitle(): void
    {
        $pdf = "%PDF-1.4\n5 0 obj\n<< /Title 6 0 R >>\nendobj\n6 0 obj\n(Indirekt)\nendobj\ntrailer\n<< /Info 5 0 R >>";
        self::assertSame('Indirekt', PdfInfoReader::fromBytes($pdf)->title);
        $broken = "%PDF-1.4\n5 0 obj\n<< /Title 9 0 R >>\nendobj\ntrailer\n<< /Info 5 0 R >>";
        self::assertSame(PdfInfo::UNREADABLE, PdfInfoReader::fromBytes($broken)->status);
    }

    public function testHostileObjectStreamHeaderStaysWithinMemory(): void
    {
        // /First weist auf 8 MB entpackte Zahlen: der Kopf wird auf 24 Bytes je Objekt begrenzt.
        $data = str_repeat('1 2 ', 2_000_000);
        $z = gzcompress($data, 9);
        $pdf = "%PDF-1.5\n9 0 obj\n<< /Type /ObjStm /N 1 /First 8000000 /Filter /FlateDecode /Length " . strlen($z) . " >>\nstream\n" . $z . "\nendstream\nendobj\ntrailer\n<< /Info 7 0 R >>";
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $i = PdfInfoReader::fromBytes($pdf);
        self::assertNull($i->title);
        self::assertLessThan(60_000_000, memory_get_peak_usage() - $before);
    }

    public function testManyObjectMarkersDoNotExhaustMemory(): void
    {
        $pdf = "%PDF-1.4\n" . str_repeat('5 0 obj ', 400_000) . "\ntrailer\n<< /Info 5 0 R >>";
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $i = PdfInfoReader::fromBytes($pdf);
        self::assertContains($i->status, [PdfInfo::OK, PdfInfo::UNREADABLE]);
        self::assertLessThan(60_000_000, memory_get_peak_usage() - $before);
    }

    public function testObjectStreamBudgetExhaustionIsUnreadable(): void
    {
        $z = gzcompress(str_repeat('0', 3_000_000));
        $pdf = "%PDF-1.5\n";
        for ($k = 1; $k <= 4; $k++) {
            $pdf .= "$k 0 obj\n<< /Type /ObjStm /N 1 /First 4 /Filter /FlateDecode /Length " . strlen($z) . " >>\nstream\n" . $z . "\nendstream\nendobj\n";
        }
        $pdf .= "trailer\n<< /Info 77 0 R >>";
        self::assertSame(PdfInfo::UNREADABLE, PdfInfoReader::fromBytes($pdf)->status);
    }
}
