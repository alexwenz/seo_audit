<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\Token;

final class TokenTest extends TestCase
{
    private const NOW = 1_800_000_000;
    private const SECRET = 'geheim-geheim-geheim-geheim-geheim-1234';
    private const ORIGIN = 'https://x.local';

    public function testValid(): void
    {
        $t = new Token(self::SECRET);
        $token = $t->create(self::ORIGIN, '/a/', 300, self::NOW);
        $this->assertMatchesRegularExpression('/^1800000300\.[0-9a-f]{64}$/', $token);
        $this->assertTrue($t->verify($token, self::ORIGIN, '/a/', self::NOW + 10));
    }

    public function testTokenBoundToPath(): void
    {
        $t = new Token(self::SECRET);
        $token = $t->create(self::ORIGIN, '/a/', 300, self::NOW);
        $this->assertFalse($t->verify($token, self::ORIGIN, '/b/', self::NOW));
        $this->assertFalse($t->verify($token, self::ORIGIN, '/a', self::NOW));
    }

    public function testTokenBoundToOrigin(): void
    {
        $t = new Token(self::SECRET);
        $token = $t->create(self::ORIGIN, '/a/', 300, self::NOW);
        $this->assertFalse($t->verify($token, 'https://www.x.de', '/a/', self::NOW));
    }

    public function testTokenBoundToDomain(): void
    {
        $t = new Token(self::SECRET);
        $token = $t->create(self::ORIGIN, '/a/', 300, self::NOW, 'https://www.y.de');
        $this->assertTrue($t->verify($token, self::ORIGIN, '/a/', self::NOW, 'https://www.y.de'));
        $this->assertFalse($t->verify($token, self::ORIGIN, '/a/', self::NOW, 'https://www.z.de'));
        $this->assertFalse($t->verify($token, self::ORIGIN, '/a/', self::NOW));
        // Ein Token ohne Domain lässt sich nicht nachträglich auf eine Domain umbiegen.
        $this->assertFalse($t->verify($t->create(self::ORIGIN, '/a/', 300, self::NOW), self::ORIGIN, '/a/', self::NOW, 'https://www.y.de'));
    }

    public function testPathNormalisation(): void
    {
        $t = new Token(self::SECRET);
        $token = $t->create(self::ORIGIN, '/produkte/%C3%A4/?x=1', 300, self::NOW);
        $this->assertTrue($t->verify($token, self::ORIGIN, '/produkte/ä/', self::NOW));
        $this->assertTrue($t->verify($token, self::ORIGIN, '/produkte/%C3%A4/#frag', self::NOW));
        $this->assertSame('/', Token::normalizePath(''));
        $this->assertSame('/', Token::normalizePath('?x=1'));
        $this->assertTrue($t->verify($t->create(self::ORIGIN, '', 300, self::NOW), self::ORIGIN, '/', self::NOW));
    }

    public function testExpired(): void
    {
        $t = new Token(self::SECRET);
        $token = $t->create(self::ORIGIN, '/a/', 300, self::NOW);
        $this->assertFalse($t->verify($token, self::ORIGIN, '/a/', self::NOW + 301));
    }

    public function testExpEqualsNowIsValid(): void
    {
        $t = new Token(self::SECRET);
        $token = $t->create(self::ORIGIN, '/a/', 300, self::NOW);
        $this->assertTrue($t->verify($token, self::ORIGIN, '/a/', self::NOW + 300));
    }

    public function testWrongSecret(): void
    {
        $token = (new Token(self::SECRET))->create(self::ORIGIN, '/a/', 300, self::NOW);
        $this->assertFalse((new Token(self::SECRET . 'x'))->verify($token, self::ORIGIN, '/a/', self::NOW));
    }

    public function testTampered(): void
    {
        $t = new Token(self::SECRET);
        $token = $t->create(self::ORIGIN, '/a/', 300, self::NOW);
        $last = substr($token, -1);
        $tampered = substr($token, 0, -1) . ('0' === $last ? '1' : '0');
        $this->assertFalse($t->verify($tampered, self::ORIGIN, '/a/', self::NOW));
        $parts = explode('.', $token);
        $parts[0] = (string) (self::NOW + 400);
        $this->assertFalse($t->verify(implode('.', $parts), self::ORIGIN, '/a/', self::NOW));
    }

    public function testGarbage(): void
    {
        $t = new Token(self::SECRET);
        foreach (['', 'a.b', '1.2', '1.zz', '-1.' . str_repeat('a', 64), "1.\n", '1.2.3.' . str_repeat('a', 64)] as $g) {
            $this->assertFalse($t->verify($g, self::ORIGIN, '/a/', self::NOW));
        }
    }

    public function testLeadingZeroReencoding(): void
    {
        $t = new Token(self::SECRET);
        $exp = self::NOW + 100;
        $sig = hash_hmac('sha256', self::ORIGIN . "\n/a/\n" . $exp, self::SECRET);
        $this->assertTrue($t->verify($exp . '.' . $sig, self::ORIGIN, '/a/', self::NOW));
        $this->assertFalse($t->verify('0' . $exp . '.' . $sig, self::ORIGIN, '/a/', self::NOW));
        $sig0 = hash_hmac('sha256', self::ORIGIN . "\n/a/\n0" . $exp, self::SECRET);
        $this->assertFalse($t->verify('0' . $exp . '.' . $sig0, self::ORIGIN, '/a/', self::NOW));
    }

    public function testExpBeyondMaxTtl(): void
    {
        $t = new Token(self::SECRET);
        $exp = self::NOW + Token::MAX_TTL + 1;
        $sig = hash_hmac('sha256', self::ORIGIN . "\n/a/\n" . $exp, self::SECRET);
        $this->assertFalse($t->verify($exp . '.' . $sig, self::ORIGIN, '/a/', self::NOW));
        $exp = self::NOW + Token::MAX_TTL;
        $sig = hash_hmac('sha256', self::ORIGIN . "\n/a/\n" . $exp, self::SECRET);
        $this->assertTrue($t->verify($exp . '.' . $sig, self::ORIGIN, '/a/', self::NOW));
    }

    public function testTtlCappedAtMax(): void
    {
        $t = new Token(self::SECRET);
        foreach ([0, Token::MAX_TTL + 1] as $ttl) {
            try {
                $t->create(self::ORIGIN, '/a/', $ttl, self::NOW);
                $this->fail('Exception erwartet für TTL ' . $ttl);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertTrue($t->verify($t->create(self::ORIGIN, '/a/', Token::MAX_TTL, self::NOW), self::ORIGIN, '/a/', self::NOW));
    }

    public function testShortSecret(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Token(str_repeat('a', 31));
    }
}
