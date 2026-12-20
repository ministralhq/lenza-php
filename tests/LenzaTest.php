<?php

declare(strict_types=1);

namespace Lenza\Tests;

use Lenza\Exception\AuthenticationException;
use Lenza\Exception\ConflictException;
use Lenza\Exception\ConnectionException;
use Lenza\Exception\LenzaException;
use Lenza\Exception\NotFoundException;
use Lenza\Exception\PermissionException;
use Lenza\Exception\RateLimitException;
use Lenza\Exception\ServerException;
use Lenza\Exception\ValidationException;
use Lenza\File;
use Lenza\Lenza;
use Lenza\Page;
use PHPUnit\Framework\TestCase;

final class LenzaTest extends TestCase
{
    private const KEY = 'lz_test_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /** @var list<float> */
    private array $slept = [];

    private function lenza(FakeTransport $transport, array $options = []): Lenza
    {
        return new Lenza(self::KEY, $options + [
            'transport' => $transport,
            'sleep' => function (float $s): void {
                $this->slept[] = $s;
            },
        ]);
    }

    private static function page(array $data, bool $more = false, int $n = 1): array
    {
        return ['body' => ['data' => $data, 'meta' => ['page' => $n, 'per_page' => 25, 'total' => count($data), 'has_more' => $more]]];
    }

    public function test_sends_the_key_and_reads_json(): void
    {
        $t = new FakeTransport(['body' => ['object' => 'api_key', 'company' => ['name' => 'Estúdio Norte']]]);
        $me = $this->lenza($t)->me();

        $this->assertSame('Estúdio Norte', $me['company']['name']);
        $this->assertSame('GET', $t->calls[0]['method']);
        $this->assertSame('https://api.lenza.com.br/v1/me', $t->calls[0]['url']);
        $this->assertSame('Bearer ' . self::KEY, $t->calls[0]['headers']['Authorization']);
        $this->assertStringStartsWith('lenza-php/' . Lenza::VERSION, $t->calls[0]['headers']['User-Agent']);
        $this->assertArrayNotHasKey('Idempotency-Key', $t->calls[0]['headers']);
    }

    public function test_needs_a_key(): void
    {
        $saved = getenv('LENZA_API_KEY');
        putenv('LENZA_API_KEY');
        try {
            $this->expectException(LenzaException::class);
            new Lenza();
        } finally {
            if ($saved !== false) {
                putenv('LENZA_API_KEY=' . $saved);
            }
        }
    }

    public function test_reads_the_key_from_the_environment(): void
    {
        putenv('LENZA_API_KEY=' . self::KEY);
        $t = new FakeTransport(['body' => []]);
        (new Lenza(null, ['transport' => $t]))->me();
        putenv('LENZA_API_KEY');
        $this->assertSame('Bearer ' . self::KEY, $t->calls[0]['headers']['Authorization']);
    }

    public function test_list_builds_the_query_and_returns_a_page(): void
    {
        $t = new FakeTransport(self::page([['id' => 1, 'name' => 'Grupo Atlas']], true));
        $page = $this->lenza($t, ['base_url' => 'http://localhost:8000/v1/'])->clients->list(['status' => 'active', 'q' => 'Ana Souza', 'per_page' => 50]);

        $this->assertInstanceOf(Page::class, $page);
        $this->assertCount(1, $page);
        $this->assertTrue($page->hasMore());
        $this->assertSame('Grupo Atlas', $page->data[0]['name']);
        $this->assertSame('http://localhost:8000/v1/clients?status=active&q=Ana%20Souza&per_page=50', $t->calls[0]['url']);
    }

    public function test_writes_send_json_with_an_idempotency_key(): void
    {
        $t = new FakeTransport(['status' => 201, 'body' => ['id' => 7]]);
        $client = $this->lenza($t)->clients->create(['name' => 'Grupo Atlas', 'email' => 'financeiro@grupoatlas.example']);

        $this->assertSame(7, $client['id']);
        $this->assertSame('POST', $t->calls[0]['method']);
        $this->assertSame('application/json', $t->calls[0]['headers']['Content-Type']);
        $this->assertSame('{"name":"Grupo Atlas","email":"financeiro@grupoatlas.example"}', $t->calls[0]['body']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $t->calls[0]['headers']['Idempotency-Key']);
    }

    public function test_update_uses_patch(): void
    {
        $t = new FakeTransport(['body' => ['id' => 7]]);
        $this->lenza($t)->clients->update(7, ['phone' => '(11) 99999-0000']);
        $this->assertSame('PATCH', $t->calls[0]['method']);
        $this->assertSame('https://api.lenza.com.br/v1/clients/7', $t->calls[0]['url']);
    }

