<?php

namespace Tests\Feature;

use App\Support\OrdenAuditoriaJson;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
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
            'ciudad' => 'tegucigalpa',
            'horas_vigencia' => 2,
            'password' => 'confirmed-password',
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
            && $request['solicitud_id'] === 17
            && $request['password'] === 'confirmed-password');
    }

    public function test_order_creation_from_a_request_returns_to_requests_with_the_created_order(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'ordenes' && $request->method() === 'POST'
            ? Http::response(['data' => ['id' => 81, 'numero_orden' => 'ORD-20261207-A1B2C']], 201)
            : null);
        $this->signInToPortal();

        $this->post('/ordenes', [
            'solicitud_id' => 17,
            'gasolinera_id' => 6,
            'ciudad' => 'SPS',
            'return_to' => 'solicitudes',
            'password' => 'confirmed-password',
            'horas_vigencia' => 2,
            'detalles' => [[
                'tipo_destino' => 'vehiculo',
                'vehiculo_id' => 8,
                'monto' => 120,
            ]],
        ])->assertRedirect('/solicitudes')
            ->assertSessionMissing('success')
            ->assertSessionHas('order_created_id', 81)
            ->assertSessionHas('order_created_solicitud_id', 17);

        $this->get('/solicitudes')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ordenCreada.id', 81)
                ->where('ordenCreada.numero_orden', 'ORD-20261207-A1B2C')
                ->where('ordenCreada.solicitud_id', 17));

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/ordenes')
            && $request['ciudad'] === 'san_pedro_sula'
            && $request['password'] === 'confirmed-password'
            && ! array_key_exists('return_to', $request->data()));
    }

    public function test_missing_order_detail_from_api_returns_a_clear_portal_404(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'ordenes/999'
            ? Http::response(['message' => 'Not Found'], 404)
            : null);
        $this->signInToPortal();

        $this->get('/ordenes/999')
            ->assertNotFound()
            ->assertSee('La orden solicitada no existe en GESTCOM.');
    }

    public function test_order_confirmation_has_no_link_when_api_does_not_return_an_order_id(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'ordenes' && $request->method() === 'POST'
            ? Http::response(['message' => 'Orden creada'], 201)
            : null);
        $this->signInToPortal();

        $this->post('/ordenes', [
            'solicitud_id' => 17,
            'gasolinera_id' => 6,
            'ciudad' => 'tegucigalpa',
            'return_to' => 'solicitudes',
            'password' => 'confirmed-password',
            'horas_vigencia' => 2,
            'detalles' => [[
                'tipo_destino' => 'vehiculo',
                'vehiculo_id' => 8,
                'monto' => 120,
            ]],
        ])->assertRedirect('/solicitudes')
            ->assertSessionMissing('order_created_id')
            ->assertSessionHas('order_created_solicitud_id', 17);

        $this->get('/solicitudes')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ordenCreada.id', null)
                ->where('ordenCreada.solicitud_id', 17));
    }

    public function test_pending_order_edit_is_sent_to_railway_and_audited_after_success(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geocom-order-audit-');
        $this->assertNotFalse($path);
        $auditStore = new OrdenAuditoriaJson($path);
        $order = [
            'id' => 42,
            'numero_orden' => 'ORD-20261205-ABC12',
            'estado' => 'pendiente',
            'gasolinera_id' => 5,
            'gasolinera' => ['id' => 5, 'nombre' => 'Estación anterior'],
            'horas_vigencia' => 2,
            'observaciones' => 'Antes',
            'detalles' => [[
                'tipo_destino' => 'vehiculo',
                'vehiculo_id' => 8,
                'monto' => 100,
            ]],
            'monto_total' => 100,
        ];
        $this->fakeGeocomApi(function (Request $request, string $path) use (&$order) {
            if ($path === 'ordenes/42' && $request->method() === 'GET') {
                return Http::response(['data' => $order]);
            }
            if ($path === 'ordenes/42' && $request->method() === 'PUT') {
                $payload = $request->data();
                $order = array_replace($order, $payload);
                $order['gasolinera'] = ['id' => $order['gasolinera_id'], 'nombre' => 'Estación actualizada'];
                $order['monto_total'] = 150;

                return Http::response(['data' => $order], 200);
            }
            if ($path === 'ordenes' && $request->method() === 'GET') {
                return Http::response(['data' => [$order]]);
            }

            return null;
        });
        app()->instance(OrdenAuditoriaJson::class, $auditStore);
        $this->signInToPortal();

        try {
            $this->put('/ordenes/42', [
                'gasolinera_id' => 7,
                'horas_vigencia' => 1,
                'observaciones' => 'Actualizado',
                'detalles' => [[
                    'tipo_destino' => 'vehiculo',
                    'vehiculo_id' => 8,
                    'monto_autorizado' => 150,
                ]],
            ])->assertRedirect()
                ->assertSessionHas('success', 'La orden fue actualizada en Railway.');

            Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
                && str_ends_with($request->url(), '/api/ordenes/42')
                && $request['gasolinera_id'] === 7
                && $request['detalles'][0]['monto'] === 150);

            $this->get('/ordenes/42')->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('orden.gasolinera_id', 7)
                    ->where('orden.horas_vigencia', 1)
                    ->where('orden.detalles.0.monto', 150)
                    ->where('puede_editar', true)
                    ->where('auditorias.0.orden_id', 42)
                    ->where('auditorias.0.numero_orden', 'ORD-20261205-ABC12')
                    ->where('auditorias.0.usuario_nombre', 'Portal User')
                    ->where('auditorias.0.cambios.0.campo', 'gasolinera_id')
                    ->where('auditorias.0.cambios.0.anterior', '#5')
                    ->where('auditorias.0.cambios.0.nuevo', '#7')
                    ->where('auditorias.0.cambios.2.campo', 'observaciones')
                    ->where('auditorias.0.cambios.2.anterior', 'Antes')
                    ->where('auditorias.0.cambios.2.nuevo', 'Actualizado')
                    ->where('auditorias.0.cambios.3.campo', 'detalles.0.monto_autorizado')
                    ->where('auditorias.0.cambios.3.anterior', '100.00')
                    ->where('auditorias.0.cambios.3.nuevo', '150.00'));

            $this->get('/auditoria?buscar=ORD-20261205-ABC12')->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('auditorias.0.orden_id', 42)
                    ->where('auditorias.0.admin_nombre', 'Portal User')
                    ->where('auditorias.0.cambios.0.campo', 'gasolinera_id'));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_railway_422_is_shown_without_writing_an_order_audit(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geocom-order-audit-');
        $this->assertNotFalse($path);
        $auditStore = new OrdenAuditoriaJson($path);
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path === 'ordenes/42' && $request->method() === 'GET') {
                return Http::response(['data' => [
                    'id' => 42,
                    'estado' => 'pendiente',
                    'gasolinera_id' => 5,
                    'horas_vigencia' => 2,
                    'detalles' => [['tipo_destino' => 'vehiculo', 'vehiculo_id' => 8, 'monto' => 100]],
                ]]);
            }
            if ($path === 'ordenes/42' && $request->method() === 'PUT') {
                return Http::response([
                    'message' => 'La orden ya fue abierta por el conductor.',
                    'errors' => ['estado' => ['La orden ya fue abierta por el conductor.']],
                ], 422);
            }

            return null;
        });
        app()->instance(OrdenAuditoriaJson::class, $auditStore);
        $this->signInToPortal();

        try {
            $this->put('/ordenes/42', [
                'detalles' => [[
                    'tipo_destino' => 'vehiculo',
                    'vehiculo_id' => 8,
                    'monto' => 150,
                ]],
            ])->assertRedirect()
                ->assertSessionHasErrors([
                    'estado' => 'La orden ya fue abierta por el conductor.',
                ]);

            Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
                && str_ends_with($request->url(), '/api/ordenes/42'));
            $this->assertSame([], $auditStore->all());
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_order_edits_are_rejected_after_the_order_is_no_longer_pending(): void
    {
        $states = ['abierta', 'abierta_tarde', 'completada', 'completada_tarde', 'vencida', 'cancelada'];
        $this->fakeGeocomApi(function (Request $request, string $path) use ($states) {
            if (preg_match('#^ordenes/(\\d+)$#', $path, $matches)) {
                return Http::response(['data' => [
                    'id' => (int) $matches[1],
                    'estado' => $states[(int) $matches[1] - 1],
                ]]);
            }

            return null;
        });
        $this->signInToPortal();

        foreach ($states as $index => $state) {
            $orderId = $index + 1;
            $this->put("/ordenes/{$orderId}", ['gasolinera_id' => 9])
                ->assertSessionHasErrors([
                    'estado' => 'Solo se pueden editar órdenes que aún no han sido abiertas por el conductor.',
                ]);
        }

        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
    }

    public function test_order_audit_is_saved_as_json_and_searchable_without_a_database(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geocom-order-audit-');
        $this->assertNotFalse($path);
        $auditStore = new OrdenAuditoriaJson($path);
        $record = [
            'orden_original_id' => 42,
            'orden_nueva_id' => 81,
            'numero_orden_original' => 'ORD-OLD-42',
            'numero_orden_nueva' => 'ORD-NEW-81',
            'admin_id' => 7,
            'admin_nombre' => 'Portal User',
            'fecha' => '2026-12-05T12:30:00-06:00',
            'cambios' => [[
                'campo' => 'gasolinera_id',
                'etiqueta' => 'Gasolinera',
                'anterior' => '#5',
                'nuevo' => '#7',
            ]],
        ];

        try {
            $auditStore->append($record);
            app()->instance(OrdenAuditoriaJson::class, $auditStore);
            $this->signInToPortal();

            $this->get('/auditoria?buscar=ORD-NEW-81')->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Auditoria/Index')
                    ->where('auditorias.0.orden_original_id', 42)
                    ->where('auditorias.0.orden_nueva_id', 81)
                    ->where('auditorias.0.admin_nombre', 'Portal User')
                    ->where('auditorias.0.cambios.0.anterior', '#5')
                    ->where('auditorias.0.cambios.0.nuevo', '#7')
                    ->where('filters.buscar', 'ORD-NEW-81'));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_vehicle_filters_are_applied_to_the_complete_railway_list(): void
    {
        $vehicles = [
            [
                'id' => 2,
                'placa' => 'ABC-999',
                'marca' => 'Toyota',
                'modelo' => 'Hilux',
                'anio' => 2021,
                'tipo_combustible' => 'diesel',
                'activo' => true,
            ],
            [
                'id' => 3,
                'placa' => 'GHI-444',
                'marca' => 'Honda',
                'modelo' => 'Civic',
                'anio' => 2022,
                'tipo_combustible' => 'super',
                'activo' => true,
            ],
        ];
        $inactiveVehicles = [
            [
                'id' => 1,
                'placa' => 'ABC-123',
                'marca' => 'Toyota',
                'modelo' => 'Corolla',
                'anio' => 2020,
                'tipo_combustible' => 'diesel',
            ],
            [
                'id' => 2,
                'placa' => 'ABC-999',
                'marca' => 'Toyota',
                'modelo' => 'Hilux',
                'anio' => 2021,
                'tipo_combustible' => 'diesel',
            ],
            [
                'id' => 4,
                'placa' => 'GHI-222',
                'marca' => 'Toyota',
                'modelo' => 'LPG',
                'anio' => 2020,
                'tipo_combustible' => 'GS LPG',
            ],
        ];
        $this->fakeGeocomApi(function (Request $request, string $path) use ($vehicles, $inactiveVehicles) {
            if ($path !== 'vehiculos') {
                return null;
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if (($query['estado'] ?? null) === 'inactivos') {
                return Http::response(array_map(
                    fn ($vehicle) => [...$vehicle, 'activo' => false],
                    $inactiveVehicles
                ));
            }

            return Http::response(array_map(
                fn ($vehicle) => [...$vehicle, 'activo' => true],
                $vehicles
            ));
        });
        $this->signInToPortal();

        $this->get('/vehiculos?placa=abc&buscar=TOYOTA&tipo_combustible=diesel&activo=0')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('vehiculos.total', 1)
                ->where('vehiculos.data.0.id', 1)
                ->where('vehiculos.data.0.activo', false)
                ->where('filtros.activo', '0'));
        $this->get('/vehiculos?buscar=toyota&activo=true')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('vehiculos.total', 1)
                ->where('vehiculos.data.0.id', 2)
                ->where('filtros.activo', '1'));
        $this->get('/vehiculos?buscar=toyota')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('vehiculos.total', 3)
                ->where('vehiculos.data.0.id', 2));
        $this->get('/vehiculos?buscar=2020')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('vehiculos.total', 2)
                ->where('vehiculos.data.0.id', 1));
        $this->get('/vehiculos?tipo_combustible=super')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('vehiculos.total', 1)
                ->where('vehiculos.data.0.id', 3));

        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/vehiculos')
                && ($query['estado'] ?? null) === 'inactivos'
                && (string) ($query['per_page'] ?? '') === '100'
                && (string) ($query['page'] ?? '') === '1'
                && ! isset($query['placa'], $query['buscar'], $query['tipo_combustible'], $query['activo']);
        });
        Http::assertNotSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/vehiculos')
                && isset($query['incluir_inactivos']);
        });
    }

    public function test_deactivating_a_vehicle_sends_false_and_returns_to_the_current_inactive_filter(): void
    {
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path === 'vehiculos/90' && $request->method() === 'PUT') {
                return Http::response(['id' => 90, 'activo' => false]);
            }
            if ($path === 'vehiculos' && $request->method() === 'GET') {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

                return Http::response(($query['estado'] ?? null) === 'inactivos' ? [[
                    'id' => 90,
                    'placa' => 'ABC-90',
                    'marca' => 'Toyota',
                    'modelo' => 'Corolla',
                    'tipo_combustible' => 'diesel',
                    'activo' => false,
                ]] : []);
            }

            return null;
        });
        $this->signInToPortal();

        $this->from('/vehiculos?activo=0&buscar=Toyota')
            ->put('/vehiculos/90', ['activo' => false])
            ->assertRedirect('/vehiculos?activo=0&buscar=Toyota')
            ->assertSessionHas('success');

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/api/vehiculos/90')
            && $request['activo'] === false);

        $this->get('/vehiculos?activo=0&buscar=Toyota')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('vehiculos.total', 1)
                ->where('vehiculos.data.0.id', 90)
                ->where('vehiculos.data.0.activo', false));

        $this->from('/vehiculos?activo=0&buscar=Toyota')
            ->put('/vehiculos/90', ['activo' => '0'])
            ->assertRedirect('/vehiculos?activo=0&buscar=Toyota');
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/api/vehiculos/90')
            && $request['activo'] === false);
    }

    public function test_conductors_and_vehicles_pass_page_parameters_and_paginate_full_api_lists(): void
    {
        $records = array_map(fn ($id) => [
            'id' => $id,
            'placa' => "ABC-{$id}",
            'marca' => 'Toyota',
            'modelo' => 'Corolla',
            'usuario' => ['name' => "Conductor {$id}", 'email' => "conductor{$id}@example.test"],
        ], range(1, 17));
        $vehicleRecords = array_map(fn ($id) => [
            'id' => $id,
            'placa' => "ABC-{$id}",
            'marca' => 'Toyota',
            'modelo' => 'Corolla',
            'activo' => true,
        ], range(1, 101));
        $inactiveVehicleRecords = [[
            'id' => 201,
            'placa' => 'XYZ-201',
            'marca' => 'Honda',
            'modelo' => 'Civic',
            'activo' => false,
        ]];
        $this->fakeGeocomApi(function (Request $request, string $path) use ($records, $vehicleRecords, $inactiveVehicleRecords) {
            if ($path === 'conductores') {
                return Http::response($records);
            }
            if ($path === 'vehiculos') {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $page = (int) ($query['page'] ?? 1);
                $source = ($query['estado'] ?? null) === 'inactivos'
                    ? $inactiveVehicleRecords
                    : $vehicleRecords;
                $pageRecords = array_slice($source, ($page - 1) * 100, 100);

                return Http::response([
                    'data' => $pageRecords,
                    'current_page' => $page,
                    'last_page' => (int) ceil(count($source) / 100),
                    'per_page' => 100,
                    'total' => count($source),
                ]);
            }

            return null;
        });
        $this->signInToPortal();

        $this->get('/conductores?page=2')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('conductores.current_page', 2)
                ->where('conductores.data.0.id', 16)
                ->where('conductores.total', 17));
        $this->get('/vehiculos?page=2')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('vehiculos.current_page', 2)
                ->where('vehiculos.data.0.id', 16)
                ->where('vehiculos.total', 102));

        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/conductores')
                && (string) ($query['page'] ?? '') === '2'
                && (string) ($query['per_page'] ?? '') === '15';
        });
        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/vehiculos')
                && ! isset($query['estado'], $query['incluir_inactivos'])
                && (string) ($query['per_page'] ?? '') === '100'
                && (string) ($query['page'] ?? '') === '1';
        });
        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/vehiculos')
                && ($query['estado'] ?? null) === 'inactivos'
                && (string) ($query['per_page'] ?? '') === '100'
                && (string) ($query['page'] ?? '') === '1';
        });
        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/vehiculos')
                && ! isset($query['estado'], $query['incluir_inactivos'])
                && (string) ($query['per_page'] ?? '') === '100'
                && (string) ($query['page'] ?? '') === '2';
        });
    }

    public function test_vehicle_creation_and_update_upload_photos_through_the_multipart_api_client(): void
    {
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path === 'vehiculos' && $request->method() === 'POST') {
                return Http::response(['data' => ['id' => 90]], 201);
            }
            if ($path === 'vehiculos/90/foto' && $request->method() === 'POST') {
                return Http::response(['success' => true]);
            }
            if ($path === 'vehiculos/90' && $request->method() === 'PUT') {
                return Http::response(['id' => 90]);
            }

            return null;
        });
        $this->signInToPortal();
        $vehicle = [
            'placa' => 'ABC-123',
            'marca' => 'Toyota',
            'modelo' => 'Corolla',
            'anio' => 2020,
            'tipo_combustible' => 'gasolina',
            'rendimiento_km_litro' => 12.5,
        ];

        $this->from('/vehiculos')->post('/vehiculos', [...$vehicle, 'foto' => UploadedFile::fake()->create('auto.jpg', 10, 'image/jpeg')])
            ->assertRedirect('/vehiculos')
            ->assertSessionHas('success');
        $this->from('/vehiculos')->put('/vehiculos/90', [...$vehicle, 'foto' => UploadedFile::fake()->create('auto-nuevo.jpg', 10, 'image/jpeg')])
            ->assertRedirect('/vehiculos')
            ->assertSessionHas('success');

        Http::assertSentCount(4);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/vehiculos/90/foto')
            && str_contains($request->body(), 'name="foto"'));
    }

    public function test_order_history_filters_and_pagination_are_applied_to_the_full_railway_list(): void
    {
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path !== 'ordenes' || $request->method() !== 'GET') {
                return null;
            }

            $matchingOrders = array_map(fn ($id) => [
                'id' => $id,
                'numero_orden' => "ORD-ARBOL-{$id}",
                'estado' => 'pendiente',
                'fecha_vencimiento' => now()->subDay()->toDateTimeString(),
                'fecha_asignacion' => now()->toDateTimeString(),
                'fecha_emision' => now()->subDays(30)->toDateString(),
                'conductor_id' => 6,
                'solicitud_id' => 76,
                'conductor' => ['id' => 6, 'usuario' => ['name' => 'José Cruz']],
                'gasolinera_id' => 4,
                'gasolinera' => ['id' => 4, 'nombre' => 'Estación Norte'],
                'detalles' => [[
                    'vehiculo_id' => 9,
                    'vehiculo' => ['id' => 9, 'placa' => 'ABC-123', 'marca' => 'Toyota', 'modelo' => 'Corolla'],
                ]],
            ], range(101, 112));

            $matchingOrders[] = [
                'id' => 200,
                'estado' => 'abierta',
                'fecha_asignacion' => now()->toDateTimeString(),
                'vence_asignacion' => now()->subDay()->toDateTimeString(),
                'vence_apertura' => now()->addDay()->toDateTimeString(),
                'fecha_emision' => now()->toDateString(),
                'conductor_id' => 6,
                'gasolinera_id' => 4,
                'detalles' => [['vehiculo_id' => 9]],
            ];

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $currentPage = (int) ($query['page'] ?? 1);
            $firstPageOrders = array_map(fn ($id) => [
                'id' => $id,
                'estado' => 'completada',
                'fecha_asignacion' => now()->toDateTimeString(),
            ], range(1, 100));
            $data = $currentPage === 2 ? $matchingOrders : $firstPageOrders;

            return Http::response([
                'data' => $data,
                'current_page' => $currentPage,
                'last_page' => 2,
                'per_page' => 100,
                'total' => 113,
            ]);
        });
        $this->signInToPortal();

        $this->get('/ordenes?estado=vencida&conductor_id=6&gasolinera_id=4&vehiculo_id=9&buscar=jose&desde='.now()->toDateString().'&hasta='.now()->toDateString().'&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ordenes.total', 12)
                ->where('ordenes.current_page', 2)
                ->where('ordenes.per_page', 10)
                ->where('ordenes.data.0.id', 111)
                ->where('ordenes.data.0.estado', 'vencida')
                ->where('ordenes.links.0.label', 'Anterior')
                ->where('ordenes.links.2.label', '2')
                ->where('ordenes.links.2.active', true)
                ->where('ordenes.links.0.url', fn ($url) => str_contains($url, 'estado=vencida')
                    && str_contains($url, 'buscar=jose')
                    && str_ends_with($url, 'page=1'))
                ->where('ordenes.links.3.label', 'Siguiente'));

        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/ordenes')
                && (string) ($query['per_page'] ?? '') === '100'
                && ! isset($query['estado'], $query['conductor_id'], $query['gasolinera_id'], $query['vehiculo_id'], $query['buscar']);
        });
        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/ordenes')
                && (string) ($query['per_page'] ?? '') === '100'
                && (string) ($query['page'] ?? '') === '2';
        });

        $this->get('/ordenes?estado=abierta&conductor_id=6&gasolinera_id=4&vehiculo_id=9')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ordenes.total', 1)
                ->where('ordenes.data.0.id', 200)
                ->where('ordenes.data.0.estado', 'abierta'));

        $this->get('/ordenes?buscar=corolla')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ordenes.total', 12)
                ->where('ordenes.data.0.id', 101));

        $this->get('/ordenes?buscar='.rawurlencode('Solicitud 76'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ordenes.total', 12)
                ->where('ordenes.data.0.id', 101));

        $this->get('/ordenes?buscar=abc123')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ordenes.total', 12)
                ->where('ordenes.data.0.id', 101));

        $this->get('/ordenes?buscar=estacion+norte')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ordenes.total', 12)
                ->where('ordenes.data.0.id', 101));

        $this->get('/ordenes?buscar=ORDARBOL101')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ordenes.total', 1)
                ->where('ordenes.data.0.id', 101));
    }

    public function test_request_history_filters_case_and_accents_and_paginates_in_memory(): void
    {
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path !== 'solicitudes') {
                return null;
            }

            $requests = array_map(fn ($id) => [
                'id' => $id,
                'estado' => 'pendiente',
                'conductor_id' => 6,
                'conductor' => ['id' => 6],
                'tipo_destino' => 'vehiculo',
                'descripcion_actividad' => 'Revisión preventiva del motor',
                'vehiculo_id' => 9,
                'vehiculo' => ['id' => 9, 'placa' => 'ABC-123'],
            ], range(201, 210));

            $otherRequest = [
                'id' => 299,
                'estado' => 'pendiente',
                'conductor_id' => 6,
                'tipo_destino' => 'mgp',
                'descripcion_actividad' => 'Revisión preventiva del motor',
                'descripcion_mgp' => 'Planta MGP',
            ];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $page = (int) ($query['page'] ?? 1);
            $pageRequests = $page === 1 ? [...$requests, $otherRequest] : [[
                'id' => 211,
                'estado' => 'pendiente',
                'conductor_id' => 6,
                'conductor' => ['id' => 6],
                'tipo_destino' => 'vehiculo',
                'descripcion_actividad' => 'Revisión preventiva del motor',
                'vehiculo_id' => 9,
                'vehiculo' => ['id' => 9, 'placa' => 'ABC-123'],
            ]];

            return Http::response([
                'data' => $pageRequests,
                'current_page' => $page,
                'last_page' => 2,
                'per_page' => 100,
                'total' => 12,
            ]);
        });
        $this->signInToPortal();

        $this->get('/solicitudes?estado=pendiente&conductor_id=6&tipo_destino=vehiculo&destino=abc-123&descripcion=revision&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('solicitudes.total', 11)
                ->where('solicitudes.current_page', 2)
                ->where('solicitudes.per_page', 10)
                ->where('solicitudes.data.0.id', 211)
                ->where('filtros.tipo_destino', 'vehiculo')
                ->where('solicitudes.links.0.label', 'Anterior')
                ->where('solicitudes.links.3.label', 'Siguiente'));

        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/solicitudes')
                && (string) ($query['per_page'] ?? '') === '100'
                && (string) ($query['page'] ?? '') === '1'
                && ! isset($query['estado'], $query['conductor_id'], $query['destino'], $query['descripcion']);
        });
        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/solicitudes')
                && (string) ($query['per_page'] ?? '') === '100'
                && (string) ($query['page'] ?? '') === '2';
        });
    }

    public function test_fuel_history_filters_and_paginates_while_preserving_current_price_cards(): void
    {
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path === 'combustibles') {
                return Http::response([
                    ['id' => 1, 'ciudad' => 'tegucigalpa', 'combustible' => 'diesel', 'precio' => 100, 'vigente_desde' => '2026-12-01'],
                    ['id' => 2, 'ciudad' => 'tegucigalpa', 'combustible' => 'regular', 'precio' => 90, 'vigente_desde' => '2026-12-01'],
                    ['id' => 3, 'ciudad' => 'san_pedro_sula', 'combustible' => 'diesel', 'precio' => 101, 'vigente_desde' => '2026-12-01'],
                ]);
            }
            if ($path === 'combustibles/historial') {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $weeks = [];
                foreach (range(0, 10) as $week) {
                    $weeks[] = [
                        'vigente_desde' => now()->subWeeks($week)->toDateString(),
                        'diesel' => 100 + $week,
                        'regular' => 90 + $week,
                    ];
                }

                return Http::response([
                    'ciudad' => $query['ciudad'],
                    'semanas' => $weeks,
                ]);
            }

            return null;
        });
        $this->signInToPortal();

        $this->get('/combustibles?ciudad=tegucigalpa&tipo_combustible=diesel&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('historial.total', 11)
                ->where('historial.current_page', 2)
                ->where('historial.per_page', 10)
                ->where('historial.data.0.ciudad', 'tegucigalpa')
                ->where('historial.data.0.combustible', 'diesel')
                ->where('historial.links.0.url', fn ($url) => str_contains($url, 'ciudad=tegucigalpa')
                    && str_contains($url, 'tipo_combustible=diesel')
                    && str_ends_with($url, 'page=1'))
                ->where('precios.total', 11)
                ->where('precios.data.0.combustible', 'diesel')
                ->where('precios_vigentes', fn ($prices) => count($prices) === 1 && $prices[0]['combustible'] === 'diesel')
                ->where('filtros.combustible', 'diesel'));
    }

    public function test_order_show_merges_detail_and_list_data_and_computes_total_and_expiration(): void
    {
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path === 'ordenes/42') {
                return Http::response(['data' => [
                    'id' => 42,
                    'estado' => 'pendiente',
                    'fecha_vencimiento' => now()->subDay()->toDateTimeString(),
                    'monto_total' => 0,
                    'detalles' => [],
                ]]);
            }
            if ($path === 'ordenes' && $request->method() === 'GET') {
                return Http::response(['data' => [[
                    'id' => 42,
                    'conductor' => ['id' => 3, 'nombre' => 'Ana'],
                    'gasolinera' => ['id' => 5, 'nombre' => 'Central'],
                    'solicitud' => ['id' => 8],
                    'fecha_emision' => '2026-12-01',
                    'fecha_vencimiento' => now()->subDay()->toDateTimeString(),
                    'detalles' => [['id' => 9, 'monto' => 125]],
                ]]]);
            }

            return null;
        });
        $this->signInToPortal();

        $this->get('/ordenes/42')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orden.id', 42)
                ->where('orden.conductor.nombre', 'Ana')
                ->where('orden.gasolinera.nombre', 'Central')
                ->where('orden.solicitud.id', 8)
                ->where('orden.fecha_emision', '2026-12-01')
                ->where('orden.detalles.0.monto', 125)
                ->where('orden.monto_total', 125)
                ->where('orden.estado', 'vencida'));

        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/ordenes')
                && (string) ($query['per_page'] ?? '') === '100';
        });
    }

    public function test_filtered_histories_fetch_complete_lists_and_other_pages_still_proxy_to_railway(): void
    {
        $this->fakeGeocomApi();
        $this->signInToPortal();

        $this->get('/ordenes?page=2')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('ordenes.current_page', 2));
        $this->get('/solicitudes?page=3')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('solicitudes.current_page', 3));
        $this->get('/gasolineras?page=4')->assertOk();
        $this->get('/reportes?page=5')->assertOk();

        Http::assertSent(function (Request $request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/solicitudes')
                && (string) ($query['per_page'] ?? '') === '100'
                && (string) ($query['page'] ?? '') === '1';
        });

        foreach ([['/api/gasolineras', '4'], ['/api/ordenes', '5']] as [$path, $page]) {
            Http::assertSent(function (Request $request) use ($path, $page) {
                $query = [];
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

                return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), $path)
                    && (string) ($query['page'] ?? '') === $page;
            });
        }
    }

    public function test_gasolinera_form_receives_qr_codes_from_every_api_page(): void
    {
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path !== 'gasolineras' || $request->method() !== 'GET') {
                return null;
            }

            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $page = (int) ($query['page'] ?? 1);

            if ((int) ($query['per_page'] ?? 0) === 30) {
                return Http::response([
                    'data' => [],
                    'current_page' => $page,
                    'last_page' => 1,
                    'per_page' => 30,
                    'total' => 0,
                ]);
            }

            return Http::response([
                'data' => [[
                    'codigo_qr' => $page === 1 ? 'QR-PUMA-ESTADIO-001' : 'QR-PUMA-ESTADIO-002',
                ]],
                'current_page' => $page,
                'last_page' => 2,
                'per_page' => 100,
                'total' => 2,
            ]);
        });
        $this->signInToPortal();

        $this->get('/gasolineras')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('codigosQr', ['QR-PUMA-ESTADIO-001', 'QR-PUMA-ESTADIO-002']));
    }

    public function test_report_pdf_applies_order_filters_and_fetches_every_api_page(): void
    {
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path !== 'ordenes') {
                return null;
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $page = (int) ($query['page'] ?? 1);

            return Http::response([
                'data' => [[
                    'id' => $page,
                    'numero_orden' => "ORD-{$page}",
                    'estado' => 'vencida',
                    'fecha_asignacion' => null,
                    'vehiculo_id' => 9,
                    'conductor' => null,
                    'gasolinera' => null,
                    'detalles' => [],
                ]],
                'current_page' => $page,
                'last_page' => 2,
                'per_page' => 100,
                'total' => 2,
            ]);
        });
        $this->signInToPortal();

        $this->get('/reportes/exportar-pdf?estado=vencida&vehiculo_id=9')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        foreach (['1', '2'] as $page) {
            Http::assertSent(function (Request $request) use ($page) {
                $query = [];
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

                return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/ordenes')
                    && (string) ($query['estado'] ?? '') === 'vencida'
                    && (string) ($query['vehiculo_id'] ?? '') === '9'
                    && (string) ($query['per_page'] ?? '') === '100'
                    && (string) ($query['page'] ?? '') === $page;
            });
        }
    }

    public function test_conductor_filters_search_all_api_pages_before_paginating(): void
    {
        $this->fakeGeocomApi(function (Request $request, string $path) {
            if ($path !== 'conductores') {
                return null;
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $page = (int) ($query['page'] ?? 1);
            $records = $page === 1
                ? array_map(fn ($id) => [
                    'id' => $id,
                    'cargo' => 'operador',
                    'activo' => true,
                    'usuario' => ['name' => "Conductor {$id}", 'email' => "conductor{$id}@example.test"],
                ], range(1, 15))
                : [[
                    'id' => 16,
                    'cargo' => 'operador',
                    'activo' => true,
                    'telefono' => '9999-0000',
                    'usuario' => ['name' => 'Conductor especial', 'email' => 'especial@example.test'],
                ]];

            return Http::response([
                'data' => $records,
                'current_page' => $page,
                'last_page' => 2,
                'per_page' => 15,
                'total' => 16,
            ]);
        });
        $this->signInToPortal();

        $this->get('/conductores?buscar=especial&cargo=operador&estado=activo')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('conductores.total', 1)
                ->where('conductores.data.0.id', 16)
                ->where('filtros.buscar', 'especial'));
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

    public function test_tariff_city_and_fuel_aliases_are_normalized_before_estimation(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'ordenes/estimar'
            ? Http::response(['precio_por_galon' => 100, 'galones_aproximados' => 1.2])
            : null);
        $this->signInToPortal();

        $this->postJson('/ordenes/estimar', [
            'monto' => 120,
            'vehiculo_id' => 8,
            'ciudad' => 'San Pedro Sula',
            'combustible' => 'Súper',
        ])->assertOk()->assertJsonPath('precio_por_galon', 100);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/ordenes/estimar')
            && $request['ciudad'] === 'san_pedro_sula'
            && $request['combustible'] === 'super');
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

    public function test_vehicle_photo_is_proxied_from_railway_with_the_bearer_token(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'vehiculos/5/foto'
            ? Http::response('photo bytes', 200, ['Content-Type' => 'image/jpeg'])
            : null);
        $this->signInToPortal();

        $this->get('/vehiculos/5/foto')->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertSee('photo bytes', false);

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/vehiculos/5/foto')
            && $request->hasHeader('Authorization', 'Bearer fake-sanctum-token'));
    }

    public function test_vehicle_photo_url_uses_the_authenticated_web_proxy(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'vehiculos'
            ? Http::response([
                'data' => [[
                    'id' => 5,
                    'placa' => 'ABC-123',
                    'foto_url' => '/api/vehiculos/5/foto?v=1',
                ]],
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => 30,
                'total' => 1,
            ])
            : null);
        $this->signInToPortal();

        $this->get('/vehiculos')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('server_url', rtrim((string) config('services.geocom.server_url'), '/'))
            ->where('vehiculos.data.0.foto_url', route('web.vehiculos.ver-foto', ['id' => 5])));
    }
}
