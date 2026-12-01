<?php

namespace Tests\Feature;

use App\Filament\Pages\AnaliseBonificacaoManutencao;
use App\Models\BonificacaoProdutoRegra;
use App\Models\User;
use App\Models\Veiculo;
use App\Services\Relatorios\BonificacaoManutencaoService;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Tests\TestCase;

class BonificacaoManutencaoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        Schema::create('veiculos', function (Blueprint $table) {
            $table->id();
            $table->string('placa');
            $table->softDeletes();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_01_120000_create_bonificacao_manutencao_rules.php'))->up();
        Storage::fake('local');
    }

    public function test_reads_erp_header_and_ignores_footer_without_filtering_dates(): void
    {
        $custos = $this->excel('custos.xls', [
            ['arquivo'], ['Emissão:30/11/2026'],
            ['Placa', 'Cód. Produto', 'Produto', 'Vlr. Total', 'Dt. Neg.', 'Grupo Produto'],
            ['abc-1d23', 15, 'Peça', 100.06, '01/08/2026', 'Peças'],
            ['ABC1D23', 15, 'Peça', 'R$ 1.200,50', '30/11/2026', 'Peças'],
            [null, null, null, 1300.56],
        ]);
        $receita = $this->excel('receita.xls', [['placa', 'faturamento'], ['ABC1D23', '20.000,00']]);

        $dados = app(BonificacaoManutencaoService::class)->lerArquivos($custos, $receita);

        $this->assertSame(130056, $dados['produtos']['p:15']['total']);
        $this->assertSame(2, $dados['produtos']['p:15']['lancamentos']);
        $this->assertSame(['ABC1D23' => 130056], $dados['produtos']['p:15']['placas']);
        $this->assertSame(2000000, $dados['faturamento']['ABC1D23']);
    }

    public function test_new_products_are_included_and_saved_exclusions_apply_to_every_vehicle(): void
    {
        Veiculo::create(['placa' => 'ABC1D23', 'limite_manutencao_percentual' => 6.5]);
        $service = app(BonificacaoManutencaoService::class);
        $dados = $this->dados();
        $antes = $service->analisar($dados);
        $this->assertSame(2, $antes['novos']);
        $this->assertFalse($antes['veiculos'][0]['bonificacao']);

        BonificacaoProdutoRegra::create(['codigo' => '2', 'descricao' => 'Excluído', 'considerar' => false, 'motivo' => 'Regra da empresa']);
        $depois = $service->analisar($dados);

        $this->assertSame(1950000, $depois['considerado']);
        $this->assertSame(6.5, $depois['veiculos'][0]['percentual']);
        $this->assertTrue($depois['veiculos'][0]['bonificacao']);
        $this->assertSame(1, $depois['novos']);
        $this->assertSame('Regra da empresa', $depois['produtos']['p:2']['motivo']);
    }

    public function test_does_not_round_down_a_percentage_above_the_limit_to_approve(): void
    {
        Veiculo::create(['placa' => 'ABC1D23', 'limite_manutencao_percentual' => 6.5]);
        $dados = $this->dados();
        $dados['produtos'] = ['p:1' => $dados['produtos']['p:1']];
        $dados['produtos']['p:1']['total']++;
        $dados['produtos']['p:1']['placas']['ABC1D23']++;

        $result = app(BonificacaoManutencaoService::class)->analisar($dados);

        $this->assertFalse($result['veiculos'][0]['bonificacao']);
        $this->assertSame('6.50', number_format($result['veiculos'][0]['percentual'], 2));
    }

    public function test_missing_vehicle_limit_revenue_and_costs_are_pending(): void
    {
        Veiculo::create(['placa' => 'ABC1D23']);
        $dados = $this->dados();
        $dados['faturamento'] = ['DEF4G56' => 0];
        $result = app(BonificacaoManutencaoService::class)->analisar($dados);

        $this->assertSame(2, $result['pendentes']);
        $this->assertSame(0, $result['aprovados']);
        $this->assertContains('Sem limite configurado', $result['veiculos'][0]['pendencias']);
        $this->assertContains('Sem faturamento informado', $result['veiculos'][0]['pendencias']);
        $this->assertContains('Veículo não cadastrado', $result['veiculos'][1]['pendencias']);
        $this->assertContains('Faturamento zerado ou negativo', $result['veiculos'][1]['pendencias']);
        $this->assertContains('Sem itens no relatório de manutenção', $result['veiculos'][1]['pendencias']);
    }

    public function test_product_rule_is_reused_for_a_different_vehicle_in_a_later_report(): void
    {
        BonificacaoProdutoRegra::create(['codigo' => '2', 'descricao' => 'Excluído', 'considerar' => false]);
        Veiculo::create(['placa' => 'DEF4G56', 'limite_manutencao_percentual' => 0]);
        $dados = $this->dados();
        $produto = $dados['produtos']['p:2'];
        $produto['placas'] = ['DEF4G56' => $produto['total']];
        $result = app(BonificacaoManutencaoService::class)->analisar([
            'produtos' => ['p:2' => $produto], 'faturamento' => ['DEF4G56' => 100000],
        ]);

        $this->assertSame(0, $result['novos']);
        $this->assertSame(0, $result['considerado']);
        $this->assertTrue($result['veiculos'][0]['bonificacao']);
    }

    public function test_invalid_item_amount_is_reported_instead_of_being_treated_as_zero(): void
    {
        $custos = $this->excel('custos.xls', [['Placa', 'Cód. Produto', 'Produto', 'Vlr. Total'], ['ABC1D23', 1, 'Peça', 'inválido']]);
        $receita = $this->excel('receita.xls', [['placa', 'faturamento'], ['ABC1D23', 100]]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Manutenção, linha 2: valor monetário inválido');
        app(BonificacaoManutencaoService::class)->lerArquivos($custos, $receita);
    }

    public function test_rejects_duplicate_revenue_instead_of_silently_double_counting(): void
    {
        $custos = $this->excel('custos.xls', [['Placa', 'Cód. Produto', 'Produto', 'Vlr. Total'], ['ABC1D23', 1, 'Peça', 15]]);
        $receita = $this->excel('receita.xls', [['placa', 'faturamento'], ['ABC1D23', 100], ['ABC-1D23', 100]]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('placa ABC1D23 repetida');
        app(BonificacaoManutencaoService::class)->lerArquivos($custos, $receita);
    }

    public function test_page_saves_bulk_rules_recalculates_and_clears_temporary_analysis(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(new User(['id' => 123, 'name' => 'Teste', 'email' => 'teste@example.com']));
        Veiculo::create(['placa' => 'ABC1D23', 'limite_manutencao_percentual' => 6.5]);
        $this->excel('custos.xls', [
            ['Placa', 'Cód. Produto', 'Produto', 'Vlr. Total'],
            ['ABC1D23', 1, 'Peça', 19500],
            ['ABC1D23', 2, 'Excluído', 300],
        ]);
        $this->excel('receita.xls', [['placa', 'faturamento'], ['ABC1D23', 100000]]);
        $page = Livewire::test(AnaliseBonificacaoManutencao::class)
            ->fillForm([
                'mes' => '2026-11',
                'manutencao' => UploadedFile::fake()->createWithContent('custos.xls', Storage::disk('local')->get('custos.xls')),
                'faturamento' => UploadedFile::fake()->createWithContent('receita.xls', Storage::disk('local')->get('receita.xls')),
            ])
            ->call('processar')
            ->assertHasNoFormErrors();
        $this->assertSame([], Storage::disk('local')->allFiles('bonificacao-temporaria'));
        $key = 'bonificacao-manutencao:123:'.$page->get('analiseId');

        try {
            $page
                ->assertSee('Novo — incluído')
                ->set('selecionados', ['p:2'])
                ->set('motivo', 'Regra da empresa')
                ->call('classificar', false)
                ->assertHasNoErrors()
                ->assertSee('Desconsiderar')
                ->assertSee('Regra da empresa')
                ->call('limparAnalise')
                ->assertSet('analiseId', null);
            $this->assertFalse(BonificacaoProdutoRegra::where('codigo', '2')->firstOrFail()->considerar);
            $this->assertNull(Cache::store('file')->get($key));
        } finally {
            Cache::store('file')->forget($key);
        }
    }

    private function dados(): array
    {
        return [
            'produtos' => [
                'p:1' => ['codigo' => '1', 'descricao' => 'Peça', 'grupo' => 'Peças', 'total' => 1950000, 'lancamentos' => 1, 'placas' => ['ABC1D23' => 1950000]],
                'p:2' => ['codigo' => '2', 'descricao' => 'Excluído', 'grupo' => 'Peças', 'total' => 30000, 'lancamentos' => 1, 'placas' => ['ABC1D23' => 30000]],
            ],
            'faturamento' => ['ABC1D23' => 10000000],
        ];
    }

    private function excel(string $nome, array $linhas): string
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($linhas, null, 'A1', true);
        $path = Storage::disk('local')->path($nome);
        (new Xls($book))->save($path);
        $book->disconnectWorksheets();

        return $path;
    }
}
