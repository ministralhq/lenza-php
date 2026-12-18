<?php

declare(strict_types=1);

namespace Lenza;

use Lenza\Exception\SignatureVerificationException;

/**
 * Webhook deliveries: Lenza-Signature is "t=<unix>,v1=<hex HMAC-SHA256 of "t.body" with the endpoint's secret>".
 */
final class Webhook
{
    /**
     * Checks a delivery and returns the event. Pass the RAW body (file_get_contents('php://input')), the
     * Lenza-Signature header and the endpoint's secret (whsec_…). During a secret rotation the header carries two v1
     * values; either one is accepted.
     *
     * @param int $tolerance seconds between the delivery's timestamp and now; 0 skips the check
     * @return array<string, mixed>
     *
     * @throws SignatureVerificationException
     */
    public static function verify(string $payload, ?string $header, string $secret, int $tolerance = 300, ?int $now = null): array
    {
        if ($header === null || $header === '') {
            throw new SignatureVerificationException('Cabeçalho Lenza-Signature ausente.');
        }
        if ($secret === '') {
            throw new SignatureVerificationException('Informe o segredo do endereço (whsec_…).');
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }
        if ($timestamp === null || $signatures === []) {
            throw new SignatureVerificationException('Cabeçalho Lenza-Signature em formato inválido.');
        }

        $now ??= time();
        if ($tolerance > 0 && abs($now - $timestamp) > $tolerance) {
            throw new SignatureVerificationException('Horário da entrega fora da tolerância.');
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        $ok = false;
        foreach ($signatures as $signature) {
            $ok = hash_equals($expected, $signature) || $ok;
        }
        if (!$ok) {
            throw new SignatureVerificationException('Assinatura não confere.');
        }

        $event = json_decode($payload, true);
        if (!is_array($event)) {
            throw new SignatureVerificationException('Corpo da entrega não é JSON.');
        }

        return $event;
    }

    /** The Lenza-Signature header for a body. Useful in your tests. */
    public static function sign(string $payload, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    }
}
