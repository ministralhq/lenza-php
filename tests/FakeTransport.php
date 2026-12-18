<?php

declare(strict_types=1);

namespace Lenza\Tests;

use Lenza\Exception\ConnectionException;

/** Answers from a list and records every call. */
final class FakeTransport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: mixed, timeout: float}> */
    public array $calls = [];
    /** @var list<array{status?: int, body?: mixed, headers?: array<string, string>}|\Throwable> */
    private array $answers;

    public function __construct(array ...$answers)
    {
        $this->answers = $answers;
    }

    public static function failing(): self
    {
        $t = new self();
        $t->answers = [new ConnectionException('Não foi possível conectar à API do Lenza.')];

        return $t;
    }

    public function __invoke(string $method, string $url, array $headers, string|array|null $body, float $timeout): array
    {
        $named = [];
        foreach ($headers as $line) {
            [$k, $v] = explode(': ', $line, 2);
            $named[$k] = $v;
        }
        $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $named, 'body' => $body, 'timeout' => $timeout];
        $answer = count($this->answers) > 1 ? array_shift($this->answers) : $this->answers[0];
        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return [
            'status' => $answer['status'] ?? 200,
            'headers' => $answer['headers'] ?? [],
            'body' => array_key_exists('body', $answer) ? json_encode($answer['body']) : '{}',
        ];
    }
}
