<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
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

    public function test_report_excel_is_downloaded_as_an_attachment(): void
    {
        $this->fakeGeocomApi();
        $this->signInToPortal('supervisor');

        $response = $this->get('/reportes/exportar-excel');

        $response->assertOk();
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
    }

    public function test_report_excel_forwards_all_active_filters_to_the_api(): void
    {
        $this->fakeGeocomApi();
        $this->signInToPortal('supervisor');

        $this->get('/reportes/exportar-excel?estado=completada&vehiculo_id=8&conductor_id=12&gasolinera_id=5&desde=2026-12-01&hasta=2026-12-10')
            ->assertOk();

        $expectedFilters = [
            'estado' => 'completada',
            'vehiculo_id' => '8',
            'conductor_id' => '12',
            'gasolinera_id' => '5',
            'desde' => '2026-12-01',
            'hasta' => '2026-12-10',
        ];
        Http::assertSent(function (Request $request) use ($expectedFilters) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/ordenes')
                && array_diff_assoc($expectedFilters, $query) === [];
        });
        Http::assertSent(function (Request $request) use ($expectedFilters) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/reportes/resumen')
                && array_diff_assoc($expectedFilters, $query) === [];
        });
    }

    public function test_report_excel_handles_optional_railway_summary_and_order_fields(): void
    {
        $this->fakeGeocomApi(fn (Request $request, string $path) => match ($path) {
            'reportes/resumen' => Http::response([
                'resumen' => ['cantidad_ordenes' => 1],
                'por_combustible' => [[
                    'tipo_combustible' => 'diesel',
                    'galones_total' => 2,
                    'monto_total' => 100,
                ]],
            ]),
            'ordenes' => Http::response([
                'data' => [[
                    'id' => 42,
                    'numero_orden' => 'ORD-42',
                    'estado' => 'completada',
                    'fecha_asignacion' => '2026-12-01T10:00:00',
                    'detalles' => [[
                        'id' => 84,
                        'tipo_combustible' => 'diesel',
                        'monto' => 100,
                    ]],
                ]],
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => 100,
                'total' => 1,
            ]),
            default => null,
        });
        $this->signInToPortal('supervisor');

        $response = $this->get('/reportes/exportar-excel');

        $response->assertOk();
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));

        $workbook = IOFactory::load($response->baseResponse->getFile()->getPathname());
        $summary = $workbook->getSheet(0);

        $this->assertNull($summary->getCell('A8')->getValue());
        $this->assertSame('Indicador', $summary->getCell('A10')->getValue());
        $this->assertSame('6042A6', $summary->getStyle('A10')->getFill()->getStartColor()->getRGB());
        $this->assertSame(1, $summary->getCell('B11')->getValue());
        $this->assertSame(1, $summary->getCell('B12')->getValue());
        $this->assertSame(0, $summary->getCell('B14')->getValue());
        $this->assertSame('Estado', $summary->getCell('A20')->getValue());
        $this->assertSame(0, $summary->getCell('B21')->getValue());
        $this->assertSame('Completada', $summary->getCell('A24')->getValue());
        $this->assertSame(1, $summary->getCell('B24')->getValue());
    }
}
