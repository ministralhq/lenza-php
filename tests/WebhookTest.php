<?php

declare(strict_types=1);

namespace Lenza\Tests;

use Lenza\Exception\SignatureVerificationException;
use Lenza\Webhook;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const NOW = 1766000000;

    private static function body(): string
    {
        return json_encode(['id' => 'evt_123', 'type' => 'envelope.completed', 'livemode' => false, 'data' => ['object' => ['id' => 'k3Jd']]]);
    }

    private static function header(int $t = self::NOW, string $secret = self::SECRET, ?string $body = null): string
    {
        return "t={$t},v1=" . hash_hmac('sha256', $t . '.' . ($body ?? self::body()), $secret);
    }

    public function test_accepts_a_good_signature(): void
    {
        $event = Webhook::verify(self::body(), self::header(), self::SECRET, 300, self::NOW);
        $this->assertSame('envelope.completed', $event['type']);
    }

    public function test_sign_matches(): void
    {
        $this->assertSame(self::header(), Webhook::sign(self::body(), self::SECRET, self::NOW));
    }

    public function test_accepts_either_signature_during_rotation(): void
    {
        $header = self::header(self::NOW, 'whsec_old') . ',' . explode(',', self::header())[1];
        $this->assertSame('evt_123', Webhook::verify(self::body(), $header, self::SECRET, 300, self::NOW)['id']);
    }

    /** @return iterable<string, array{string, ?string, string}> */
    public static function bad(): iterable
    {
        yield 'changed body' => [self::body() . ' ', self::header(), self::SECRET];
        yield 'wrong secret' => [self::body(), self::header(), 'whsec_other'];
        yield 'too old' => [self::body(), self::header(self::NOW - 301), self::SECRET];
        yield 'no header' => [self::body(), null, self::SECRET];
        yield 'garbage' => [self::body(), 'garbage', self::SECRET];
    }

    /** @dataProvider bad */
    #[\PHPUnit\Framework\Attributes\DataProvider('bad')]
    public function test_rejects(string $body, ?string $header, string $secret): void
    {
        $this->expectException(SignatureVerificationException::class);
        Webhook::verify($body, $header, $secret, 300, self::NOW);
    }

    public function test_zero_tolerance_skips_the_clock(): void
    {
        $this->assertNotEmpty(Webhook::verify(self::body(), self::header(self::NOW - 99999), self::SECRET, 0, self::NOW));
    }
}
