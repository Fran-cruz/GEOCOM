<?php

namespace App\Services;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    // Las fotos llegan como respuesta de archivo o de streaming: getContent() las devuelve vacías,
    // así que se lee el contenido real para poder reenviarlo desde la web.
    public function body(): string
    {
        if ($this->response instanceof BinaryFileResponse) {
            return (string) file_get_contents($this->response->getFile()->getPathname());
        }

        if ($this->response instanceof StreamedResponse) {
            ob_start();
            $this->response->sendContent();

            return (string) ob_get_clean();
        }

        return (string) $this->response->getContent();
    }
    // Cabecera de la respuesta (la web la usa para reenviar el Content-Type de las fotos)
    public function header(string $name, ?string $default = null): ?string
    {
        return $this->response->headers->get($name, $default);
    }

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
