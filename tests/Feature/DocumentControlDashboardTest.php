<?php

namespace Tests\Feature;

use App\Events\MailInbound\ShipmentDocumentsMatched;
use App\Filament\Pages\ControleDocumental;
use App\Filament\Resources\ReceivedFiscalDocuments\Pages\ViewReceivedFiscalDocument;
use App\Filament\Resources\ShipmentDocumentGroups\Pages\ViewShipmentDocumentGroup;
use App\Models\ReceivedFiscalDocument;
use App\Services\MailInbound\DocumentControlDashboardService;
use App\Services\MailInbound\ShipmentDocumentMatcher;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentControlDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);

        Schema::create('incoming_emails', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
            $table->string('subject')->nullable();
            $table->timestamps();
        });
        Schema::create('received_fiscal_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
            $table->string('tipo_documento')->default('sale');
            $table->string('numero_nota')->nullable();
            $table->string('chave_nfe')->nullable();
            $table->string('referenced_nfe_key')->nullable();
            $table->string('referenced_sale_number')->nullable();
            $table->unsignedBigInteger('integrado_id')->nullable();
            $table->timestamps();
        });
        Schema::create('shipment_document_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
            $table->unsignedBigInteger('sale_document_id')->nullable();
            $table->unsignedBigInteger('remittance_document_id')->nullable();
            $table->unsignedBigInteger('viagem_id')->nullable();
            $table->unsignedBigInteger('integrado_id')->nullable();
            $table->string('sale_nfe_key')->nullable();
            $table->string('remittance_nfe_key')->nullable();
            $table->string('sale_number')->nullable();
            $table->string('remittance_number')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();
        });
        Schema::create('viagens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('veiculo_id')->nullable();
            $table->string('numero_viagem')->nullable();
            $table->string('documento_transporte')->nullable();
            $table->timestamp('data_competencia')->nullable();
            $table->boolean('ignorar')->default(false);
            $table->decimal('km_pago')->default(0);
            $table->timestamps();
        });
        Schema::create('cte_email_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
            $table->unsignedBigInteger('viagem_id')->nullable();
            $table->unsignedBigInteger('shipment_document_group_id')->nullable();
            $table->string('documento_transporte')->nullable();
            $table->timestamps();
        });
        Schema::create('documentos_frete', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('veiculo_id')->nullable();
            $table->unsignedBigInteger('viagem_id')->nullable();
            $table->unsignedBigInteger('cte_email_request_id')->nullable();
            $table->string('documento_transporte')->nullable();
            $table->string('numero_documento')->nullable();
            $table->string('tipo_documento')->default('CTe');
            $table->integer('valor_total')->default(0);
            $table->integer('valor_icms')->default(0);
            $table->integer('valor_liquido')->virtualAs('valor_total - valor_icms');
            $table->timestamps();
        });
        Schema::create('veiculos', function (Blueprint $table): void {
            $table->id();
            $table->string('placa');
            $table->softDeletes();
        });
        Schema::create('integrados', function (Blueprint $table): void {
            $table->id();
            $table->string('nome');
        });
        Schema::create('historico_quilometragens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('veiculo_id');
            $table->timestamp('data_referencia');
            $table->unsignedInteger('quilometragem');
        });
    }

    protected function tearDown(): void
    {
        foreach (['historico_quilometragens', 'documentos_frete', 'cte_email_requests', 'shipment_document_groups', 'received_fiscal_documents', 'incoming_emails', 'viagens', 'veiculos', 'integrados'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_shared_cte_is_counted_once_and_unrelated_requests_are_excluded(): void
    {
        DB::table('veiculos')->insert(['id' => 1, 'placa' => 'ABC1D23']);
        foreach ([1, 2, 3] as $id) {
            $this->insert('viagens', ['id' => $id, 'veiculo_id' => 1, 'documento_transporte' => $id === 3 ? 'SEM-CTE' : 'AGR-1', 'data_competencia' => '2026-11-10', 'km_pago' => 100]);
            $this->insert('shipment_document_groups', ['id' => $id, 'viagem_id' => $id, 'status' => 'trip_created']);
        }
        $this->insert('cte_email_requests', ['id' => 10, 'viagem_id' => 1, 'shipment_document_group_id' => 1, 'documento_transporte' => 'AGR-1', 'status' => 'completed']);
        $this->insert('cte_email_requests', ['id' => 11, 'viagem_id' => 3, 'status' => 'completed']);
        $this->insert('cte_email_requests', ['id' => 12, 'status' => 'sent', 'documento_transporte' => 'OUTRO-FLUXO']);
        $this->insert('viagens', ['id' => 4, 'veiculo_id' => 1, 'data_competencia' => '2026-11-10']);
        $this->insert('shipment_document_groups', ['id' => 4, 'viagem_id' => 4, 'status' => 'trip_created']);
        $this->insert('documentos_frete', ['id' => 1, 'veiculo_id' => 1, 'viagem_id' => 1, 'cte_email_request_id' => 10, 'documento_transporte' => 'AGR-1', 'numero_documento' => '456', 'valor_total' => 300000, 'valor_icms' => 30000]);

        $data = $this->data();

        $this->assertSame(['completed' => 2], $data['statuses']['requests']);
        $this->assertSame(1, $data['pending']['completed_without_document']);
        $this->assertSame(1, $data['pending']['trips_without_request']);
        $this->assertSame(4, $data['pendingRecords']['trips_without_request']->first()->id);
        $this->assertSame(1, $data['financial']['documents']);
        $this->assertSame(3000.0, $data['financial']['total']);
        $this->assertSame(2700.0, $data['financial']['net']);
        $this->assertSame(2700.0, $data['financial']['vehicles']->first()['net']);
        $group = $data['financial']['groups']->firstWhere('label', 'AGR-1');
        $this->assertSame(2, $group['trips']);
        $this->assertSame(2700.0, $group['net']);
        $this->assertSame(10, $data['recentGroups']->firstWhere('id', 2)->dashboardRequests->first()->id);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ControleDocumental::class)
            ->set('data.period', '01/11/2026 - 30/11/2026')->call('refreshDashboard')
            ->assertSee('ABC1D23')->assertSee('456')->assertSee('2.700,00');

        $this->insert('received_fiscal_documents', ['id' => 20, 'status' => 'parsed', 'numero_nota' => '789']);
        DB::table('shipment_document_groups')->where('id', 1)->update(['sale_document_id' => 20]);
        Livewire::test(ViewShipmentDocumentGroup::class, ['record' => 1])
            ->assertSee('Documentos de frete vinculados')->assertSee('456');
        Livewire::test(ViewReceivedFiscalDocument::class, ['record' => 20])
            ->assertSee('Grupos de notas e viagens de origem')->assertSee('AGR-1');
    }

    public function test_pending_notes_and_recent_five_respect_the_period(): void
    {
        foreach (range(1, 7) as $id) {
            $this->insert('received_fiscal_documents', ['id' => $id, 'status' => 'parsed', 'numero_nota' => (string) $id]);
        }
        $this->insert('received_fiscal_documents', ['id' => 8, 'status' => 'parsed', 'created_at' => '2026-10-01 10:00:00']);
        $this->insert('received_fiscal_documents', ['id' => 9, 'status' => 'cancelled']);
        $this->insert('shipment_document_groups', ['status' => 'pending_data', 'sale_document_id' => 1]);

        $data = $this->data();

        $this->assertSame(6, $data['pending']['unpaired_notes']);
        $this->assertSame(1, $data['pending']['groups_without_trip']);
        $this->assertSame(8, array_sum($data['statuses']['notes']));
        $this->assertSame([9, 7, 6, 5, 4], $data['recentNotes']->modelKeys());
    }

    public function test_reprocessing_preserves_group_state_and_manual_data(): void
    {
        Event::fake([ShipmentDocumentsMatched::class]);
        $sale = ReceivedFiscalDocument::create(['tipo_documento' => 'sale', 'numero_nota' => '10', 'chave_nfe' => 'SALE', 'referenced_nfe_key' => 'REM', 'status' => 'parsed']);
        $remittance = ReceivedFiscalDocument::create(['tipo_documento' => 'remittance', 'numero_nota' => '20', 'chave_nfe' => 'REM', 'referenced_sale_number' => '10', 'status' => 'parsed']);
        $this->insert('shipment_document_groups', ['sale_document_id' => $sale->id, 'remittance_document_id' => $remittance->id, 'status' => 'pending_data', 'payload' => json_encode(['veiculo_id' => 42])]);

        $group = app(ShipmentDocumentMatcher::class)->match($remittance);

        $this->assertSame('pending_data', $group->status);
        $this->assertSame(['veiculo_id' => 42], $group->payload);
        Event::assertDispatched(ShipmentDocumentsMatched::class);
    }

    public function test_matching_does_not_pair_a_sale_with_another_remittance_key(): void
    {
        Event::fake([ShipmentDocumentsMatched::class]);
        ReceivedFiscalDocument::create(['tipo_documento' => 'sale', 'numero_nota' => '10', 'referenced_nfe_key' => 'ANOTHER', 'status' => 'parsed']);
        $remittance = ReceivedFiscalDocument::create(['tipo_documento' => 'remittance', 'chave_nfe' => 'REM', 'referenced_sale_number' => '10', 'status' => 'parsed']);

        $this->assertNull(app(ShipmentDocumentMatcher::class)->match($remittance));
        Event::assertNotDispatched(ShipmentDocumentsMatched::class);
    }

    public function test_dashboard_renders_and_rejects_inverted_dates(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ControleDocumental::class)
            ->assertSee('Últimos 5 grupos de notas')
            ->assertSee('Valores das viagens por veículo')
            ->set('data.period', '20/11/2026 - 01/11/2026')
            ->call('refreshDashboard')
            ->assertHasErrors(['data.period']);
    }

    public function test_date_range_updates_the_applied_period_and_rejects_invalid_calendar_dates(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ControleDocumental::class)
            ->set('data.period', '01/11/2026 - 30/11/2026')
            ->call('refreshDashboard')
            ->assertHasNoErrors()
            ->assertSet('appliedPeriod', ['2026-11-01', '2026-11-30'])
            ->set('data.period', '31/11/2026 - 01/12/2026')
            ->call('refreshDashboard')
            ->assertHasErrors(['data.period'])
            ->assertSet('appliedPeriod', ['2026-11-01', '2026-11-30']);
    }

    private function insert(string $table, array $attributes): void
    {
        DB::table($table)->insert(array_replace(['created_at' => '2026-11-10 10:00:00', 'updated_at' => '2026-11-10 10:00:00'], $attributes));
    }

    private function data(): array
    {
        return app(DocumentControlDashboardService::class)->data(CarbonImmutable::parse('2026-11-01')->startOfDay(), CarbonImmutable::parse('2026-11-30')->endOfDay());
    }
}
