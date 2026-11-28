<?php

namespace Tests\Feature;

use App\Jobs\VincularRegistroResultadoJob;
use App\Jobs\VincularViagemDocumentoFrete;
use App\Models\CteEmailRequest;
use App\Models\DocumentoFrete;
use App\Models\IncomingEmailAttachment;
use App\Services\Bugio\CteReturnDocumentService;
use App\Services\DocumentoFrete\Actions\RegistrarDocumentoFrete;
use App\Services\DocumentoFrete\DocumentoFreteService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class CteReturnDocumentServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('veiculos', function (Blueprint $table) {
            $table->id();
            $table->softDeletes();
        });

        Schema::create('viagens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('veiculo_id')->nullable();
            $table->string('documento_transporte')->nullable();
        });

        Schema::create('cte_email_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('viagem_id');
            $table->unsignedBigInteger('integrado_id')->nullable();
            $table->string('documento_transporte');
            $table->string('status');
            $table->string('error_message')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('incoming_email_attachments', function (Blueprint $table) {
            $table->id();
            $table->string('kind');
            $table->string('disk');
            $table->string('path');
            $table->string('status')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('documentos_frete', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('veiculo_id');
            $table->unsignedBigInteger('viagem_id')->nullable();
            $table->unsignedBigInteger('cte_email_request_id')->nullable();
            $table->string('parceiro_destino');
            $table->string('parceiro_origem');
            $table->string('numero_documento');
            $table->string('documento_transporte')->nullable();
            $table->dateTime('data_emissao');
            $table->integer('valor_total');
            $table->integer('valor_icms')->nullable();
            $table->string('tipo_documento');
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_11_27_120000_add_chave_cte_to_documentos_frete_table.php');
        $migration->up();

        Queue::fake();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('documentos_frete');
        Schema::dropIfExists('incoming_email_attachments');
        Schema::dropIfExists('cte_email_requests');
        Schema::dropIfExists('viagens');
        Schema::dropIfExists('veiculos');

        parent::tearDown();
    }

    public function test_does_not_complete_the_request_when_the_freight_document_is_not_created(): void
    {
        [$request, $attachment] = $this->createReturn();

        $documentoFreteService = $this->mock(DocumentoFreteService::class);
        $documentoFreteService->shouldReceive('criarDocumentoFrete')->once()->andReturnNull();
        $documentoFreteService->shouldReceive('getMessage')->once()->andReturn('Documento de frete não foi registrado.');

        try {
            app(CteReturnDocumentService::class)->processAttachment($request, $attachment);
            $this->fail('O processamento deveria falhar quando o documento de frete não é registrado.');
        } catch (RuntimeException) {
        }

        $this->assertSame('failed', $request->fresh()->status);
        $this->assertStringContainsString('não foi registrado', (string) $request->fresh()->error_message);

        $this->assertSame('failed', $attachment->fresh()->status);
        $this->assertSame('failed', $attachment->fresh()->metadata['cte_return']);
    }

    public function test_registers_the_return_even_when_an_old_document_has_the_same_number_vehicle_and_origin(): void
    {
        [$request, $attachment] = $this->createReturn();
        $oldDocumentId = DB::table('documentos_frete')->insertGetId([
            'veiculo_id' => 1,
            'parceiro_origem' => 'TRANSPORTADORA TESTE',
            'parceiro_destino' => 'DESTINO ANTIGO',
            'numero_documento' => '467',
            'data_emissao' => '2026-07-07 10:00:00',
            'valor_total' => 5000,
            'tipo_documento' => 'CTe',
        ]);

        $this->processReturn($request, $attachment);

        $this->assertDatabaseCount('documentos_frete', 2);
        $this->assertDatabaseHas('documentos_frete', [
            'id' => $oldDocumentId,
            'chave_cte' => null,
            'cte_email_request_id' => null,
            'data_emissao' => '2026-07-07 10:00:00',
        ]);
        $this->assertDatabaseHas('documentos_frete', [
            'chave_cte' => $attachment->fresh()->metadata['chave_cte'],
            'numero_documento' => '467',
            'cte_email_request_id' => $request->id,
            'viagem_id' => $request->viagem_id,
            'data_emissao' => '2026-10-29 10:44:00',
        ]);
        $this->assertSame('completed', $request->fresh()->status);
    }

    public function test_registers_distinct_access_keys_with_the_same_document_number(): void
    {
        [$request, $attachment] = $this->createReturn();
        $this->processReturn($request, $attachment);

        $xml = Storage::disk('local')->get($attachment->path);
        Storage::disk('local')->put($attachment->path, str_replace(
            '42261066971167000108570010000004671000019247',
            '42261066971167000108570020000004671000019247',
            $xml,
        ));

        $this->processReturn($request, $attachment);

        $this->assertDatabaseCount('documentos_frete', 2);
        $this->assertSame(2, DocumentoFrete::query()->where('numero_documento', '467')->count());
    }

    public function test_reprocessing_the_same_key_reuses_the_document_without_repeating_linking_jobs(): void
    {
        [$request, $attachment] = $this->createReturn();
        $this->processReturn($request, $attachment);
        $documentId = $attachment->fresh()->metadata['documento_frete_id'];

        $attachment->refresh()->update(['metadata' => [
            ...$attachment->metadata,
            'error_message' => 'Erro de uma tentativa anterior',
        ]]);

        $this->processReturn($request, $attachment);

        $this->assertDatabaseCount('documentos_frete', 1);
        $this->assertSame($documentId, $attachment->fresh()->metadata['documento_frete_id']);
        $this->assertArrayNotHasKey('error_message', $attachment->fresh()->metadata);
        $this->assertSame('completed', $request->fresh()->status);
        Queue::assertPushed(VincularRegistroResultadoJob::class, 1);
        Queue::assertPushed(VincularViagemDocumentoFrete::class, 1);
    }

    public function test_does_not_take_a_document_already_linked_to_another_request(): void
    {
        [$request, $attachment] = $this->createReturn();
        $this->processReturn($request, $attachment);

        $otherRequest = CteEmailRequest::query()->create([
            'viagem_id' => $request->viagem_id,
            'documento_transporte' => $request->documento_transporte,
            'status' => 'response_received',
        ]);

        try {
            $this->processReturn($otherRequest, $attachment);
            $this->fail('O documento não deve ser transferido para outra solicitação.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('outra viagem ou solicitação', $exception->getMessage());
        }

        $this->assertDatabaseCount('documentos_frete', 1);
        $this->assertSame($request->id, DocumentoFrete::query()->firstOrFail()->cte_email_request_id);
        $this->assertSame('failed', $otherRequest->fresh()->status);
        Queue::assertPushed(VincularViagemDocumentoFrete::class, 1);
    }

    public function test_rejects_a_return_without_a_valid_access_key(): void
    {
        [$request, $attachment] = $this->createReturn();
        $xml = Storage::disk('local')->get($attachment->path);
        Storage::disk('local')->put($attachment->path, str_replace(
            'Id="CTe42261066971167000108570010000004671000019247"',
            '',
            $xml,
        ));

        try {
            $this->processReturn($request, $attachment);
            $this->fail('Um retorno sem chave válida não deve ser registrado.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('chave de acesso válida', $exception->getMessage());
        }

        $this->assertDatabaseCount('documentos_frete', 0);
        $this->assertSame('failed', $request->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_preserves_the_existing_duplicate_rule_for_imports_without_an_access_key(): void
    {
        DB::table('veiculos')->insert(['id' => 1]);
        $data = [
            'veiculo_id' => 1,
            'parceiro_origem' => 'TRANSPORTADORA TESTE',
            'parceiro_destino' => 'DESTINO',
            'numero_documento' => '467',
            'data_emissao' => '2026-07-07 10:00:00',
            'valor_total' => 50,
            'tipo_documento' => 'CTe',
        ];

        DocumentoFrete::withoutEvents(function () use ($data): void {
            $action = new RegistrarDocumentoFrete;
            $this->assertNotNull($action->handle($data));
            $this->assertNull($action->handle($data));
        });

        $this->assertDatabaseCount('documentos_frete', 1);
    }

    private function processReturn(CteEmailRequest $request, IncomingEmailAttachment $attachment): void
    {
        DocumentoFrete::withoutEvents(fn () => app(CteReturnDocumentService::class)->processAttachment($request, $attachment));
    }

    private function createReturn(): array
    {
        Storage::fake('local');
        Storage::disk('local')->put('cte/return.xml', <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <CTe xmlns="http://www.portalfiscal.inf.br/cte">
                <infCte Id="CTe42261066971167000108570010000004671000019247">
                    <ide><tpCTe>0</tpCTe><nCT>467</nCT><serie>1</serie><dhEmi>2026-10-29T10:44:00</dhEmi></ide>
                    <emit><xNome>TRANSPORTADORA TESTE</xNome></emit>
                    <vPrest><vTPrest>100.00</vTPrest><vRec>100.00</vRec></vPrest>
                </infCte>
            </CTe>
            XML);

        DB::table('veiculos')->insert(['id' => 1]);
        $viagemId = DB::table('viagens')->insertGetId([
            'veiculo_id' => 1,
            'documento_transporte' => 'DT-123',
        ]);

        $request = CteEmailRequest::query()->create([
            'viagem_id' => $viagemId,
            'documento_transporte' => 'DT-123',
            'status' => 'response_received',
        ]);

        $attachment = IncomingEmailAttachment::query()->create([
            'kind' => 'xml',
            'disk' => 'local',
            'path' => 'cte/return.xml',
            'status' => 'pending',
        ]);

        return [$request, $attachment];
    }
}
