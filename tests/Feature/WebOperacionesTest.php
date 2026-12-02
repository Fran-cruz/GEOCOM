<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\FakesGeocomApi;
use Tests\TestCase;

class WebOperacionesTest extends TestCase
{
    use FakesGeocomApi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_order_creation_is_sent_to_railway_with_the_request_relationship(): void
    {
        $this->fakeGeocomApi();
        $this->signInToPortal();

        $payload = [
            'solicitud_id' => 17,
            'gasolinera_id' => 6,
            'horas_vigencia' => 2,
            'detalles' => [[
                'tipo_destino' => 'vehiculo',
                'vehiculo_id' => 8,
                'monto' => 120,
            ]],
        ];

        $this->post('/ordenes', $payload)->assertRedirect()
            ->assertSessionHas('success');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/ordenes')
            && $request->hasHeader('Authorization', 'Bearer fake-sanctum-token')
            && $request['solicitud_id'] === 17);
    }

    public function test_estimate_and_vehicle_validation_use_railway_response(): void
    {
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path === 'ordenes/estimar') {
                return Http::response([
                    'precio_por_galon' => 100,
                    'galones_aproximados' => 1.2,
                    'ciudad' => 'tegucigalpa',
                ]);
            }
            if ($path === 'vehiculos/8' && $request->method() === 'PUT') {
                return Http::response([
                    'message' => 'The given data was invalid.',
                    'errors' => ['marca' => ['La marca ya no es válida.']],
                ], 422);
            }

            return Http::response(['data' => []]);
        });
        $this->signInToPortal();

        $this->postJson('/ordenes/estimar', [
            'monto' => 120,
            'vehiculo_id' => 8,
            'ciudad' => 'tegucigalpa',
        ])->assertOk()
            ->assertJsonPath('precio_por_galon', 100)
            ->assertJsonPath('ciudad', 'tegucigalpa');

        $this->from('/vehiculos')->put('/vehiculos/8', [
            'marca' => 'Marca nueva',
        ])->assertRedirect('/vehiculos')
            ->assertSessionHasErrors(['marca' => 'La marca ya no es válida.']);
    }

    public function test_expired_api_token_clears_the_web_session_and_redirects_to_login(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'combustibles'
            ? Http::response([], 401)
            : null);
        $this->signInToPortal();

        $this->get('/combustibles')->assertRedirect('/login')
            ->assertSessionMissing('geocom_api_token');
    }

    public function test_evidence_is_proxied_from_railway_with_the_bearer_token(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'evidencias/5'
            ? Http::response('image bytes', 200, ['Content-Type' => 'image/jpeg'])
            : null);
        $this->signInToPortal();

        $this->get('/evidencias/5')->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertSee('image bytes', false);

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/evidencias/5')
            && $request->hasHeader('Authorization', 'Bearer fake-sanctum-token'));
    }
}
