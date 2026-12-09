<?php

namespace App\Services;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;

class LocalApiResponse
{
    public function __construct(private readonly mixed $response) {}

    public function json(?string $key = null, mixed $default = null): mixed
    {
        $data = json_decode($this->body(), true);
        if ($key === null) return $data ?? $default;
        foreach (explode('.', $key) as $segment) {
            if (! is_array($data) || ! array_key_exists($segment, $data)) return $default;
            $data = $data[$segment];
        }
        return $data;
    }

    public function body(): string { return (string) $this->response->getContent(); }
    public function status(): int { return $this->response->getStatusCode(); }
    public function successful(): bool { return $this->status() >= 200 && $this->status() < 300; }
    public function unauthorized(): bool { return $this->status() === 401; }
    public function forbidden(): bool { return $this->status() === 403; }

    public function throw(): self
    {
        if ($this->status() === 401) throw new AuthenticationException('La sesión expiró. Inicia sesión nuevamente.');
        if ($this->status() === 422) {
            $errors = $this->json('errors', []);
            throw ValidationException::withMessages(is_array($errors) && $errors !== [] ? $errors : ['api' => [$this->json('message', 'La solicitud fue rechazada.')]]);
        }
        abort($this->status(), $this->json('message', 'La solicitud no pudo completarse.'));
    }
}
