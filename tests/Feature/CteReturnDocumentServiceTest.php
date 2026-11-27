<?php

namespace Tests\Feature;

use App\Models\CteEmailRequest;
use App\Models\IncomingEmailAttachment;
use App\Services\Bugio\CteReturnDocumentService;
use App\Services\DocumentoFrete\DocumentoFreteService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('incoming_email_attachments');
        Schema::dropIfExists('cte_email_requests');
        Schema::dropIfExists('viagens');
        Schema::dropIfExists('veiculos');

        parent::tearDown();
    }

    public function test_does_not_complete_the_request_when_the_freight_document_is_not_created(): void
    {
        Storage::fake('local');

        Storage::disk('local')->put('cte/return.xml', <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <CTe xmlns="http://www.portalfiscal.inf.br/cte">
                <infCte Id="CTe35260912345678000123570010000000011000000010">
                    <ide><tpCTe>0</tpCTe><nCT>123</nCT></ide>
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
}