    public function test_retries_keep_the_same_idempotency_key(): void
    {
        $t = new FakeTransport(
            ['status' => 503, 'body' => ['message' => 'Fora do ar.'], 'headers' => ['Retry-After' => '2']],
            ['status' => 409, 'body' => ['code' => 'idempotency_in_progress', 'message' => 'Em andamento.']],
            ['body' => ['id' => 'x', 'status' => 'sent']],
        );
        $envelope = $this->lenza($t)->envelopes->send('x', ['idempotency_key' => 'envio-x-1']);

        $this->assertSame('sent', $envelope['status']);
        $this->assertCount(3, $t->calls);
        foreach ($t->calls as $call) {
            $this->assertSame('envio-x-1', $call['headers']['Idempotency-Key']);
        }
        $this->assertSame(2.0, $this->slept[0], 'honours Retry-After');
        $this->assertSame('https://api.lenza.com.br/v1/envelopes/x/send', $t->calls[0]['url']);
    }

    public function test_rate_limit_is_retried_then_thrown(): void
    {
        $t = new FakeTransport(['status' => 429, 'body' => ['code' => 'rate_limited', 'message' => 'Muitas requisições.'], 'headers' => ['Retry-After' => '7']]);
        try {
            $this->lenza($t, ['max_retries' => 1])->clients->list();
            $this->fail('expected RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertSame(429, $e->getStatus());
            $this->assertSame('rate_limited', $e->getErrorCode());
            $this->assertSame(7.0, $e->getRetryAfter());
        }
        $this->assertCount(2, $t->calls);
    }

    public function test_no_retries_when_max_retries_is_zero(): void
    {
        $t = new FakeTransport(['status' => 500, 'body' => ['message' => 'Erro.']]);
        $this->expectException(ServerException::class);
        try {
            $this->lenza($t, ['max_retries' => 0])->me();
        } finally {
            $this->assertCount(1, $t->calls);
        }
    }

    /** @return iterable<string, array{int, array<string, mixed>, class-string}> */
    public static function errors(): iterable
    {
        yield '401' => [401, ['code' => 'invalid_key', 'message' => 'Chave inválida.'], AuthenticationException::class];
        yield '403' => [403, ['code' => 'missing_scope', 'message' => 'Falta o escopo.'], PermissionException::class];
        yield '404' => [404, ['code' => 'not_found', 'message' => 'Não encontrado.'], NotFoundException::class];
        yield '409' => [409, ['code' => 'idempotency_key_reused', 'message' => 'Chave reutilizada.'], ConflictException::class];
        yield '422' => [422, ['message' => 'Confira os campos destacados.', 'errors' => ['email' => ['Informe um e-mail válido.']]], ValidationException::class];
    }

    /** @dataProvider errors */
    #[\PHPUnit\Framework\Attributes\DataProvider('errors')]
    public function test_errors_map_to_exceptions(int $status, array $body, string $class): void
    {
        $t = new FakeTransport(['status' => $status, 'body' => $body, 'headers' => ['X-Request-Id' => 'req_123']]);
        try {
            $this->lenza($t, ['max_retries' => 0])->clients->retrieve(1);
            $this->fail("expected {$class}");
        } catch (LenzaException $e) {
            $this->assertInstanceOf($class, $e);
            $this->assertSame($status, $e->getStatus());
            $this->assertSame($body['message'], $e->getMessage());
            $this->assertSame($body['code'] ?? null, $e->getErrorCode());
            $this->assertSame('req_123', $e->getRequestId());
            if ($e instanceof ValidationException) {
                $this->assertSame(['Informe um e-mail válido.'], $e->field('email'));
            }
        }
    }

    public function test_connection_failures_are_retried_then_thrown(): void
    {
        $t = FakeTransport::failing();
        $this->expectException(ConnectionException::class);
        try {
            $this->lenza($t, ['max_retries' => 2])->me();
        } finally {
            $this->assertCount(3, $t->calls);
            $this->assertCount(2, $this->slept);
        }
    }

    public function test_envelope_create_sends_multipart_in_bracket_notation(): void
    {
        $pdf = tempnam(sys_get_temp_dir(), 'lenza') . '.pdf';
        file_put_contents($pdf, '%PDF-1.4');
        $t = new FakeTransport(['status' => 201, 'body' => ['id' => 'k3Jd']]);
        $this->lenza($t)->envelopes->create([
            'file' => File::fromPath($pdf, 'contrato.pdf'),
            'name' => 'Contrato Estúdio Norte',
            'send' => false,
            'signers' => [['name' => 'Ana', 'email' => 'ana@estudionorte.example', 'authentications' => ['email_code']]],
        ]);
        unlink($pdf);

        $body = $t->calls[0]['body'];
        $this->assertIsArray($body);
        $this->assertArrayNotHasKey('Content-Type', $t->calls[0]['headers'], 'curl sets the multipart boundary');
        $this->assertInstanceOf(\CURLFile::class, $body['file']);
        $this->assertSame('contrato.pdf', $body['file']->getPostFilename());
        $this->assertSame('application/pdf', $body['file']->getMimeType());
        $this->assertSame('0', $body['send']);
        $this->assertSame('Ana', $body['signers[0][name]']);
        $this->assertSame('email_code', $body['signers[0][authentications][0]']);
    }

    public function test_file_from_string(): void
    {
        $file = File::fromString('%PDF', 'proposta.pdf');
        $this->assertSame('application/pdf', $file->mime);
        $t = new FakeTransport(['body' => []]);
        $this->lenza($t)->envelopes->create(['file' => $file, 'signers' => [['name' => 'Ana', 'email' => 'ana@estudionorte.example']]]);
        $this->assertSame($file, $t->calls[0]['body']['file']);
    }

    public function test_all_walks_every_page(): void
    {
        $t = new FakeTransport(self::page([['id' => 1], ['id' => 2]], true, 1), self::page([['id' => 3]], false, 2));
        $ids = [];
        foreach ($this->lenza($t)->clients->all(['per_page' => 2]) as $client) {
            $ids[] = $client['id'];
        }
        $this->assertSame([1, 2, 3], $ids);
        $this->assertSame('https://api.lenza.com.br/v1/clients?page=2&per_page=2', $t->calls[1]['url']);
    }

    public function test_paths_escape_ids_and_delete_uses_delete(): void
    {
        $t = new FakeTransport(['body' => ['id' => 3, 'deleted' => true]]);
        $lenza = $this->lenza($t);
        $lenza->webhookEndpoints->delete(3);
        $lenza->events->retrieve('evt_a/b');
        $lenza->envelopes->cancel('k3Jd', ['reason' => 'Proposta recusada']);
        $this->assertSame('DELETE', $t->calls[0]['method']);
        $this->assertSame('https://api.lenza.com.br/v1/webhook_endpoints/3', $t->calls[0]['url']);
        $this->assertSame('https://api.lenza.com.br/v1/events/evt_a%2Fb', $t->calls[1]['url']);
        $this->assertSame('{"reason":"Proposta recusada"}', $t->calls[2]['body']);
    }

    public function test_quotes_create_update_duplicate_send_link_and_delete(): void
    {
        $t = new FakeTransport(['status' => 201, 'body' => ['object' => 'quote', 'id' => 812]]);
        $quotes = $this->lenza($t)->quotes;
        $quote = $quotes->create([
            'client_id' => 311,
            'title' => 'Identidade visual',
            'items' => [['service_id' => 27], ['name' => 'Papelaria', 'unit_price_cents' => 45000]],
        ]);
        $quotes->update(812, ['discount_percent' => 10]);
        $quotes->send(812);
        $quotes->duplicate(812, ['client_id' => 412, 'title' => 'Identidade visual — Grupo Atlas']);
        $quotes->duplicate(812);
        $quotes->send(812, ['to' => 'ana@estudionorte.example']);
        $quotes->link(812);
        $quotes->delete(812);

        $this->assertSame(812, $quote['id']);
        $this->assertSame(
            ['POST /v1/quotes', 'PATCH /v1/quotes/812', 'POST /v1/quotes/812/send', 'POST /v1/quotes/812/duplicate', 'POST /v1/quotes/812/duplicate', 'POST /v1/quotes/812/send', 'POST /v1/quotes/812/link', 'DELETE /v1/quotes/812'],
            array_map(fn (array $c): string => $c['method'] . ' ' . parse_url($c['url'], PHP_URL_PATH), $t->calls),
        );
        $this->assertSame('{"client_id":311,"title":"Identidade visual","items":[{"service_id":27},{"name":"Papelaria","unit_price_cents":45000}]}', $t->calls[0]['body']);
        $this->assertSame('{"discount_percent":10}', $t->calls[1]['body']);
        $this->assertSame('{}', $t->calls[2]['body']);
        $this->assertSame('{"client_id":412,"title":"Identidade visual — Grupo Atlas"}', $t->calls[3]['body']);
        $this->assertSame('{}', $t->calls[4]['body']);
        $this->assertSame('{"to":"ana@estudionorte.example"}', $t->calls[5]['body']);
    }

    public function test_envelope_extras(): void
    {
        $t = new FakeTransport(['body' => []]);
        $envelopes = $this->lenza($t)->envelopes;
        $envelopes->remind('k3Jd', ['channel' => 'whatsapp', 'signer_id' => 3141]);
        $envelopes->remind('k3Jd');
        $envelopes->channels();
        $envelopes->downloadAttachment('k3Jd', 42, 7);
        $envelopes->embedUrl('k3Jd', 42, ['expires_in' => 600]);
        $this->assertSame('{"channel":"whatsapp","signer_id":3141}', $t->calls[0]['body']);
        $this->assertSame('{}', $t->calls[1]['body']);
        $this->assertSame('https://api.lenza.com.br/v1/envelopes/channels', $t->calls[2]['url']);
        $this->assertSame('https://api.lenza.com.br/v1/envelopes/k3Jd/signers/42/attachments/7/download', $t->calls[3]['url']);
        $this->assertSame('POST', $t->calls[4]['method']);
        $this->assertSame('https://api.lenza.com.br/v1/envelopes/k3Jd/signers/42/embed_url', $t->calls[4]['url']);
        $this->assertSame('{"expires_in":600}', $t->calls[4]['body']);
    }

    public function test_certificate_returns_the_pdf_bytes(): void
    {
        $raw = new class () {
            public array $calls = [];

            public function __invoke(string $method, string $url, array $headers, string|array|null $body, float $timeout): array
            {
                $this->calls[] = $headers;

                return ['status' => 200, 'headers' => ['content-type' => 'application/pdf'], 'body' => '%PDF-1.7'];
            }
        };
        $pdf = (new Lenza(self::KEY, ['transport' => $raw]))->envelopes->certificate('k3Jd');
        $this->assertSame('%PDF-1.7', $pdf);
        $this->assertContains('Accept: application/pdf, application/json', $raw->calls[0]);
    }

    public function test_validate_payment_and_terms(): void
    {
        $t = new FakeTransport(['body' => []]);
        $lenza = $this->lenza($t);
        $lenza->validate(['sha256' => str_repeat('a', 64)]);
        $lenza->validate(['file' => File::fromString('%PDF', 'assinado.pdf')]);
        $lenza->envelopes->setPayment('k3Jd', ['amount_cents' => 150000, 'description' => 'Sinal do projeto', 'methods' => ['pix'], 'timing' => 'before']);
        $lenza->envelopes->removePayment('k3Jd');
        $lenza->terms->create(['title' => 'Termos de uso do Estúdio Norte', 'content' => '1. Objeto']);
        $lenza->terms->accept('trm_1', ['external_id' => 'cliente-1042', 'ip' => '200.10.20.30'], ['idempotency_key' => 'aceite-1042']);
        $lenza->terms->listAcceptances('trm_1', ['external_id' => 'cliente-1042']);
        $lenza->termAcceptances->receipt('acc_9');

        $this->assertSame('https://api.lenza.com.br/v1/validate', $t->calls[0]['url']);
        $this->assertIsArray($t->calls[1]['body']);
        $this->assertSame('PUT', $t->calls[2]['method']);
        $this->assertSame('DELETE', $t->calls[3]['method']);
        $this->assertSame('https://api.lenza.com.br/v1/terms', $t->calls[4]['url']);
        $this->assertSame('aceite-1042', $t->calls[5]['headers']['Idempotency-Key']);
        $this->assertSame('https://api.lenza.com.br/v1/terms/trm_1/acceptances?external_id=cliente-1042', $t->calls[6]['url']);
        $this->assertSame('https://api.lenza.com.br/v1/term_acceptances/acc_9/receipt', $t->calls[7]['url']);
    }

    public function test_generic_request(): void
    {
        $t = new FakeTransport(['body' => ['ok' => true]]);
        $this->lenza($t)->request('POST', '/novidade', ['body' => ['a' => 1], 'idempotency_key' => 'k1', 'query' => ['x' => true]]);
        $this->assertSame('https://api.lenza.com.br/v1/novidade?x=1', $t->calls[0]['url']);
        $this->assertSame('k1', $t->calls[0]['headers']['Idempotency-Key']);
    }

    public function test_every_operation_in_operations_json_exists(): void
    {
        $ops = json_decode((string) file_get_contents(__DIR__ . '/../operations.json'), true)['operations'];
        $lenza = $this->lenza(new FakeTransport(['body' => []]));
        foreach ($ops as $op => $method) {
            $parts = explode('.', $method);
            $target = $lenza;
            $name = array_pop($parts);
            foreach ($parts as $part) {
                $target = $target->{$part};
            }
            $this->assertTrue(method_exists($target, $name), "{$op} → \$lenza->" . str_replace('.', '->', $method));
        }
    }
}
