<?php

namespace Tests\Feature;

use App\Models\{Combustible, Conductor, Evidencia, Gasolinera, Orden, Rol, User, Vehiculo};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Auth, Notification, Storage};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GeocomApiCasesTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'PruebaApi123';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
    }

    private function usuario(string $rol): User
    {
        $usuario = User::factory()->create(['password' => self::CLAVE]);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol], ['etiqueta' => $rol]));
        if ($rol === 'conductor') {
            $usuario->conductor()->create(['telefono' => '9999-9999', 'cargo' => 'tecnico']);
        }

        return $usuario;
    }

    private function escenario(): array
    {
        $admin = $this->usuario('admin');
        $conductor = $this->usuario('conductor');
        $vehiculo = Vehiculo::create(['placa' => 'HAA1234', 'marca' => 'Toyota', 'modelo' => 'Hilux']);
        $gasolinera = Gasolinera::create(['nombre' => 'Estacion Central', 'codigo_qr' => 'QR-PRUEBA']);
        $datos = [
            'tipo_destino' => 'vehiculo',
            'vehiculo_id' => $vehiculo->id,
            'descripcion_actividad' => 'Visita de campo',
        ];

        return [$admin, $conductor, $vehiculo, $gasolinera, $datos];
    }

    private function usarToken(string $token): void
    {
        Auth::forgetGuards();
        $this->withToken($token);
    }

    public function test_aut_01_y_aut_06_login_e_identidad_por_rol(): void
    {
        foreach (['admin', 'contabilidad', 'conductor'] as $rol) {
            $usuario = $this->usuario($rol);
            $login = $this->postJson('/api/login', ['correo' => $usuario->email, 'contrasena' => self::CLAVE])
                ->assertOk()->assertJsonPath('token_type', 'Bearer')->assertJsonPath('expira', true)
                ->assertJsonPath('usuario.id', $usuario->id)->assertJsonPath('usuario.rol', $rol);
            $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $usuario->id]);
            $this->usarToken($login->json('token'));
            $this->getJson('/api/yo')->assertOk()->assertJsonPath('id', $usuario->id)->assertJsonPath('rol', $rol);
        }
    }

    public function test_aut_02_aut_03_y_aut_04_rechazo_de_credenciales_y_tokens(): void
    {
        $usuario = $this->usuario('conductor');
        $datos = ['correo' => $usuario->email, 'contrasena' => 'Incorrecta123'];
        $respuesta = $this->postJson('/api/login', $datos)->assertUnauthorized()->json();
        $this->postJson('/api/login', ['correo' => 'ausente@example.test'] + $datos)
            ->assertUnauthorized()->assertExactJson($respuesta);
        $this->postJson('/api/login', [])->assertUnprocessable()->assertJsonValidationErrors(['correo', 'contrasena']);
        $usuario->conductor->update(['activo' => false]);
        $this->postJson('/api/login', ['contrasena' => self::CLAVE] + $datos)->assertForbidden();
        $sinRol = User::factory()->create(['password' => self::CLAVE]);
        $this->postJson('/api/login', ['correo' => $sinRol->email, 'contrasena' => self::CLAVE])->assertForbidden();
        $this->getJson('/api/yo')->assertUnauthorized();
        $this->usarToken('invalido');
        $this->getJson('/api/yo')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_aut_05_logout_revoca_solo_el_token_usado(): void
    {
        $usuario = $this->usuario('admin');
        $primero = $usuario->createToken('primero');
        $segundo = $usuario->createToken('segundo');
        $this->usarToken($primero->plainTextToken);
        $this->postJson('/api/logout')->assertNoContent();
        $this->usarToken($primero->plainTextToken);
        $this->getJson('/api/yo')->assertUnauthorized();
        $this->usarToken($segundo->plainTextToken);
        $this->getJson('/api/yo')->assertOk();
    }

    public function test_aut_07_y_aut_08_reautenticacion_y_limite_de_login(): void
    {
        $admin = $this->usuario('admin');
        $this->usarToken($admin->createToken('admin')->plainTextToken);
        $this->postJson('/api/verificar-contrasena', ['contrasena' => self::CLAVE])
            ->assertOk()->assertJsonPath('permitido', true);
        $this->postJson('/api/verificar-contrasena', ['contrasena' => 'Incorrecta123'])
            ->assertUnauthorized()->assertJsonPath('permitido', false);
        $datos = ['correo' => $admin->email, 'contrasena' => 'Incorrecta123'];
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', $datos)->assertUnauthorized();
        }
        $this->postJson('/api/login', $datos)->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_rol_01_a_04_permisos_y_propiedad_de_solicitudes(): void
    {
        [$admin, $conductor, , , $datos] = $this->escenario();
        Sanctum::actingAs($conductor);
        $id = $this->postJson('/api/solicitudes', $datos)->assertCreated()->json('id');
        $this->getJson('/api/reportes/resumen')->assertForbidden();
        $this->postJson('/api/vehiculos', [])->assertForbidden();
        Sanctum::actingAs($this->usuario('conductor'));
        $this->getJson("/api/solicitudes/{$id}")->assertForbidden();
        $this->putJson("/api/solicitudes/{$id}", $datos)->assertForbidden();
        Sanctum::actingAs($this->usuario('contabilidad'));
        $this->getJson('/api/reportes/resumen')->assertOk();
        $this->postJson('/api/ordenes', [])->assertForbidden();
        Sanctum::actingAs($admin);
        $this->postJson('/api/solicitudes', $datos)->assertForbidden();
        $this->postJson('/api/ordenes/escanear', [])->assertForbidden();
    }

    public function test_sol_01_a_06_ciclo_de_solicitud(): void
    {
        [$admin, $conductor, , , $datos] = $this->escenario();
        Sanctum::actingAs($conductor);
        $this->postJson('/api/solicitudes', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['tipo_destino', 'descripcion_actividad']);
        $id = $this->postJson('/api/solicitudes', $datos)->assertCreated()->json('id');
        $this->assertDatabaseHas('solicitudes', ['id' => $id, 'estado' => 'pendiente']);
        $this->getJson('/api/solicitudes')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson("/api/solicitudes/{$id}")->assertOk()->assertJsonPath('id', $id);
        $datos['descripcion_actividad'] = 'Revision en campo';
        $this->putJson("/api/solicitudes/{$id}", $datos)->assertOk()
            ->assertJsonPath('descripcion_actividad', 'Revision en campo');
        $conductor->conductor->update(['activo' => false]);
        Sanctum::actingAs($conductor->fresh());
        $this->postJson('/api/solicitudes', $datos)->assertForbidden();
        $this->putJson("/api/solicitudes/{$id}", $datos)->assertForbidden();
        Sanctum::actingAs($admin);
        $this->postJson("/api/solicitudes/{$id}/rechazar")->assertOk()->assertJsonPath('estado', 'rechazada');
        $this->assertDatabaseHas('solicitudes', ['id' => $id, 'estado' => 'rechazada']);
        $this->assertDatabaseMissing('ordenes', ['solicitud_id' => $id]);
    }

    public function test_ord_01_a_08_y_evi_01_a_05_flujo_de_orden_y_evidencias(): void
    {
        [$admin, $conductor, $vehiculo, $gasolinera, $datos] = $this->escenario();
        config(['combustible.ciudad_referencia' => 'tegucigalpa']);
        Combustible::create([
            'combustible' => 'diesel', 'ciudad' => 'tegucigalpa', 'precio' => 100,
            'variacion' => 0, 'vigente_desde' => now()->toDateString(), 'estado' => 'vigente', 'fuente' => 'test',
        ]);
        Sanctum::actingAs($conductor);
        $solicitud = $this->postJson('/api/solicitudes', $datos)->assertCreated()->json('id');
        Sanctum::actingAs($admin);
        $this->postJson('/api/ordenes', [])->assertUnprocessable()->assertJsonValidationErrors('solicitud_id');
        $this->postJson('/api/ordenes/estimar', [
            'vehiculo_id' => $vehiculo->id, 'monto' => 200, 'ciudad' => 'tegucigalpa',
        ])->assertOk()->assertJsonPath('galones_aproximados', 2);
        $id = $this->postJson('/api/ordenes', [
            'solicitud_id' => $solicitud, 'gasolinera_id' => $gasolinera->id, 'ciudad' => 'tegucigalpa',
            'horas_vigencia' => 1, 'detalles' => [['tipo_destino' => 'vehiculo', 'monto' => 200]],
        ])->assertCreated()->assertJsonPath('estado', 'pendiente')->json('id');
        $orden = Orden::findOrFail($id);
        $detalle = $orden->detalles()->firstOrFail();
        $this->assertEquals(2, $detalle->galones_estimados);
        $this->assertDatabaseHas('solicitudes', ['id' => $solicitud, 'estado' => 'aprobada']);
        $this->getJson('/api/ordenes?estado=pendiente')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson("/api/ordenes/{$id}")->assertOk()->assertJsonPath('id', $id);
        $orden->update(['estado' => 'vencida']);
        $this->postJson("/api/ordenes/{$id}/rehabilitar", ['horas_vigencia' => 1])
            ->assertOk()->assertJsonPath('estado', 'pendiente')->assertJsonPath('vence_apertura', null);
        Sanctum::actingAs($conductor);
        $this->postJson('/api/ordenes/escanear', ['codigo_qr' => $gasolinera->codigo_qr])
            ->assertOk()->assertJsonPath('estado', 'abierta_tarde');
        $ruta = "/api/detalle-ordenes/{$detalle->id}/evidencia";
        $this->postJson($ruta, [])->assertUnprocessable()->assertJsonValidationErrors(['tipo', 'foto']);
        $this->post($ruta, ['tipo' => 'bomba', 'foto' => UploadedFile::fake()->image('sin-motivo.jpg')],
            ['Accept' => 'application/json'])->assertUnprocessable();
        foreach (Evidencia::TIPOS as $tipo) {
            $this->post($ruta, [
                'tipo' => $tipo, 'foto' => UploadedFile::fake()->image("$tipo.jpg"),
                'justificacion' => 'Retraso por trafico',
            ], ['Accept' => 'application/json'])->assertOk();
        }
        $this->assertDatabaseCount('evidencias', count(Evidencia::TIPOS));
        $this->assertDatabaseHas('ordenes', ['id' => $id, 'estado' => 'completada_tarde']);
        $evidencia = Evidencia::firstOrFail();
        Storage::disk('local')->assertExists($evidencia->ruta);
        $this->getJson("/api/evidencias/{$evidencia->id}")->assertForbidden();
        Sanctum::actingAs($admin);
        $this->getJson("/api/evidencias/{$evidencia->id}")->assertOk();
    }

    public function test_con_01_a_04_ciclo_de_conductores(): void
    {
        $admin = $this->usuario('admin');
        Sanctum::actingAs($admin);
        $this->postJson('/api/conductores', [])->assertUnprocessable()->assertJsonValidationErrors('correo');
        $datos = [
            'nombre' => 'Persona Prueba', 'correo' => 'conductor@example.test', 'contrasena' => self::CLAVE,
            'telefono' => '9999-9999', 'cargo' => 'tecnico',
        ];
        $id = $this->postJson('/api/conductores', $datos)->assertCreated()->json('id');
        $this->postJson('/api/conductores', $datos)->assertUnprocessable()->assertJsonValidationErrors('correo');
        $this->getJson("/api/conductores/{$id}")->assertOk();
        $this->putJson("/api/conductores/{$id}", ['telefono' => '8888-8888'])
            ->assertOk()->assertJsonPath('telefono', '8888-8888');
        $usuario = Conductor::findOrFail($id)->usuario;
        $token = $usuario->createToken('movil')->plainTextToken;
        $this->deleteJson("/api/conductores/{$id}")->assertNoContent();
        $this->assertDatabaseHas('conductores', ['id' => $id, 'activo' => false]);
        $this->assertSame(0, $usuario->tokens()->count());
        Auth::forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->usarToken($token);
        $this->getJson('/api/yo')->assertUnauthorized();
    }

    public function test_veh_01_a_06_vehiculos_y_fotos(): void
    {
        Sanctum::actingAs($this->usuario('admin'));
        $datos = ['placa' => 'haa1234', 'marca' => 'Toyota', 'modelo' => 'Hilux'];
        $this->postJson('/api/vehiculos', ['placa' => '@'] + $datos)
            ->assertUnprocessable()->assertJsonValidationErrors('placa');
        $id = $this->postJson('/api/vehiculos', $datos)->assertCreated()->assertJsonPath('placa', 'HAA1234')->json('id');
        $this->getJson('/api/vehiculos')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson("/api/vehiculos/{$id}")->assertOk();
        $this->putJson("/api/vehiculos/{$id}", ['modelo' => 'Hilux SR'])->assertOk()->assertJsonPath('modelo', 'Hilux SR');
        $ruta = "/api/vehiculos/{$id}/foto";
        $this->post($ruta, ['foto' => UploadedFile::fake()->create('texto.txt', 1, 'text/plain')],
            ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('foto');
        $this->post($ruta, ['foto' => UploadedFile::fake()->image('vehiculo.png')],
            ['Accept' => 'application/json'])->assertOk()->assertJsonMissingPath('foto_ruta');
        $archivo = Vehiculo::findOrFail($id)->foto_ruta;
        Storage::disk('local')->assertExists($archivo);
        $this->get($ruta)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->deleteJson($ruta)->assertOk();
        Storage::disk('local')->assertMissing($archivo);
        $this->getJson($ruta)->assertNotFound();
        $this->deleteJson("/api/vehiculos/{$id}")->assertNoContent();
        $this->assertDatabaseHas('vehiculos', ['id' => $id, 'activo' => false]);
    }

    public function test_gas_01_y_gas_02_ciclo_de_gasolineras(): void
    {
        Sanctum::actingAs($this->usuario('admin'));
        $datos = ['nombre' => 'Estacion de Pruebas', 'codigo_qr' => 'QR-ESTACION'];
        $this->postJson('/api/gasolineras', ['nombre' => 'Estacion'])->assertUnprocessable()
            ->assertJsonValidationErrors('codigo_qr');
        $id = $this->postJson('/api/gasolineras', $datos)->assertCreated()->json('id');
        $this->postJson('/api/gasolineras', $datos)->assertUnprocessable()->assertJsonValidationErrors('codigo_qr');
        $this->getJson('/api/gasolineras')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson("/api/gasolineras/{$id}")->assertOk();
        $this->putJson("/api/gasolineras/{$id}", ['nombre' => 'Estacion Actualizada'])->assertOk()
            ->assertJsonPath('nombre', 'Estacion Actualizada');
        $this->deleteJson("/api/gasolineras/{$id}")->assertNoContent();
        $this->assertDatabaseHas('gasolineras', ['id' => $id, 'activo' => false]);
    }
}
