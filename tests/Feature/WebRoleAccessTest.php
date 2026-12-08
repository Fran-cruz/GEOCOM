<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\FakesGeocomApi;
use Tests\TestCase;

class WebRoleAccessTest extends TestCase
{
    use FakesGeocomApi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_login_authenticates_against_railway_and_loads_roles_from_me(): void
    {
        $this->fakeGeocomApi();
        $this->post('/login', [
            'email' => 'admin@example.test',
            'password' => 'remote-password',
        ])->assertRedirect('/dashboard')
            ->assertSessionHas('geocom_api_token', 'fake-sanctum-token')
            ->assertSessionHas('success', 'Bienvenido a GESTCOM, Portal Admin.')
            ->assertSessionHas('geocom_api_user.roles.0.nombre', 'admin');

        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard/Index')
            ->where('auth.user.name', 'Portal Admin')
            ->where('auth.user.rol', 'admin')
            ->where('auth.can_operate', true));

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/login')
            && $request['email'] === 'admin@example.test'
            && $request['password'] === 'remote-password');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/me')
            && $request->hasHeader('Authorization', 'Bearer fake-sanctum-token')
            && $request->hasHeader('Accept', 'application/json'));
    }

    public function test_invalid_remote_credentials_are_reported_on_login(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'login'
            ? Http::response(['mensaje' => 'Correo o contraseña incorrectos.'], 401)
            : null);

        $this->from('/login')->post('/login', [
            'email' => 'wrong@example.test',
            'password' => 'wrong-password',
        ])->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Correo o contraseña incorrectos.']);

        $this->assertGuest('web');
    }

    public function test_remote_connection_failure_is_visible_on_login(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Railway unavailable'));

        $this->from('/login')->post('/login', [
            'email' => 'admin@example.test',
            'password' => 'remote-password',
        ])->assertRedirect('/login')
            ->assertSessionHasErrors([
                'email' => 'No se pudo conectar con GESTCOM. Verifica tu conexión e inténtalo de nuevo.',
            ]);
    }

    public function test_logout_failure_still_ends_the_local_session_with_a_clear_warning(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'logout'
            ? Http::response(['message' => 'Unavailable'], 503)
            : null);
        $this->signInToPortal();

        $this->post('/logout')->assertRedirect('/login')
            ->assertSessionHas('error', 'Tu sesión local se cerró, pero GESTCOM no confirmó el cierre remoto.');

        $this->assertGuest('web');
    }

    public function test_supervisor_can_consult_but_cannot_perform_admin_writes(): void
    {
        $this->fakeGeocomApi();
        $this->signInToPortal('supervisor');

        $this->get('/vehiculos')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.rol', 'supervisor')
            ->where('auth.can_consult', true)
            ->where('auth.can_operate', false));

        $this->post('/vehiculos', [
            'placa' => 'WEB-1',
            'marca' => 'GEOCOM',
            'modelo' => 'Test',
            'rendimiento_km_litro' => 8,
        ])->assertForbidden();

        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/api/vehiculos'));
    }
}
