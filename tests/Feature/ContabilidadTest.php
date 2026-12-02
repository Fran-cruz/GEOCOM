<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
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

    public function test_inactive_accounting_and_audit_pages_redirect_without_using_api_or_local_records(): void
    {
        $this->signInToPortal('contabilidad');

        $this->get('/cierre-contable')->assertRedirect('/dashboard');
        $this->get('/auditoria')->assertRedirect('/dashboard');

        $this->put('/cierre-contable/detalles/1', [
            'monto_real' => 100,
            'motivo_diferencia' => null,
        ])->assertRedirect('/dashboard');

        $this->put('/combustibles/1', [
            'precio' => 70,
            'motivo' => 'Ajuste de tarifa',
        ])->assertForbidden();

        Http::assertNothingSent();
    }
}
