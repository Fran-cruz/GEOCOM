<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\FakesGeocomApi;
use Tests\TestCase;

class WebReportesPdfTest extends TestCase
{
    use FakesGeocomApi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_dashboard_and_report_views_use_remote_data(): void
    {
        $this->fakeGeocomApi();
        $this->signInToPortal();

        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preciosVigentes.0.combustible', 'diesel')
            ->where('preciosVigentes.0.precio', 100));

        $this->get('/reportes?desde=2026-12-01')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('filtros.desde', '2026-12-01')
            ->has('resumen')
            ->has('ordenes.data'));

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/api/reportes/resumen')
            && $request->hasHeader('Authorization', 'Bearer fake-sanctum-token'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/api/reportes/por-conductor'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/api/reportes/por-gasolinera'));
    }

    public function test_report_pdf_is_generated_from_railway_responses(): void
    {
        $this->fakeGeocomApi();
        $this->signInToPortal('supervisor');

        $this->get('/reportes/exportar-pdf?desde=2026-12-01')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_report_pdf_calculates_liters_when_the_api_omits_them(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'reportes/resumen'
            ? Http::response([
                'resumen' => [],
                'por_combustible' => [[
                    'tipo_combustible' => 'diesel',
                    'monto_total' => 100,
                    'galones_total' => 2,
                    'precio_promedio_galon' => 50,
                ]],
            ])
            : null);
        $this->signInToPortal('supervisor');

        $this->get('/reportes/exportar-pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_report_pdf_handles_orders_with_optional_detail_fields_missing(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => $path === 'ordenes'
            ? Http::response([
                'data' => [[
                    'id' => 42,
                    'numero_orden' => 'ORD-42',
                    'estado' => 'vencida',
                    'fecha_asignacion' => '2026-12-01T10:00:00',
                    'detalles' => [[
                        'id' => 84,
                        'tipo_combustible' => 'diesel',
                        'monto' => 120,
                    ]],
                ]],
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => 100,
                'total' => 1,
            ])
            : null);
        $this->signInToPortal('supervisor');

        $this->get('/reportes/exportar-pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }
}
