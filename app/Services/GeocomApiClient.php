<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class GeocomApiClient
{
    public function get(string $path, array $query = []): Response
    {
        return $this->send('get', $path, $query);
    }

    public function post(string $path, array $data = [], bool $multipart = false): Response
    {
        return $this->send('post', $path, $data, true, $multipart);
    }

    public function put(string $path, array $data = [], bool $multipart = false): Response
    {
        return $this->send('put', $path, $data, true, $multipart);
    }

    public function delete(string $path, array $data = []): Response
    {
        return $this->send('delete', $path, $data);
    }

    public function login(array $credentials): Response
    {
        return $this->send('post', '/login', $credentials, false, false, false);
    }

    private function send(
        string $method,
        string $path,
        array $data = [],
        bool $authenticated = true,
        bool $multipart = false,
        bool $throwErrors = true
    ): Response {
        $baseUrl = rtrim((string) config('services.geocom.api_url'), '/');
        if ($baseUrl === '') {
            throw new \RuntimeException('La URL de la API de GESTCOM no está configurada.');
        }

        $request = Http::acceptJson()->timeout(20);
        $token = session('geocom_api_token');
        if ($authenticated && $token) {
            $request = $request->withToken($token);
        } elseif ($authenticated) {
            session()->invalidate();
            session()->regenerateToken();
            throw new AuthenticationException('La sesión de GESTCOM no está disponible. Inicia sesión nuevamente.');
        }

        $url = $baseUrl.'/'.ltrim($path, '/');
        $response = $multipart
            ? $this->sendMultipart($request, $method, $url, $data)
            : $request->{$method}($url, $data);

        if ($response->status() === 401 && $authenticated) {
            session()->invalidate();
            session()->regenerateToken();
            throw new AuthenticationException('La sesión expiró. Inicia sesión nuevamente.');
        }

        if ($response->status() === 422) {
            $errors = $response->json('errors', []);
            if (! is_array($errors) || $errors === []) {
                $errors = ['api' => [$response->json('message', 'La API rechazó los datos enviados.')]];
            }

            throw ValidationException::withMessages($this->validationMessages($errors));
        }

        if (! $throwErrors && in_array($response->status(), [401, 403], true)) {
            return $response;
        }

        $response->throw();

        return $response;
    }

    private function sendMultipart(PendingRequest $request, string $method, string $url, array $data): Response
    {
        foreach ($data as $key => $value) {
            if ($value instanceof \Illuminate\Http\UploadedFile) {
                $request = $request->attach($key, fopen($value->getRealPath(), 'r'), $value->getClientOriginalName());
                unset($data[$key]);
            }
        }

        return $request->{$method}($url, $data);
    }

    private function validationMessages(array $errors): array
    {
        $messages = [];
        foreach ($errors as $field => $items) {
            $messages[$field] = is_array($items) ? $items : [$items];
        }

        return $messages;
    }
}
