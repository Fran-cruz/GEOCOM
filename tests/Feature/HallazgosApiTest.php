<?php

namespace Tests\Feature;

use App\Models\{Conductor, Gasolinera, Orden, Rol, Solicitud, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Auth, Notification, Storage};
use Tests\TestCase;

class HallazgosApiTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'PruebaApi123';

    private function usuario(string $rol): User
    {
        $usuario = User::factory()->create(['password' => self::CLAVE]);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol], ['etiqueta' => $rol])->id);

        return $usuario;
    }

    private function conductor(): Conductor
    {
        return $this->usuario('conductor')->conductor()->create([
            'telefono' => '9999-9999',
            'cargo' => 'tecnico',
        ]);
    }

    private function token(string $token): void
    {
        Auth::forgetGuards();
        $this->withToken($token);
    }

    public function test_desactivar_conductor_revoca_su_token_y_bloquea_el_login(): void
    {
        $conductor = $this->conductor();
        $anterior = $conductor->usuario->createToken('movil')->plainTextToken;
        $this->token($this->usuario('admin')->createToken('admin')->plainTextToken);
        $this->deleteJson("/api/conductores/{$conductor->id}")->assertNoContent();

        $this->token($anterior);
        $this->getJson('/api/vehiculos')->assertUnauthorized();
        $this->postJson('/api/login', [
            'correo' => $conductor->usuario->email,
            'contrasena' => self::CLAVE,
        ])->assertForbidden();
    }

    public function test_login_normaliza_correos_y_limita_intentos(): void
    {
        $usuario = $this->usuario('admin');
        $usuario->update(['email' => strtoupper($usuario->email)]);
        $datos = ['correo' => ' ' . $usuario->email . ' ', 'contrasena' => self::CLAVE];
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', $datos)->assertOk()->assertJsonPath('expira', true);
        }
        $this->postJson('/api/login', $datos)->assertStatus(429)->assertHeader('Retry-After');
        $this->assertSame(3, $usuario->tokens()->count());
    }

    public function test_login_devuelve_la_misma_respuesta_para_credenciales_invalidas(): void
    {
        $usuario = $this->usuario('admin');
        $datos = ['correo' => $usuario->email, 'contrasena' => 'ClaveIncorrecta123'];
        $conocido = $this->postJson('/api/login', $datos)->assertUnauthorized()->json();

        $datos['correo'] = 'cuenta-inexistente@example.com';
        $this->postJson('/api/login', $datos)->assertUnauthorized()->assertExactJson($conocido);
    }

    public function test_verificacion_de_contrasena_tiene_limite_por_usuario(): void
    {
        $usuario = $this->usuario('admin');
        $this->token($usuario->createToken('primer dispositivo')->plainTextToken);
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/verificar-contrasena', ['contrasena' => self::CLAVE])->assertOk();
        }

        $this->token($usuario->createToken('segundo dispositivo')->plainTextToken);
        $this->postJson('/api/verificar-contrasena', ['contrasena' => self::CLAVE])
            ->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_tokens_antiguos_y_reinicio_de_contrasena(): void
    {
        $admin = $this->usuario('admin');
        $viejo = $admin->createToken('antiguo');
        $viejo->accessToken->forceFill(['created_at' => now()->subDays(31)])->save();
        $this->token($viejo->plainTextToken);
        $this->getJson('/api/yo')->assertUnauthorized();

        $this->token($admin->createToken('actual')->plainTextToken);
        $datos = ['contrasena' => 'NuevaClave123'];
        $this->putJson("/api/usuarios/{$admin->id}/contrasena", $datos)->assertUnprocessable();
        $otro = $this->usuario('contabilidad');
        $this->putJson("/api/usuarios/{$otro->id}/contrasena", $datos)
            ->assertUnprocessable()->assertJsonValidationErrors('contrasena_admin');
    }

    public function test_validacion_de_entradas_y_desactivacion_administrativa(): void
    {
        $admin = $this->usuario('admin');
        $this->token($admin->createToken('admin')->plainTextToken);
        $this->putJson('/api/perfil', ['nombre' => 'Persona 9', 'telefono' => 'abc'])
            ->assertUnprocessable()->assertJsonValidationErrors(['nombre', 'telefono']);
        $this->putJson("/api/usuarios/{$admin->id}/estado", [
            'activo' => false, 'contrasena_admin' => self::CLAVE,
        ])->assertUnprocessable();

        $contabilidad = $this->usuario('contabilidad');
        $anterior = $contabilidad->createToken('anterior')->plainTextToken;
        $this->putJson("/api/usuarios/{$contabilidad->id}/estado", [
            'activo' => false, 'contrasena_admin' => self::CLAVE,
        ])->assertOk();
        $this->token($anterior);
        $this->getJson('/api/yo')->assertUnauthorized();
    }

    public function test_orden_rehabilitada_respeta_qr_y_preserva_justificacion(): void
    {
        Notification::fake();
        Storage::fake('local');
        $admin = $this->usuario('admin');
        $conductor = $this->conductor();
        $solicitud = Solicitud::create([
            'conductor_id' => $conductor->id,
            'tipo_destino' => 'mgp',
            'descripcion_mgp' => 'Generador',
            'descripcion_actividad' => 'Trabajo en campo',
        ]);
        $gasolinera = Gasolinera::create([
            'nombre' => 'Estación Central',
            'codigo_qr' => 'ESTACION_CENTRAL',
            'requiere_qr' => true,
        ]);
        $this->token($admin->createToken('admin')->plainTextToken);
        $datos = [
            'solicitud_id' => $solicitud->id,
            'gasolinera_id' => $gasolinera->id,
            'horas_vigencia' => 1,
            'detalles' => [['tipo_destino' => 'vehiculo', 'monto' => 500]],
        ];
        $this->postJson('/api/ordenes', $datos)->assertUnprocessable()->assertJsonValidationErrors('detalles');
        $datos['detalles'][0] = ['tipo_destino' => 'mgp', 'monto' => 500, 'descripcion_mgp' => 'Otra descripción'];
        $id = $this->postJson('/api/ordenes', $datos)->assertCreated()
            ->assertJsonPath('detalles.0.descripcion_mgp', 'Generador')->json('id');
        $this->postJson('/api/ordenes', $datos)->assertUnprocessable();
        $this->postJson("/api/solicitudes/{$solicitud->id}/rechazar")->assertUnprocessable();

        $orden = Orden::findOrFail($id);
        $orden->update(['estado' => 'vencida']);
        $this->postJson("/api/ordenes/{$id}/rehabilitar", ['horas_vigencia' => 1])
            ->assertOk()->assertJsonPath('estado', 'pendiente')->assertJsonPath('vence_apertura', null);

        $this->token($conductor->usuario->createToken('movil')->plainTextToken);
        $this->postJson("/api/ordenes/{$id}/abrir")->assertUnprocessable();
        $this->postJson('/api/ordenes/escanear', ['codigo_qr' => $gasolinera->codigo_qr])
            ->assertOk()->assertJsonPath('estado', 'abierta_tarde');

        $detalle = $orden->detalles()->firstOrFail();
        foreach (['bomba' => 'Primera justificación', 'tablero' => 'Segundo motivo'] as $tipo => $texto) {
            $this->post("/api/detalle-ordenes/{$detalle->id}/evidencia", [
                'tipo' => $tipo, 'justificacion' => $texto, 'foto' => UploadedFile::fake()->image('foto.jpg'),
            ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('justificacion', 'Primera justificación');
        }

        $this->post("/api/detalle-ordenes/{$detalle->id}/evidencia", [
            'tipo' => 'bomba', 'foto' => UploadedFile::fake()->image('repetida.jpg'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertSame(2, $detalle->evidencias()->count());

        $orden->update(['estado' => 'completada_tarde', 'fecha_completada' => '2026-12-01 02:00:00']);
        $this->token($admin->createToken('reportes')->plainTextToken);
        $this->getJson('/api/reportes/resumen?desde=2026-11-30&hasta=2026-11-30')
            ->assertOk()->assertJsonPath('por_mes.0.mes', '2026-11');

        $exportacion = $this->getJson('/api/reportes/exportar?tipo=resumen&desde=2026-11-30&hasta=2026-11-30')
            ->assertOk()->assertDownload();
        $ruta = tempnam(sys_get_temp_dir(), 'geocom-xlsx-');
        try {
            file_put_contents($ruta, $exportacion->streamedContent());
            $libro = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($ruta);
            $hoja = $libro->getSheetByName('Ordenes');
            $this->assertSame('30/11/2026 20:00', $hoja->getCell('A2')->getFormattedValue());
            $libro->disconnectWorksheets();
        } finally {
            unlink($ruta);
        }
    }

    public function test_filtros_invalidos_y_rango_maximo_de_reportes(): void
    {
        $this->token($this->usuario('admin')->createToken('reportes')->plainTextToken);
        $this->getJson('/api/ordenes?estado=pendiente,mal&conductor_id=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['estado', 'conductor_id']);
        $this->getJson('/api/ordenes?estado=pendiente,abierta')->assertOk();
        $this->getJson('/api/reportes/resumen?desde=2025-01-01&hasta=2026-01-02')
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');
        $this->getJson('/api/reportes/resumen?desde=2025-01-01&hasta=2026-01-01')->assertOk();
        $this->getJson('/api/reportes/exportar?tipo=resumen')->assertOk()->assertDownload();
    }
}
