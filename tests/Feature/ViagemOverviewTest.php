<?php

namespace Tests\Feature;

use App\Filament\Pages\ControleDocumental;
use App\Filament\Resources\Viagems\Pages\ViewViagem;
use App\Filament\Resources\Viagems\ViagemResource;
use App\Models\DocumentoFrete;
use App\Models\IncomingEmailAttachment;
use App\Models\ReceivedFiscalDocument;
use App\Models\Viagem;
use App\Models\ViagemAttachment;
use App\Services\Viagem\ViagemOverviewService;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

class ViagemOverviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('cte_email_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('viagem_id')->nullable();
            $table->unsignedBigInteger('shipment_document_group_id')->nullable();
            $table->string('documento_transporte')->nullable();
        });
        Schema::create('shipment_document_groups', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('viagem_id')->nullable();
            $table->unsignedBigInteger('integrado_id')->nullable();
            $table->unsignedBigInteger('sale_document_id')->nullable();
            $table->unsignedBigInteger('remittance_document_id')->nullable();
        });
        Schema::create('cte_email_request_messages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('cte_email_request_id');
        });
        Schema::create('documentos_frete', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('viagem_id')->nullable();
            $table->unsignedBigInteger('cte_email_request_id')->nullable();
            $table->string('documento_transporte')->nullable();
            $table->integer('valor_total')->default(10000);
        });
    }

    public function test_overview_includes_direct_and_shared_documents_without_duplicates(): void
    {
        DB::table('shipment_document_groups')->insert([
            ['id' => 1, 'viagem_id' => 1],
            ['id' => 2, 'viagem_id' => 2],
        ]);
        DB::table('cte_email_requests')->insert([
            ['id' => 1, 'viagem_id' => 1, 'shipment_document_group_id' => 1, 'documento_transporte' => 'AGR-1'],
            ['id' => 2, 'viagem_id' => 2, 'shipment_document_group_id' => 2, 'documento_transporte' => 'AGR-1'],
            ['id' => 3, 'viagem_id' => 9, 'shipment_document_group_id' => null, 'documento_transporte' => 'OUTRO'],
            ['id' => 4, 'viagem_id' => null, 'shipment_document_group_id' => 1, 'documento_transporte' => null],
        ]);
        DB::table('documentos_frete')->insert([
            ['id' => 1, 'viagem_id' => 1, 'cte_email_request_id' => 1, 'documento_transporte' => 'AGR-1'],
            ['id' => 2, 'viagem_id' => 2, 'cte_email_request_id' => 2, 'documento_transporte' => 'AGR-1'],
            ['id' => 3, 'viagem_id' => null, 'cte_email_request_id' => 4, 'documento_transporte' => null],
            ['id' => 4, 'viagem_id' => 9, 'cte_email_request_id' => 3, 'documento_transporte' => 'OUTRO'],
        ]);

        $data = app(ViagemOverviewService::class)->data($this->trip('AGR-1'));

        $this->assertEqualsCanonicalizing([1, 2, 4], $data['requests']->modelKeys());
        $this->assertEqualsCanonicalizing([1, 2], $data['groups']->modelKeys());
        $this->assertEqualsCanonicalizing([1, 2, 3], $data['documents']->modelKeys());
        $this->assertSame(300.0, $data['documents']->sum('valor_total'));
    }

    public function test_trip_without_transport_reference_does_not_collect_unrelated_null_references(): void
    {
        DB::table('cte_email_requests')->insert([
            ['id' => 1, 'viagem_id' => 1],
            ['id' => 2, 'viagem_id' => 2],
        ]);
        DB::table('documentos_frete')->insert([
            ['id' => 1, 'viagem_id' => 1],
            ['id' => 2, 'viagem_id' => 2],
        ]);

        $data = app(ViagemOverviewService::class)->data($this->trip(null));

        $this->assertSame([1], $data['requests']->modelKeys());
        $this->assertSame([1], $data['documents']->modelKeys());
        $this->assertTrue($data['notes']->isEmpty());
        $this->assertTrue($data['attachments']->isEmpty());
    }

    public function test_custom_page_renders_and_dashboard_links_to_the_same_page(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Schema::create('viagens', function (Blueprint $table): void {
            $table->id();
            $table->string('numero_viagem');
        });
        DB::table('viagens')->insert(['id' => 1, 'numero_viagem' => 'TESTE-001']);

        $this->mock(ViagemOverviewService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('data')->once()->andReturnUsing(function (Viagem $trip): array {
                foreach (['veiculo', 'creator', 'checker'] as $relation) {
                    $trip->setRelation($relation, null);
                }
                foreach (['cargas', 'comentarios'] as $relation) {
                    $trip->setRelation($relation, new Collection);
                }

                $data = array_fill_keys(['documents', 'groups', 'requests', 'notes', 'attachments'], new Collection);
                $data['documents'] = new Collection([
                    (new DocumentoFrete)->forceFill([
                        'id' => 1,
                        'viagem_id' => $trip->id,
                        'numero_documento' => '654321',
                        'tipo_documento' => 'CTe',
                        'valor_total' => 100,
                        'valor_icms' => 10,
                        'valor_liquido' => 90,
                    ]),
                ]);

                return $data;
            });
        });

        Livewire::test(ViewViagem::class, ['record' => 1])
            ->assertOk()
            ->assertSee('TESTE-001')
            ->assertSee('Documentos de frete')
            ->assertSee('Grupos de notas')
            ->assertSee('Solicitações de CT-e')
            ->assertSee('Notas fiscais')
            ->assertSee('Anexos')
            ->assertSee('654321')
            ->assertSee('tableSearch=654321')
            ->assertSee('Nenhum anexo disponível');

        $this->assertSame(ViagemResource::getUrl('view', ['record' => 1]), (new ControleDocumental)->resourceUrl('trips', 1));
    }

    public function test_notes_attached_directly_are_included_and_files_are_deduplicated(): void
    {
        $pdf = (new IncomingEmailAttachment)->forceFill(['id' => 10, 'original_filename' => 'nota.pdf']);
        $xml = (new IncomingEmailAttachment)->forceFill(['id' => 11, 'original_filename' => 'nota.xml']);
        $note = (new ReceivedFiscalDocument)->forceFill(['id' => 20]);
        $note->setRelation('pdfAttachment', $pdf)->setRelation('xmlAttachment', $xml);
        $attachment = new ViagemAttachment;
        $attachment->setRelation('incomingEmailAttachment', $pdf)->setRelation('receivedFiscalDocument', $note);
        $trip = $this->trip(null);
        $trip->setRelation('attachments', new Collection([$attachment]));

        $data = app(ViagemOverviewService::class)->data($trip);

        $this->assertSame([20], $data['notes']->pluck('id')->all());
        $this->assertEqualsCanonicalizing([10, 11], $data['attachments']->pluck('id')->all());
    }

    private function trip(?string $reference): Viagem
    {
        $trip = new Viagem;
        $trip->forceFill(['id' => 1, 'documento_transporte' => $reference]);

        foreach (['veiculo', 'creator', 'checker'] as $relation) {
            $trip->setRelation($relation, null);
        }
        foreach (['cargas', 'attachments', 'comentarios'] as $relation) {
            $trip->setRelation($relation, new Collection);
        }

        return $trip;
    }
}
