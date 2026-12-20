# Lenza para PHP

SDK oficial da [API do Lenza](https://lenza.com.br/docs) para PHP 8.1 ou mais novo: clientes, propostas, contratos,
financeiro, assinatura eletrônica e webhooks. Usa só a extensão `curl`, sem Guzzle nem outras dependências.

```bash
composer require lenzahq/lenza-php
```

## Começando

Crie uma chave em **Configurações › API e webhooks** no painel. Use `lz_test_…` enquanto integra e `lz_live_…` em
produção.

```php
<?php

require 'vendor/autoload.php';

use Lenza\Lenza;

$lenza = new Lenza(getenv('LENZA_API_KEY'));

$key = $lenza->me();
echo $key['company']['name'];

$page = $lenza->clients->list(['status' => 'active', 'per_page' => 50]);
foreach ($page->data as $client) {
    echo $client['name'], PHP_EOL;
}
```

Os objetos voltam como arrays associativos, com os mesmos campos da API. As listas voltam como `Lenza\Page`
(`$page->data`, `$page->meta`, `$page->hasMore()`). Sem argumento, o SDK lê a chave de `LENZA_API_KEY`.

Opções: `new Lenza($key, ['timeout' => 30, 'max_retries' => 2, 'base_url' => 'https://api.lenza.com.br/v1'])`.

## Recursos

| Recurso | Métodos |
| --- | --- |
| `$lenza->me()` | A chave em uso: empresa, escopos, teste ou produção |
| `$lenza->clients` | `list`, `all`, `retrieve`, `create`, `update` |
| `$lenza->quotes` | `list`, `all`, `retrieve`, `create`, `update`, `duplicate`, `delete`, `send`, `link` |
| `$lenza->contracts` | `list`, `all`, `retrieve` |
| `$lenza->financeEntries` | `list`, `all`, `retrieve` |
| `$lenza->envelopes` | `list`, `all`, `retrieve`, `create`, `download`, `send`, `remind`, `cancel`, `channels`, `downloadAttachment`, `embedUrl`, `auditTrail`, `certificate` (bytes do PDF), `icpFile`, `retrievePayment`, `setPayment`, `removePayment` |
| `$lenza->validate()` | Confere um PDF assinado (o arquivo ou só o SHA-256) |
| `$lenza->terms` | `list`, `all`, `create`, `retrieve`, `update`, `publishVersion`, `listAcceptances`, `allAcceptances`, `accept` |
| `$lenza->termAcceptances` | `retrieve`, `receipt` |
| `$lenza->events` | `list`, `all`, `retrieve` |
| `$lenza->webhookEndpoints` | `list`, `all`, `create`, `delete` |
| `$lenza->request()` | Qualquer endpoint, inclusive os mais novos que esta versão |

A referência de cada endpoint, com todos os campos, está em [lenza.com.br/docs/api](https://lenza.com.br/docs/api).

## Criar e enviar uma proposta

```php
$quote = $lenza->quotes->create([
    'client_id' => 311,
    'title' => 'Identidade visual — Estúdio Norte',
    'items' => [
        ['service_id' => 27, 'quantity' => 1], // nome, unidade e preço vêm do catálogo
        ['name' => 'Papelaria', 'quantity' => 1, 'unit_price_cents' => 45000],
    ],
    'discount_cents' => 25000,
    'validity' => '2027-01-31',
    'payment_terms' => '50% na aprovação, 50% na entrega',
]);

// Por e-mail, com o PDF e o link para aprovar (escopo quotes:send)...
$sent = $lenza->quotes->send($quote['id']);
echo $sent['status'], ' ', $sent['public_url'];

// ...ou só o link, para mandar pelo seu canal.
$url = $lenza->quotes->link($quote['id'])['url'];
```

Valores em centavos. A proposta nasce em rascunho; a resposta do cliente chega nos webhooks `quote.accepted` ou
`quote.declined` (e `quote.status_changed`, em toda mudança).

Para começar outra parecida, para outro cliente:

```php
$copy = $lenza->quotes->duplicate($quote['id'], ['client_id' => 412, 'title' => 'Identidade visual — Grupo Atlas']);
$recent = $lenza->quotes->list(['status' => 'sent', 'q' => 'identidade', 'created_since' => '2027-01-01']);
```

## Enviar um documento para assinatura

```php
use Lenza\File;

$envelope = $lenza->envelopes->create([
    'file' => File::fromPath('contrato.pdf'),
    'name' => 'Contrato de prestação de serviços',
    'message' => 'Oi, Ana! Segue o contrato para assinatura.',
    'signers' => [
        ['name' => 'Ana Souza', 'email' => 'ana@estudionorte.example', 'authentications' => ['email_code']],
    ],
]);

echo $envelope['id'], ' ', $envelope['status'];
```

`File::fromString($conteudo, 'contrato.pdf')` serve para arquivos que já estão na memória. O SDK monta o
`multipart/form-data` sozinho, com listas na notação `signers[0][name]`.

Quando todos assinarem, baixe a via assinada (o link vale 10 minutos):

```php
$download = $lenza->envelopes->download($envelope['id']);
file_put_contents($download['name'], file_get_contents($download['url']));
```

## Assinatura embutida

Para mostrar a tela de assinatura dentro do seu site, crie o documento com `'delivery' => 'none'` para quem assina
por lá e, no seu servidor, peça um link de uso único a cada vez que a página carregar:

```php
$embed = $lenza->envelopes->embedUrl($envelope['id'], $envelope['signers'][0]['id'], ['expires_in' => 300]);
// use $embed['url'] no src do <iframe>
```

O passo a passo está em [lenza.com.br/docs/receitas/assinatura-embutida](https://lenza.com.br/docs/receitas/assinatura-embutida).

## Paginação

`all()` é um gerador que percorre todas as páginas, buscando a próxima só quando precisa:

```php
foreach ($lenza->financeEntries->all(['status' => 'overdue']) as $entry) {
    echo $entry['description'], PHP_EOL;
}
```

## Idempotência e novas tentativas

Toda escrita leva um `Idempotency-Key` gerado pelo SDK, e o mesmo valor é reenviado em cada nova tentativa, então
repetir nunca cria nada em dobro. Para que a repetição valha entre execuções, passe a sua:

```php
$lenza->clients->create(
    ['name' => 'Grupo Atlas', 'email' => 'financeiro@grupoatlas.example'],
    ['idempotency_key' => 'cliente-' . $pedido->id],
);
```

Falhas de rede, `429` e `5xx` são tentadas de novo até 2 vezes, respeitando o `Retry-After`. O último argumento de
todo método aceita `idempotency_key`, `timeout`, `max_retries` e `headers`.

## Erros

```php
use Lenza\Exception\LenzaException;
use Lenza\Exception\RateLimitException;
use Lenza\Exception\ValidationException;

try {
    $lenza->clients->create(['name' => 'Ana']);
} catch (ValidationException $e) {
    print_r($e->getErrors());          // ['email' => ['Informe o e-mail.']]
} catch (RateLimitException $e) {
    sleep((int) ceil($e->getRetryAfter() ?? 1));
} catch (LenzaException $e) {
    echo $e->getStatus(), ' ', $e->getErrorCode(), ' ', $e->getMessage(), ' ', $e->getRequestId();
}
```

| Exceção (`Lenza\Exception`) | Quando |
| --- | --- |
| `AuthenticationException` | 401: chave ausente, errada, revogada ou vencida |
| `PermissionException` | 403: escopo, permissão, plano, IP ou chave de teste |
| `NotFoundException` | 404 |
| `ConflictException` | 409: chave de idempotência reutilizada ou em andamento |
| `ValidationException` | 422: campos inválidos, em `getErrors()` e `field('email')` |
| `RateLimitException` | 429, com `getRetryAfter()` em segundos |
| `ServerException` | 5xx |
| `ConnectionException` | Sem resposta: rede ou tempo esgotado |

Todas são filhas de `LenzaException`, com `getStatus()`, `getErrorCode()`, `getErrors()` e `getRequestId()` (mande
para o suporte).

## Webhooks

Confira a assinatura com o corpo **cru**, exatamente como chegou:

```php
use Lenza\Exception\SignatureVerificationException;
use Lenza\Webhook;

try {
    $event = Webhook::verify(
        file_get_contents('php://input'),
        $_SERVER['HTTP_LENZA_SIGNATURE'] ?? null,
        getenv('LENZA_WEBHOOK_SECRET'),
    );
} catch (SignatureVerificationException $e) {
    http_response_code(400);
    exit;
}

if ($event['type'] === 'envelope.completed') {
    // guarde $event['data']['object']['id'] e baixe a via assinada
}
http_response_code(200);
```

No Laravel, use `$request->getContent()` e `$request->header('Lenza-Signature')`. `Webhook::verify` aceita as duas
assinaturas enviadas durante a troca de segredo e recusa entregas com mais de 5 minutos (o quarto argumento muda
isso). Nos seus testes, `Webhook::sign($body, $secret)` gera um cabeçalho válido.

## Laravel

```php
// config/services.php
'lenza' => [
    'key' => env('LENZA_API_KEY'),
    'webhook_secret' => env('LENZA_WEBHOOK_SECRET'),
],

// AppServiceProvider::register()
$this->app->singleton(\Lenza\Lenza::class, fn () => new \Lenza\Lenza(config('services.lenza.key')));
```

## Desenvolvimento

```bash
composer install
composer test
```

## Licença

MIT
