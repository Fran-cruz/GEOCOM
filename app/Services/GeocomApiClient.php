<?php

namespace App\Services;

use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;

/** Compatibility facade used by Web controllers; all calls stay inside this Laravel process. */
class GeocomApiClient
{
    public function get(string $path, array $query = []): LocalApiResponse { return $this->send('GET', $path, $query); }
    public function post(string $path, array $data = [], bool $multipart = false): LocalApiResponse { return $this->send('POST', $path, $data, $multipart); }
    public function put(string $path, array $data = [], bool $multipart = false): LocalApiResponse { return $this->send('PUT', $path, $data, $multipart); }
    public function delete(string $path, array $data = []): LocalApiResponse { return $this->send('DELETE', $path, $data); }

    private function send(string $method, string $path, array $data = [], bool $multipart = false): LocalApiResponse
    {
        $user = Auth::user();
        if (! $user) abort(401, 'La sesión no está disponible.');
        $token = session('local_api_token');
        if (! $token) {
            $token = $user->createToken('web-local')->plainTextToken;
            session(['local_api_token' => $token]);
        }

        $request = HttpRequest::create('/api/'.ltrim($path, '/'), $method, $multipart ? [] : $data);
        $request->headers->set('Accept', 'application/json');
        $request->headers->set('Authorization', 'Bearer '.$token);
        if ($multipart) {
            foreach ($data as $key => $value) {
                if ($value instanceof \Illuminate\Http\UploadedFile) $request->files->set($key, $value);
                else $request->request->set($key, $value);
            }
        }

        return new LocalApiResponse(app()->handle($request));
    }
}
