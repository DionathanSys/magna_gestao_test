<?php

namespace App\Filament\Pages;

use App\Models\BonificacaoProdutoRegra;
use App\Services\Relatorios\BonificacaoManutencaoService;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use UnitEnum;

class AnaliseBonificacaoManutencao extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static string|UnitEnum|null $navigationGroup = 'Relatórios';

    protected static ?string $title = 'Análise de bonificação por manutenção';

    protected static ?string $navigationLabel = 'Bonificação por manutenção';

    protected string $view = 'filament.pages.analise-bonificacao-manutencao';

    public ?array $data = [];

    #[Locked]
    public ?string $analiseId = null;

    public array $selecionados = [];

    public string $motivo = '';

    public string $filtroProduto = '';

    public string $buscaProduto = '';

    public string $placaProduto = '';

    public function mount(): void
    {
        $this->form->fill(['mes' => now()->format('Y-m')]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('mes')
                ->label('Mês em análise')
                ->type('month')->required()->rules(['date_format:Y-m'])
                ->helperText('O faturamento deve corresponder a este mês. Todos os custos enviados serão somados e divididos por 3.')
                ->columnSpanFull(),
            $this->upload('manutencao', 'Custos de manutenção (Excel)')
                ->helperText('Colunas: Placa, Cód. Produto, Produto e Vlr. Total. Aceita o relatório do ERP com cabeçalho na linha 3.'),
            $this->upload('faturamento', 'Faturamento do mês (Excel)')
                ->helperText('Colunas: placa e faturamento. Informe uma linha por placa; valores em reais.'),
        ])->statePath('data');
    }

    private function upload(string $nome, string $label): FileUpload
    {
        return FileUpload::make($nome)->label($label)->required()
            ->disk('local')->directory('bonificacao-temporaria')->visibility('private')
            ->acceptedFileTypes([
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-excel',
            ])->maxSize(10240);
    }

    public function processar(): void
    {
        $data = $this->form->getState();
        $disk = Storage::disk('local');
        try {
            $dados = app(BonificacaoManutencaoService::class)->lerArquivos(
                $disk->path($data['manutencao']), $disk->path($data['faturamento']),
            );
            $this->limparAnalise();
            $this->analiseId = (string) Str::uuid();
            $dados['mes'] = $data['mes'];
            // Apenas agregados temporários, fora do banco e isolados por usuário/análise.
            Cache::store('file')->put($this->cacheKey(), $dados, now()->addHours(2));
            unset($this->analise);
            Notification::make()->title('Análise processada')->success()->send();
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title('Não foi possível ler os relatórios')
                ->body('Verifique se os arquivos são planilhas Excel válidas e tente novamente.')->danger()->send();
        } finally {
            $disk->delete([$data['manutencao'], $data['faturamento']]);
            $this->form->fill(['mes' => $data['mes'], 'manutencao' => null, 'faturamento' => null]);
        }
    }

    #[Computed]
    public function analise(): ?array
    {
        $dados = $this->dados();

        return $dados === null ? null : [
            ...app(BonificacaoManutencaoService::class)->analisar($dados),
            'mes' => $dados['mes'],
        ];
    }

    #[Computed]
    public function produtosFiltrados(): array
    {
        return array_filter($this->analise['produtos'] ?? [], function ($produto) {
            return ($this->filtroProduto === '' || $produto['classificacao'] === $this->filtroProduto)
                && ($this->placaProduto === '' || array_key_exists($this->placaProduto, $produto['placas']))
                && ($this->buscaProduto === '' || str_contains(
                    Str::lower(Str::ascii($produto['codigo'].' '.$produto['descricao'].' '.$produto['grupo'])),
                    Str::lower(Str::ascii($this->buscaProduto)),
                ));
        });
    }

    public function selecionarVisiveis(): void
    {
        $this->selecionados = array_keys($this->produtosFiltrados);
    }

    public function classificar(bool $considerar): void
    {
        $this->validate([
            'selecionados' => ['required', 'array', 'min:1'],
            'selecionados.*' => ['required', 'string'],
            'motivo' => ['nullable', 'string', 'max:500'],
        ], ['selecionados.required' => 'Selecione pelo menos um produto.']);
        $dados = $this->dados();
        if ($dados === null) {
            Notification::make()->title('A análise expirou. Envie os relatórios novamente.')->warning()->send();

            return;
        }
        foreach ($this->selecionados as $key) {
            if (! isset($dados['produtos'][$key])) {
                throw ValidationException::withMessages(['selecionados' => 'Produto não encontrado nesta análise.']);
            }
        }
        DB::transaction(function () use ($dados, $considerar) {
            foreach ($this->selecionados as $key) {
                $produto = $dados['produtos'][$key];
                BonificacaoProdutoRegra::query()->updateOrCreate(['codigo' => $produto['codigo']], [
                    'descricao' => Str::limit($produto['descricao'], 255, ''),
                    'considerar' => $considerar,
                    'motivo' => trim($this->motivo) ?: null,
                ]);
            }
        });
        $this->selecionados = [];
        $this->motivo = '';
        unset($this->analise, $this->produtosFiltrados);
        Notification::make()->title('Regras salvas e análise recalculada')->success()->send();
    }

    public function limparAnalise(): void
    {
        if ($this->analiseId) {
            Cache::store('file')->forget($this->cacheKey());
        }
        $this->analiseId = null;
        $this->selecionados = [];
        $this->placaProduto = '';
        $this->filtroProduto = '';
        $this->buscaProduto = '';
        unset($this->analise, $this->produtosFiltrados);
    }

    private function dados(): ?array
    {
        return $this->analiseId ? Cache::store('file')->get($this->cacheKey()) : null;
    }

    private function cacheKey(): string
    {
        return 'bonificacao-manutencao:'.auth()->id().':'.$this->analiseId;
    }
}
