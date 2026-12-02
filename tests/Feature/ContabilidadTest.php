<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Concerns\FakesGeocomApi;
use Tests\TestCase;

class ContabilidadTest extends TestCase
{
    use FakesGeocomApi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->fakeGeocomApi();
    }

    public function test_future_accounting_and_audit_endpoints_are_read_only_and_never_use_local_records(): void
    {
        $this->signInToPortal('contabilidad');

        $this->get('/cierre-contable')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('api_disponible', false)
            ->has('detalles.data', 0));
        $this->get('/auditoria')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('api_disponible', false)
            ->has('registros.data', 0));

        $this->put('/cierre-contable/detalles/1', [
            'monto_real' => 100,
            'motivo_diferencia' => null,
        ])->assertSessionHas('error');

        $this->put('/combustibles/1', [
            'precio' => 70,
            'motivo' => 'Ajuste de tarifa',
        ])->assertForbidden();

        Http::assertNothingSent();
    }
}
