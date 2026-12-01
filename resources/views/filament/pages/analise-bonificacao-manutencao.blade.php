<x-filament-panels::page>
    <style>
        .bonificacao-table-wrap { overflow-x: auto; max-height: 36rem; }
        .bonificacao-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .bonificacao-table th, .bonificacao-table td { padding: .65rem; text-align: left; border-bottom: 1px solid #d1d5db; vertical-align: top; }
        .bonificacao-table th { position: sticky; top: 0; background: var(--gray-50, #f9fafb); color: #111827; z-index: 1; }
        .dark .bonificacao-table th { background: #18181b; color: #f4f4f5; }
        .bonificacao-controls { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
        .bonificacao-summary { display: flex; flex-wrap: wrap; gap: 1.5rem; }
        .bonificacao-summary strong { display: block; font-size: 1.2rem; }
        .bonificacao-note { font-size: .875rem; opacity: .8; }
    </style>

    <form wire:submit="processar" class="space-y-4">
        {{ $this->form }}
        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="processar" icon="heroicon-o-calculator">
            Processar análise
        </x-filament::button>
    </form>

    @php
        $analise = $this->analise;
        $moeda = fn ($centavos) => $centavos === null ? '—' : 'R$ '.number_format($centavos / 100, 2, ',', '.');
        $percentual = fn ($valor) => $valor === null ? '—' : number_format((float) $valor, 2, ',', '.').'%';
    @endphp

    @if ($analise)
        <x-filament::section heading="Resumo — {{ \Carbon\Carbon::createFromFormat('Y-m', $analise['mes'])->format('m/Y') }}">
            <div class="bonificacao-summary">
                <div>Com bonificação<strong>{{ $analise['aprovados'] }}</strong></div>
                <div>Sem bonificação<strong>{{ $analise['reprovados'] }}</strong></div>
                <div>Com pendências<strong>{{ $analise['pendentes'] }}</strong></div>
                <div>Valor enviado<strong>{{ $moeda($analise['total']) }}</strong></div>
                <div>Desconsiderado<strong>{{ $moeda($analise['total'] - $analise['considerado']) }}</strong></div>
                <div>Considerado<strong>{{ $moeda($analise['considerado']) }}</strong></div>
            </div>
            <p class="bonificacao-note" style="margin-top: 1rem">Percentual = (custos considerados ÷ 3) ÷ faturamento do mês × 100. Até o limite, inclusive, dá direito à bonificação. A decisão usa o percentual sem arredondamento.</p>
            @if ($analise['novos'])
                <p role="status" style="margin-top: 1rem"><x-filament::badge color="warning">{{ $analise['novos'] }} produto(s) não revisado(s)</x-filament::badge> Estão incluídos no cálculo. Revise os produtos abaixo antes de concluir a avaliação.</p>
            @endif
            <p class="bonificacao-note" style="margin-top: 1rem">A análise fica disponível nesta tela por até duas horas. As regras salvas por código de produto são reutilizadas em todos os próximos relatórios.</p>
        </x-filament::section>

        <x-filament::section heading="Resultado por veículo">
            <div class="bonificacao-table-wrap">
                <table class="bonificacao-table">
                    <thead><tr><th>Placa</th><th>Total enviado</th><th>Desconsiderado</th><th>Custo considerado</th><th>Média mensal</th><th>Faturamento</th><th>% gasto</th><th>Limite</th><th>Bonificação</th></tr></thead>
                    <tbody>
                        @foreach ($analise['veiculos'] as $veiculo)
                            <tr wire:key="veiculo-{{ $veiculo['placa'] }}">
                                <td><button type="button" wire:click="$set('placaProduto', '{{ $veiculo['placa'] }}')" title="Ver itens deste veículo" style="text-decoration: underline">{{ $veiculo['placa'] }}</button></td>
                                <td>{{ $moeda($veiculo['total']) }}</td>
                                <td>{{ $moeda($veiculo['total'] - $veiculo['considerado']) }}</td>
                                <td>{{ $moeda($veiculo['considerado']) }}</td>
                                <td>{{ $moeda($veiculo['media']) }}</td>
                                <td>{{ $moeda($veiculo['faturamento']) }}</td>
                                <td>{{ $percentual($veiculo['percentual']) }}</td>
                                <td>{{ $percentual($veiculo['limite']) }}</td>
                                <td>
                                    <x-filament::badge :color="$veiculo['bonificacao'] === null ? 'warning' : ($veiculo['bonificacao'] ? 'success' : 'danger')">
                                        {{ $veiculo['bonificacao'] === null ? 'Pendente' : ($veiculo['bonificacao'] ? 'Sim' : 'Não') }}
                                    </x-filament::badge>
                                    @foreach ($veiculo['pendencias'] as $pendencia)<div class="bonificacao-note">{{ $pendencia }}</div>@endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section heading="Revisão de produtos">
            <div class="space-y-4">
                <div class="bonificacao-controls">
                    <x-filament::input.wrapper>
                        <x-filament::input type="search" wire:model.live.debounce.400ms="buscaProduto" placeholder="Buscar código, produto ou grupo" aria-label="Buscar produto" />
                    </x-filament::input.wrapper>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="filtroProduto" aria-label="Classificação">
                            <option value="">Todas as classificações</option>
                            <option value="novo">Novos / não revisados</option>
                            <option value="considerar">Considerar</option>
                            <option value="desconsiderar">Desconsiderar</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="placaProduto" aria-label="Filtrar por veículo">
                            <option value="">Todos os veículos</option>
                            @foreach ($analise['veiculos'] as $veiculo)<option value="{{ $veiculo['placa'] }}">{{ $veiculo['placa'] }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <p class="bonificacao-note">A regra é por produto e vale para todos os veículos. O filtro por placa mostra os produtos presentes naquele veículo; o total geral do produto permanece indicado.</p>
                <div class="bonificacao-controls">
                    <x-filament::button color="gray" wire:click="selecionarVisiveis">Selecionar filtrados</x-filament::button>
                    <x-filament::button color="gray" wire:click="$set('selecionados', [])">Limpar seleção</x-filament::button>
                    <span>{{ count($selecionados) }} selecionado(s)</span>
                </div>
                <x-filament::input.wrapper>
                    <x-filament::input wire:model="motivo" maxlength="500" placeholder="Motivo da regra (opcional)" aria-label="Motivo da regra" />
                </x-filament::input.wrapper>
                @error('motivo')<p role="alert">{{ $message }}</p>@enderror
                @error('selecionados')<p role="alert">{{ $message }}</p>@enderror
                <div class="bonificacao-controls">
                    <x-filament::button color="success" wire:click="classificar(true)" wire:loading.attr="disabled">Considerar sempre</x-filament::button>
                    <x-filament::button color="danger" wire:click="classificar(false)" wire:loading.attr="disabled">Desconsiderar sempre</x-filament::button>
                </div>
                <div class="bonificacao-table-wrap">
                    <table class="bonificacao-table">
                        <thead><tr><th>Selecionar</th><th>Código</th><th>Produto / grupo</th><th>Lançamentos</th><th>Total geral</th>@if ($placaProduto)<th>Total na placa</th>@endif<th>Regra</th><th>Motivo</th></tr></thead>
                        <tbody>
                            @forelse ($this->produtosFiltrados as $key => $produto)
                                <tr wire:key="produto-{{ $key }}">
                                    <td><input type="checkbox" wire:model.live="selecionados" value="{{ $key }}" aria-label="Selecionar {{ $produto['descricao'] }}"></td>
                                    <td>{{ $produto['codigo'] }}</td>
                                    <td>{{ $produto['descricao'] }}<div class="bonificacao-note">{{ $produto['grupo'] }}</div></td>
                                    <td>{{ $produto['lancamentos'] }}</td>
                                    <td>{{ $moeda($produto['total']) }}</td>
                                    @if ($placaProduto)<td>{{ $moeda($produto['placas'][$placaProduto]) }}</td>@endif
                                    <td><x-filament::badge :color="match ($produto['classificacao']) { 'novo' => 'warning', 'considerar' => 'success', default => 'gray' }">{{ match ($produto['classificacao']) { 'novo' => 'Novo — incluído', 'considerar' => 'Considerar', default => 'Desconsiderar' } }}</x-filament::badge></td>
                                    <td>{{ $produto['motivo'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8">Nenhum produto encontrado para os filtros.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <x-filament::button color="gray" wire:click="limparAnalise">Encerrar e apagar análise temporária</x-filament::button>
            </div>
        </x-filament::section>
    @elseif ($analiseId)
        <p role="status">A análise expirou. Envie novamente os relatórios; as regras de produtos continuam salvas.</p>
    @endif
</x-filament-panels::page>
