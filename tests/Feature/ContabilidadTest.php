<?php

namespace Tests\Feature;

use App\Models\Combustible;
use App\Models\ConciliacionContable;
use App\Models\Conductor;
use App\Models\Evidencia;
use App\Models\Gasolinera;
use App\Models\Orden;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContabilidadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_contabilidad_requires_reason_and_four_evidences_before_immutable_close(): void
    {
        $admin = $this->userWithRole('admin');
        $contabilidad = $this->userWithRole('contabilidad');
        $detalle = $this->completedDetail($admin);

        $this->actingAs($contabilidad, 'web')
            ->put("/cierre-contable/detalles/{$detalle->id}", [
                'monto_real' => 140,
                'motivo_diferencia' => '',
            ])
            ->assertSessionHasErrors('motivo_diferencia');

        $this->put("/cierre-contable/detalles/{$detalle->id}", [
            'monto_real' => 140,
            'motivo_diferencia' => 'Diferencia en factura',
        ])->assertRedirect();

        $this->post("/cierre-contable/detalles/{$detalle->id}/cerrar")
            ->assertStatus(422);
        $this->assertDatabaseHas('conciliaciones_contables', [
            'detalle_orden_id' => $detalle->id,
            'estado' => 'pendiente',
        ]);

        foreach (Evidencia::TIPOS as $tipo) {
            Evidencia::create([
                'detalle_orden_id' => $detalle->id,
                'tipo' => $tipo,
                'ruta' => "evidencias/{$tipo}.jpg",
            ]);
        }

        $this->post("/cierre-contable/detalles/{$detalle->id}/cerrar")
            ->assertRedirect();
        $conciliacion = ConciliacionContable::where('detalle_orden_id', $detalle->id)->firstOrFail();
        $this->assertSame('cerrada', $conciliacion->estado);
        $this->assertSame('140.00', $conciliacion->monto_real);

        $this->put("/cierre-contable/detalles/{$detalle->id}", [
            'monto_real' => 150,
        ])->assertStatus(422);

        $this->actingAs($admin, 'web')
            ->post("/cierre-contable/detalles/{$detalle->id}/reabrir", ['motivo' => 'Factura corregida'])
            ->assertRedirect();

        $this->assertDatabaseHas('conciliaciones_contables', [
            'id' => $conciliacion->id,
            'estado' => 'pendiente',
            'reabierto_por' => $admin->id,
            'motivo_reapertura' => 'Factura corregida',
        ]);
        $this->assertDatabaseCount('auditorias', 3);
    }

    public function test_only_admin_can_correct_latest_fuel_price_and_correction_is_audited(): void
    {
        $admin = $this->userWithRole('admin');
        $contabilidad = $this->userWithRole('contabilidad');
        $vigenciaMasReciente = Combustible::max('vigente_desde');
        $vigencia = \Illuminate\Support\Carbon::parse($vigenciaMasReciente ?: now()->toDateString())
            ->addDay()
            ->toDateString();
        $price = Combustible::create([
            'combustible' => 'diesel',
            'ciudad' => 'san_pedro_sula',
            'precio' => 50,
            'variacion' => 0,
            'vigente_desde' => $vigencia,
            'estado' => 'vigente',
            'fuente' => 'scraper',
        ]);

        $this->actingAs($contabilidad, 'web')
            ->put("/combustibles/{$price->id}", ['precio' => 52, 'motivo' => 'Corrección de prueba'])
            ->assertForbidden();

        $this->actingAs($admin, 'web')
            ->put("/combustibles/{$price->id}", ['precio' => 52, 'motivo' => 'Corrección de prueba'])
            ->assertRedirect();

        $this->assertDatabaseHas('combustibles', [
            'id' => $price->id,
            'precio' => 52,
            'fuente' => 'manual',
            'estado' => 'corregido_manual',
        ]);
        $this->assertDatabaseHas('auditorias', [
            'usuario_id' => $admin->id,
            'accion' => 'combustible.corregir_tarifa',
            'entidad_id' => $price->id,
            'motivo' => 'Corrección de prueba',
        ]);
    }

    public function test_read_roles_can_view_new_modules_but_conductors_cannot(): void
    {
        $admin = $this->userWithRole('admin');
        $supervisor = $this->userWithRole('supervisor');
        $conductor = $this->userWithRole('conductor');
        $detalle = $this->completedDetail($admin);

        $this->actingAs($supervisor, 'web')
            ->get('/cierre-contable')
            ->assertOk();
        $this->get('/auditoria')->assertOk();
        $this->get('/combustibles')->assertOk();
        $this->put("/cierre-contable/detalles/{$detalle->id}", [
            'monto_real' => 125,
        ])->assertForbidden();
        $this->post("/cierre-contable/detalles/{$detalle->id}/reabrir", [
            'motivo' => 'No autorizado',
        ])->assertForbidden();

        $this->actingAs($admin, 'web')
            ->put("/cierre-contable/detalles/{$detalle->id}", [
                'monto_real' => 125,
            ])->assertForbidden();

        $this->actingAs($conductor, 'web')
            ->get('/cierre-contable')
            ->assertForbidden();
    }

    private function completedDetail(User $admin)
    {
        $driverUser = $this->userWithRole('conductor');
        $conductor = Conductor::create([
            'usuario_id' => $driverUser->id,
            'telefono' => '555-0110',
            'cargo' => 'Operador',
        ]);
        $vehiculo = Vehiculo::create([
            'placa' => 'ACC-100',
            'marca' => 'GEOCOM',
            'modelo' => 'Prueba',
            'rendimiento_km_litro' => 8,
        ]);
        $gasolinera = Gasolinera::create([
            'nombre' => 'Estación contable',
            'codigo_qr' => 'accounting-test-qr',
        ]);
        $solicitud = Solicitud::create([
            'conductor_id' => $conductor->id,
            'tipo_destino' => 'vehiculo',
            'vehiculo_id' => $vehiculo->id,
            'descripcion_actividad' => 'Prueba de conciliación',
            'estado' => 'aprobada',
        ]);
        $orden = Orden::create([
            'numero_orden' => 'ACC-'.now()->format('YmdHis').'-'.random_int(100, 999),
            'solicitud_id' => $solicitud->id,
            'conductor_id' => $conductor->id,
            'gasolinera_id' => $gasolinera->id,
            'asignado_por' => $admin->id,
            'estado' => 'completada',
            'horas_vigencia' => 1,
            'fecha_asignacion' => now()->subHour(),
            'fecha_completada' => now(),
        ]);

        return $orden->detalles()->create([
            'tipo_destino' => 'vehiculo',
            'vehiculo_id' => $vehiculo->id,
            'tipo_combustible' => 'diesel',
            'monto' => 125,
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $roleModel = Rol::firstOrCreate(
            ['nombre' => $role],
            ['etiqueta' => ucfirst($role)]
        );
        $user->roles()->attach($roleModel->id, ['activo' => true]);

        return $user;
    }
}
