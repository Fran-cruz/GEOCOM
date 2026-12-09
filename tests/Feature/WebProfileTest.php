<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\FakesGeocomApi;
use Tests\TestCase;

class WebProfileTest extends TestCase
{
    use FakesGeocomApi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path === 'perfil' && $request->method() === 'PUT') {
                return Http::response([
                    'id' => 42,
                    'nombre' => 'Portal Admin Actualizado',
                    'correo' => 'user@example.test',
                    'rol' => 'admin',
                    'telefono' => null,
                ]);
            }

            if ($path === 'perfil/contrasena' && $request->method() === 'PUT') {
                return Http::response(['mensaje' => 'Contraseña actualizada.']);
            }

            return null;
        });
    }

    public function test_profile_updates_are_forwarded_to_geocom_and_refresh_the_session_user(): void
    {
        $this->signInToPortal('admin');

        $this->from('/dashboard')->put('/perfil', [
            'nombre' => 'Portal Admin Actualizado',
            'correo' => 'user@example.test',
            'telefono' => '',
            'contrasena_actual' => '',
        ])->assertRedirect('/dashboard')
            ->assertSessionHas('geocom_api_user.name', 'Portal Admin Actualizado')
            ->assertSessionHas('geocom_api_user.email', 'user@example.test');

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/perfil')
            && $request->method() === 'PUT'
            && $request->data()['nombre'] === 'Portal Admin Actualizado');
    }

    public function test_password_confirmation_is_checked_locally_before_forwarding_to_geocom(): void
    {
        $this->signInToPortal('admin');

        $this->put('/perfil/contrasena', [
            'contrasena_actual' => 'current-password',
            'contrasena' => 'new-password',
            'contrasena_confirmation' => 'different-password',
        ])->assertSessionHasErrors('contrasena_confirmation');

        Http::assertNothingSent();
    }

    public function test_confirmed_password_updates_are_forwarded_without_the_confirmation_field(): void
    {
        $this->signInToPortal('admin');

        $this->from('/dashboard')->put('/perfil/contrasena', [
            'contrasena_actual' => 'current-password',
            'contrasena' => 'new-password',
            'contrasena_confirmation' => 'new-password',
        ])->assertRedirect('/dashboard')
            ->assertSessionHas('success');

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/perfil/contrasena')
            && $request->method() === 'PUT'
            && $request->data() === [
                'contrasena_actual' => 'current-password',
                'contrasena' => 'new-password',
            ]);
    }
}
