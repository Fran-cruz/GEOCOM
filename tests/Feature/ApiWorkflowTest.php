<?php

namespace Tests\Feature;

use App\Models\Conductor;
use App\Models\Combustible;
use App\Models\Evidencia;
use App\Models\Gasolinera;
use App\Models\Orden;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'test-password';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
    }

    public function test_api_order_qr_evidence_and_reporting_flow(): void
    {
        $admin = $this->userWithRole('admin');
        $conductorUser = $this->userWithRole('conductor');
        $conductor = Conductor::create([
            'usuario_id' => $conductorUser->id,
            'telefono' => '555-0101',
            'cargo' => 'Operador',
        ]);
        $vehiculo = Vehiculo::create([
            'placa' => 'API-'.strtoupper(Str::random(6)),
            'marca' => 'GEOCOM',
            'modelo' => 'Prueba',
        ]);
        $gasolinera = Gasolinera::create([
            'nombre' => 'Estación API',
            'codigo_qr' => 'qr-'.Str::uuid(),
        ]);
        Combustible::create([
            'combustible' => 'diesel',
            'ciudad' => 'tegucigalpa',
            'precio' => 100,
            'variacion' => 0,
            'vigente_desde' => now()->toDateString(),
            'estado' => 'vigente',
            'fuente' => 'test',
        ]);
        Sanctum::actingAs($conductorUser);
        $solicitudResponse = $this->postJson('/api/solicitudes', [
            'tipo_destino' => 'vehiculo',
            'vehiculo_id' => $vehiculo->id,
            'descripcion_actividad' => 'Prueba de orden móvil',
        ])->assertCreated()
            ->assertJsonPath('tipo_destino', 'vehiculo');
        $solicitud = Solicitud::findOrFail($solicitudResponse->json('id'));
        $this->getJson('/api/solicitudes')
            ->assertOk()
            ->assertJsonPath('data.0.id', $solicitud->id);
        $this->putJson("/api/solicitudes/{$solicitud->id}", [
            'tipo_destino' => 'vehiculo',
            'vehiculo_id' => $vehiculo->id,
            'descripcion_actividad' => 'Prueba de orden móvil actualizada',
        ])->assertOk()
            ->assertJsonPath('descripcion_actividad', 'Prueba de orden móvil actualizada');
        $solicitudMgp = $this->postJson('/api/solicitudes', [
            'tipo_destino' => 'mgp',
            'vehiculo_id' => $vehiculo->id,
            'descripcion_mgp' => 'Motor portátil',
            'descripcion_actividad' => 'Solicitud MGP',
        ])->assertCreated()
            ->assertJsonPath('vehiculo_id', null);
        $solicitudMgpId = $solicitudMgp->json('id');

        Sanctum::actingAs($admin);
        $payload = [
            'solicitud_id' => $solicitud->id,
            'gasolinera_id' => $gasolinera->id,
            'ciudad' => 'tegucigalpa',
            'horas_vigencia' => 2,
            'detalles' => [[
                'tipo_destino' => 'vehiculo',
                'vehiculo_id' => $vehiculo->id,
                'monto' => 150,
            ]],
        ];

        $this->postJson('/api/ordenes', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->postJson('/api/ordenes', [...$payload, 'password' => 'incorrecta'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'La contraseña es incorrecta');
        $this->assertDatabaseHas('solicitudes', [
            'id' => $solicitud->id,
            'estado' => 'pendiente',
        ]);
        $this->assertDatabaseMissing('ordenes', ['solicitud_id' => $solicitud->id]);

        $payload['password'] = self::PASSWORD;
        $destinoIncorrecto = $payload;
        $destinoIncorrecto['detalles'] = [[
            'tipo_destino' => 'mgp',
            'descripcion_mgp' => 'Motor portátil',
            'monto' => 150,
        ]];
        $this->postJson('/api/ordenes', $destinoIncorrecto)->assertUnprocessable();
        $this->assertDatabaseHas('solicitudes', [
            'id' => $solicitud->id,
            'estado' => 'pendiente',
        ]);

        $this->postJson('/api/ordenes', $payload)
            ->assertCreated()
            ->assertJsonPath('estado', 'pendiente')
            ->assertJsonPath('detalles.0.monto', '150.00');
        $this->getJson('/api/ordenes?vehiculo_id='.$vehiculo->id.'&buscar='.$vehiculo->placa)
            ->assertOk()
            ->assertJsonPath('data.0.solicitud_id', $solicitud->id);
        $this->getJson('/api/ordenes?solicitud_ids='.$solicitud->id)
            ->assertOk()
            ->assertJsonPath('data.0.solicitud_id', $solicitud->id);
        $this->assertDatabaseHas('solicitudes', [
            'id' => $solicitud->id,
            'estado' => 'aprobada',
        ]);
        $this->assertDatabaseHas('auditorias', [
            'usuario_id' => $admin->id,
            'accion' => 'orden.emitir',
            'entidad' => 'orden',
        ]);
        $this->postJson("/api/solicitudes/{$solicitudMgpId}/rechazar")
            ->assertOk()
            ->assertJsonPath('estado', 'rechazada');
        $this->assertDatabaseHas('auditorias', [
            'usuario_id' => $admin->id,
            'accion' => 'solicitud.rechazar',
            'entidad_id' => $solicitudMgpId,
        ]);
        $this->postJson('/api/ordenes', $payload)->assertUnprocessable();

        $orden = Orden::where('solicitud_id', $solicitud->id)->firstOrFail();
        Sanctum::actingAs($conductorUser);
        $this->getJson('/api/ordenes')
            ->assertOk()
            ->assertJsonPath('data.0.id', $orden->id)
            ->assertJsonMissingPath('data.0.detalles');

        $this->postJson('/api/ordenes/escanear', ['codigo_qr' => $gasolinera->codigo_qr])
            ->assertOk()
            ->assertJsonPath('estado', 'abierta')
            ->assertJsonPath('detalles.0.vehiculo_id', $vehiculo->id);

        foreach (Evidencia::TIPOS as $tipo) {
            $this->post("/api/detalle-ordenes/{$orden->detalles()->first()->id}/evidencia", [
                'tipo' => $tipo,
                'foto' => UploadedFile::fake()->image("{$tipo}.png"),
            ], ['Accept' => 'application/json'])
                ->assertOk()
                ->assertJsonPath('estado', $tipo === 'factura' ? 'completada' : 'abierta');
        }

        $this->assertDatabaseCount('evidencias', count(Evidencia::TIPOS));
        $this->assertDatabaseHas('ordenes', [
            'id' => $orden->id,
            'estado' => 'completada',
        ]);

        Sanctum::actingAs($admin);
        $this->getJson('/api/reportes/resumen?desde=no-es-fecha')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('desde');
        $this->getJson("/api/reportes/conductor/{$conductor->id}")
            ->assertOk()
            ->assertJsonPath('resumen.monto_total', 150)
            ->assertJsonPath('resumen.cantidad_ordenes', 1);
        $this->getJson("/api/reportes/gasolinera/{$gasolinera->id}")
            ->assertOk()
            ->assertJsonPath('resumen.monto_total', 150);
        $evidencia = Evidencia::firstOrFail();
        Sanctum::actingAs($conductorUser);
        $this->getJson("/api/evidencias/{$evidencia->id}")->assertForbidden();
        Sanctum::actingAs($admin);
        $this->getJson("/api/evidencias/{$evidencia->id}")->assertOk();
    }

    public function test_api_report_export_downloads_xlsx_via_excel_export(): void
    {
        Sanctum::actingAs($this->userWithRole('admin'));

        $response = $this->get('/api/reportes/exportar?tipo=resumen');
        $response
            ->assertOk()
            ->assertHeader(
                'Content-Type',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );
        $this->assertStringContainsString('.xlsx', $response->headers->get('Content-Disposition'));
    }

    public function test_api_admin_catalog_crud_and_write_permissions(): void
    {
        Sanctum::actingAs($this->userWithRole('admin'));
        $conductor = $this->postJson('/api/conductores', [
            'nombre' => 'Conductor API',
            'correo' => 'api-conductor@example.test',
            'contrasena' => self::PASSWORD,
            'telefono' => '555-0201',
            'cargo' => 'Operador',
        ])->assertCreated()
            ->assertJsonPath('usuario.name', 'Conductor API');
        $conductorId = $conductor->json('id');
        $this->putJson("/api/conductores/{$conductorId}", ['telefono' => '555-0202'])
            ->assertOk()
            ->assertJsonPath('telefono', '555-0202');
        $this->getJson("/api/conductores/{$conductorId}")->assertOk();
        $this->deleteJson("/api/conductores/{$conductorId}")->assertNoContent();

        $vehiculo = $this->postJson('/api/vehiculos', [
            'placa' => 'API-CRUD-1',
            'marca' => 'GEOCOM',
            'modelo' => 'Prueba',
            'rendimiento_km_litro' => 8.5,
        ])->assertCreated()
            ->assertJsonPath('rendimiento_km_litro', '8.50');
        $vehiculoId = $vehiculo->json('id');
        $this->putJson("/api/vehiculos/{$vehiculoId}", ['marca' => 'Actualizada'])
            ->assertOk()
            ->assertJsonPath('marca', 'Actualizada');
        $this->getJson('/api/vehiculos')->assertOk();
        $this->getJson("/api/vehiculos/{$vehiculoId}")->assertOk();
        $this->deleteJson("/api/vehiculos/{$vehiculoId}")->assertNoContent();

        $gasolinera = $this->postJson('/api/gasolineras', [
            'nombre' => 'Gasolinera API',
            'codigo_qr' => 'api-crud-qr',
        ])->assertCreated()
            ->assertJsonPath('codigo_qr', 'api-crud-qr');
        $gasolineraId = $gasolinera->json('id');
        $this->putJson("/api/gasolineras/{$gasolineraId}", ['nombre' => 'Gasolinera actualizada'])
            ->assertOk()
            ->assertJsonPath('nombre', 'Gasolinera actualizada');
        $this->getJson('/api/gasolineras')->assertOk();
        $this->getJson("/api/gasolineras/{$gasolineraId}")->assertOk();
        $this->deleteJson("/api/gasolineras/{$gasolineraId}")->assertNoContent();

        Sanctum::actingAs($this->userWithRole('supervisor'));
        $this->postJson('/api/conductores', [])->assertForbidden();
        $this->postJson('/api/vehiculos', [])->assertForbidden();
        $this->postJson('/api/gasolineras', [])->assertForbidden();
    }

    public function test_api_login_returns_mobile_identity_token_and_logout_revokes_it(): void
    {
        $admin = $this->userWithRole('admin');

        $login = $this->postJson('/api/login', [
            'correo' => $admin->email,
            'contrasena' => self::PASSWORD,
            'nombre_dispositivo' => 'Prueba móvil',
        ])->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expira', false)
            ->assertJsonPath('usuario.id', $admin->id)
            ->assertJsonPath('usuario.rol', 'admin');

        $token = $login->json('token');
        $this->withToken($token)->getJson('/api/yo')
            ->assertOk()
            ->assertJsonPath('id', $admin->id)
            ->assertJsonPath('rol', 'admin');
        $this->withToken($token)->postJson('/api/verificar-contrasena', [
            'contrasena' => self::PASSWORD,
        ])->assertOk()
            ->assertJsonPath('permitido', true);
        $this->withToken($token)->postJson('/api/logout')->assertNoContent();
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $admin->id,
            'name' => 'Prueba móvil',
        ]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/yo')->assertUnauthorized();
    }

    public function test_api_order_rehabilitation_requires_password_and_only_reopens_expired_orders(): void
    {
        $admin = $this->userWithRole('admin');
        $conductorUser = $this->userWithRole('conductor');
        $conductor = Conductor::create([
            'usuario_id' => $conductorUser->id,
            'telefono' => '555-0102',
            'cargo' => 'Operador',
        ]);
        $vehiculo = Vehiculo::create([
            'placa' => 'EXP-'.strtoupper(Str::random(6)),
            'marca' => 'GEOCOM',
            'modelo' => 'Prueba',
        ]);
        $gasolinera = Gasolinera::create([
            'nombre' => 'Estación vencida',
            'codigo_qr' => 'qr-'.Str::uuid(),
        ]);
        $solicitud = Solicitud::create([
            'conductor_id' => $conductor->id,
            'tipo_destino' => 'vehiculo',
            'vehiculo_id' => $vehiculo->id,
            'descripcion_actividad' => 'Solicitud vencida',
            'estado' => 'aprobada',
        ]);
        $orden = Orden::create([
            'numero_orden' => 'ORD-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
            'solicitud_id' => $solicitud->id,
            'conductor_id' => $conductor->id,
            'gasolinera_id' => $gasolinera->id,
            'asignado_por' => $admin->id,
            'estado' => 'vencida',
            'horas_vigencia' => 1,
        ]);

        Sanctum::actingAs($admin);
        $this->postJson("/api/ordenes/{$orden->id}/rehabilitar", [
            'horas_vigencia' => 2,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->postJson("/api/ordenes/{$orden->id}/rehabilitar", [
            'horas_vigencia' => 2,
            'password' => 'wrong-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->postJson("/api/ordenes/{$orden->id}/rehabilitar", [
            'horas_vigencia' => 2,
            'password' => self::PASSWORD,
        ])->assertOk()
            ->assertJsonPath('estado', 'abierta_tarde')
            ->assertJsonPath('horas_vigencia', 2);

        $this->assertDatabaseHas('ordenes', [
            'id' => $orden->id,
            'estado' => 'abierta_tarde',
            'horas_vigencia' => 2,
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $roleModel = Rol::firstOrCreate(
            ['nombre' => $role],
            ['etiqueta' => ucfirst($role)]
        );
        $user->roles()->attach($roleModel->id, ['activo' => true]);

        return $user;
    }
}
