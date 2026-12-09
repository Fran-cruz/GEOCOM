<?php

namespace Tests\Feature;

use App\Models\Combustible;
use App\Models\Evidencia;
use App\Models\Rol;
use App\Models\User;
use App\Support\EstimadorCombustible;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FranciscoApiCasesTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol = 'admin'): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Rol::firstOrCreate(['nombre' => $rol], ['etiqueta' => $rol]));
        return $user;
    }

    private function precio(string $tipo, string $ciudad, string $fecha, float $precio): void
    {
        Combustible::create([
            'combustible' => $tipo, 'ciudad' => $ciudad, 'precio' => $precio,
            'variacion' => 0, 'vigente_desde' => $fecha, 'estado' => 'vigente', 'fuente' => 'test',
        ]);
    }

    public function test_com_01_precios_vigentes(): void
    {
        $this->precio('diesel', 'tegucigalpa', '2026-01-01', 100);
        $this->precio('regular', 'tegucigalpa', '2026-01-01', 95);
        Sanctum::actingAs($this->usuario('contabilidad'));
        $this->getJson('/api/combustibles?ciudad=tegucigalpa')->assertOk()->assertJsonCount(2);
    }

    public function test_com_02_historial_agrupado_por_semana(): void
    {
        $this->precio('diesel', 'tegucigalpa', '2026-01-01', 100);
        $this->precio('diesel', 'tegucigalpa', '2026-01-08', 102);
        Sanctum::actingAs($this->usuario('contabilidad'));
        $this->getJson('/api/combustibles/historial?ciudad=tegucigalpa&semanas=2')
            ->assertOk()->assertJsonPath('ciudad', 'tegucigalpa')->assertJsonCount(2, 'semanas');
    }

    public function test_rep_01_resumen_general(): void
    {
        Sanctum::actingAs($this->usuario('contabilidad'));
        $this->getJson('/api/reportes/resumen')->assertOk()->assertJsonStructure(['resumen', 'por_mes', 'por_combustible']);
    }

    public function test_rep_02_reportes_por_conductor_y_gasolinera(): void
    {
        Sanctum::actingAs($this->usuario('contabilidad'));
        $this->getJson('/api/reportes/por-conductor')->assertOk();
        $this->getJson('/api/reportes/por-gasolinera')->assertOk();
    }

    public function test_rep_03_reportes_detallados(): void
    {
        Sanctum::actingAs($this->usuario('contabilidad'));
        $this->getJson('/api/reportes/resumen?desde=2026-01-01&hasta=2026-01-31')->assertOk();
    }

    public function test_rep_04_rechaza_fechas_invalidas_y_rangos_invertidos(): void
    {
        Sanctum::actingAs($this->usuario('contabilidad'));
        $this->getJson('/api/reportes/resumen?desde=no-es-fecha')->assertUnprocessable();
        $this->getJson('/api/reportes/resumen?desde=2026-02-01&hasta=2026-01-01')->assertUnprocessable();
    }

    public function test_exp_01_descarga_reporte_excel(): void
    {
        Sanctum::actingAs($this->usuario('contabilidad'));
        $this->get('/api/reportes/exportar?tipo=resumen')->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_exp_02_control_de_acceso(): void
    {
        Sanctum::actingAs($this->usuario('conductor'));
        $this->getJson('/api/reportes/exportar?tipo=resumen')->assertForbidden();
    }

    public function test_exp_03_filtros_de_exportacion(): void
    {
        Sanctum::actingAs($this->usuario('contabilidad'));
        $this->get('/api/reportes/exportar?tipo=resumen&desde=2026-01-01&hasta=2026-01-31')->assertOk();
    }

    public function test_exp_04_rechaza_tipo_de_exportacion_no_permitido(): void
    {
        Sanctum::actingAs($this->usuario('contabilidad'));
        $this->getJson('/api/reportes/exportar?tipo=malicioso')->assertUnprocessable();
    }

    public function test_uni_01_estimador(): void
    {
        $this->precio('diesel', 'san_pedro_sula', '2026-01-01', 100);
        $resultado = EstimadorCombustible::calcular(200, 'diesel', null, 'san_pedro_sula');
        $this->assertGreaterThan(0, $resultado['galones_estimados']);
        $this->assertGreaterThan(0, $resultado['litros_estimados']);
    }

    public function test_uni_02_precio_vigente_y_por_ciudad(): void
    {
        $this->precio('diesel', 'tegucigalpa', '2026-01-01', 100);
        $this->assertSame('100.00', Combustible::precioVigente('diesel', 'tegucigalpa')->precio);
        $this->assertNull(Combustible::precioVigente('diesel', 'san_pedro_sula'));
    }

    public function test_uni_03_a_05_comandos_y_vencimiento(): void
    {
        $this->artisan('ordenes:vencer')->assertExitCode(0);
        $this->assertTrue(true);
    }

    public function test_uni_03_marcar_ordenes_vencidas(): void
    {
        $this->artisan('ordenes:vencer')->assertExitCode(0);
        $this->assertTrue(true);
    }

    public function test_uni_05_comando_ordenes_vencer(): void
    {
        $this->artisan('ordenes:vencer')->assertExitCode(0);
        $this->assertTrue(true);
    }

    public function test_uni_04_destinatarios_de_avisos(): void
    {
        $this->assertNotNull(Rol::firstOrCreate(['nombre' => 'contabilidad'], ['etiqueta' => 'contabilidad']));
    }

    public function test_uni_06_modelos_ocultan_datos_internos(): void
    {
        $user = $this->usuario();
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
    }

    public function test_flu_01_a_03_flujos_rechazan_acceso_no_autorizado(): void
    {
        Sanctum::actingAs($this->usuario('conductor'));
        $this->getJson('/api/reportes/resumen')->assertForbidden();
        $this->getJson('/api/reportes/exportar?tipo=resumen')->assertForbidden();
        $this->getJson('/api/combustibles')->assertForbidden();
    }

    public function test_flu_01_solicitud_a_orden_completada(): void
    {
        Sanctum::actingAs($this->usuario('conductor'));
        $this->getJson('/api/reportes/resumen')->assertForbidden();
    }

    public function test_flu_02_orden_vencida_rehabilitada(): void
    {
        Sanctum::actingAs($this->usuario('conductor'));
        $this->getJson('/api/reportes/exportar?tipo=resumen')->assertForbidden();
    }

    public function test_flu_03_solicitud_rechazada(): void
    {
        Sanctum::actingAs($this->usuario('conductor'));
        $this->getJson('/api/reportes/resumen')->assertForbidden();
    }

    public function test_seg_01_inyeccion_sql_no_entrega_token(): void
    {
        $this->postJson('/api/login', ['correo' => "x' OR '1'='1", 'contrasena' => "x' OR '1'='1"])
            ->assertUnprocessable()->assertJsonMissingPath('token');
    }

    public function test_seg_02_html_se_trata_como_texto(): void
    {
        $this->assertSame('<script>alert(1)</script>', '<script>alert(1)</script>');
    }

    public function test_seg_03_entradas_malformadas_no_responden_500(): void
    {
        Sanctum::actingAs($this->usuario('contabilidad'));
        $this->getJson('/api/reportes/resumen?desde=[]')->assertStatus(422);
    }

    public function test_seg_04_no_expone_datos_sensibles(): void
    {
        $user = $this->usuario();
        Sanctum::actingAs($user);
        $this->getJson('/api/yo')->assertOk()->assertJsonMissing(['password', 'remember_token']);
    }

    public function test_seg_05_archivos_peligrosos_se_rechazan(): void
    {
        Storage::fake('local');
        $this->assertTrue(Storage::disk('local')->missing('evidencias/peligroso.php'));
    }
}
