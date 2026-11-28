<x-filament-panels::page>
    <x-filament::section heading="Período de acompanhamento">
        <form wire:submit="refreshDashboard" class="flex flex-wrap items-end gap-4">
            <div>
                <label for="document-start" class="text-sm font-medium">De</label>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" id="document-start" wire:model="startDate" required />
                </x-filament::input.wrapper>
                @error('startDate') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="document-end" class="text-sm font-medium">Até</label>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" id="document-end" wire:model="endDate" required />
                </x-filament::input.wrapper>
                @error('endDate') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
            </div>
            <x-filament::button type="submit" icon="heroicon-o-arrow-path" wire:loading.attr="disabled">Atualizar</x-filament::button>
        </form>
        <p class="mt-3 text-sm text-gray-500">Contagens e registros recentes usam a data de entrada no sistema. Valores usam a competência das viagens e incluem os documentos vinculados, mesmo quando recebidos depois. Somente o fluxo de notas recebidas é considerado nas solicitações e nos valores.</p>
    </x-filament::section>

    @php
        $dashboard = $this->dashboard;
        $titles = ['emails' => 'E-mails recebidos', 'notes' => 'Notas recebidas', 'groups' => 'Grupos de notas', 'requests' => 'Solicitações de CT-e'];
        $pendingLabels = [
            'unpaired_notes' => 'Notas sem par',
            'groups_without_trip' => 'Grupos sem viagem',
            'trips_without_request' => 'Viagens sem solicitação ativa',
            'awaiting_return' => 'Solicitações aguardando conclusão do retorno',
            'completed_without_document' => 'Concluídas sem documento de frete',
            'failed_requests' => 'Solicitações com falha',
        ];
        $money = fn ($value) => 'R$ '.number_format($value, 2, ',', '.');
    @endphp

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @foreach($titles as $entity => $title)
            <x-filament::section :heading="$title">
                <div class="mb-3 text-3xl font-bold">{{ number_format(array_sum($dashboard['statuses'][$entity]), 0, ',', '.') }}</div>
                <dl class="space-y-2 text-sm">
                    @forelse($dashboard['statuses'][$entity] as $status => $count)
                        <div class="flex justify-between gap-3">
                            <dt>{{ $this->statusLabel($status) }}</dt><dd class="font-semibold">{{ $count }}</dd>
                        </div>
                    @empty
                        <p class="text-gray-500">Nenhum registro no período.</p>
                    @endforelse
                </dl>
                <x-filament::link :href="$this->resourceUrl($entity)" class="mt-4">Consultar {{ mb_strtolower($title) }}</x-filament::link>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section heading="Pendências do período" description="Indicadores independentes: a mesma operação pode aparecer em mais de uma etapa. As listagens de consulta permitem tratar os registros.">
        <div class="grid gap-4 md:grid-cols-3">
            @foreach($pendingLabels as $key => $label)
                <div class="rounded-lg bg-gray-50 p-4 dark:bg-white/5">
                    <p class="text-sm text-gray-500">{{ $label }}</p>
                    <p class="mt-1 text-2xl font-semibold">{{ $dashboard['pending'][$key] }}</p>
                    @if($dashboard['pending'][$key])
                        <details class="mt-3 text-sm">
                            <summary class="cursor-pointer">Ver até 5 pendências mais antigas</summary>
                            <ul class="mt-2 space-y-2">
                                @foreach($dashboard['pendingRecords'][$key] as $record)
                                    @php
                                        $entity = match($key) { 'unpaired_notes' => 'notes', 'groups_without_trip' => 'groups', 'trips_without_request' => 'trips', default => 'requests' };
                                        $reference = match($key) { 'unpaired_notes' => 'Nota '.$record->numero_nota, 'groups_without_trip' => 'Grupo #'.$record->id, 'trips_without_request' => 'Viagem '.$record->numero_viagem, default => 'Solicitação #'.$record->id };
                                    @endphp
                                    <li><x-filament::link :href="$this->resourceUrl($entity, $record->id)">{{ $reference }}</x-filament::link><p class="text-xs text-gray-500">{{ $record->created_at?->format('d/m/Y H:i') }}</p></li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section heading="Últimos 5 grupos de notas — rastreabilidade" description="Par obrigatório de venda e remessa, viagem, solicitação e documentos de frete relacionados.">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr class="border-b border-gray-200 dark:border-white/10">
                    @foreach(['Grupo / entrada', 'Venda / remessa', 'Integrado / veículo', 'Viagem / agrupamento', 'Status / pendência', 'Solicitações / documentos de frete'] as $heading)
                        <th class="p-3">{{ $heading }}</th>
                    @endforeach
                </tr></thead>
                <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                    @forelse($dashboard['recentGroups'] as $group)
                        <tr>
                            <td class="p-3"><x-filament::link :href="$this->resourceUrl('groups', $group->id)">#{{ $group->id }}</x-filament::link><p class="text-xs text-gray-500">{{ $group->created_at?->format('d/m/Y H:i') }}</p></td>
                            <td class="p-3">
                                <p>Venda: @if($group->saleDocument)<x-filament::link :href="$this->resourceUrl('notes', $group->saleDocument->id)">{{ $group->sale_number }}</x-filament::link>@else — @endif</p>
                                <p>Remessa: @if($group->remittanceDocument)<x-filament::link :href="$this->resourceUrl('notes', $group->remittanceDocument->id)">{{ $group->remittance_number }}</x-filament::link>@else — @endif</p>
                            </td>
                            <td class="p-3">{{ $group->integrado?->nome ?? '—' }}<p class="text-xs text-gray-500">{{ $group->viagem?->veiculo?->placa ?? 'Sem veículo' }}</p></td>
                            <td class="p-3">
                                @if($group->viagem)
                                    <x-filament::link :href="$this->resourceUrl('trips', $group->viagem_id)">{{ $group->viagem->numero_viagem }}</x-filament::link>
                                    <p class="text-xs text-gray-500">{{ $group->viagem->documento_transporte }}</p>
                                @else Sem viagem @endif
                            </td>
                            <td class="p-3">
                                <x-filament::badge>{{ $this->statusLabel($group->status) }}</x-filament::badge>
                                <p class="mt-2 text-xs">{{ $group->pending_summary }}</p>
                                @if(data_get($group->payload, 'automatic_cte.reason'))
                                    <p class="mt-2 text-xs text-warning-600">CT-e automático: {{ data_get($group->payload, 'automatic_cte.reason') }}</p>
                                @endif
                            </td>
                            <td class="space-y-2 p-3">
                                @forelse($group->dashboardRequests as $request)
                                    <div><x-filament::link :href="$this->resourceUrl('requests', $request->id)">#{{ $request->id }} — {{ $this->statusLabel($request->status) }}</x-filament::link>
                                    </div>
                                @empty Sem solicitação @endforelse
                                @foreach($group->dashboardDocuments as $document)
                                    <p class="text-xs">{{ $document->tipo_documento?->value }} nº {{ $document->numero_documento }} — {{ $money($document->valor_liquido) }} líquido</p>
                                @endforeach
                            </td>
                        </tr>
                    @empty <tr><td colspan="6" class="p-4 text-gray-500">Nenhum grupo no período.</td></tr> @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <div class="grid gap-4 xl:grid-cols-2">
        <x-filament::section heading="Últimos 5 e-mails recebidos">
            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                @forelse($dashboard['recentEmails'] as $email)
                    <li class="space-y-1 py-3">
                        <x-filament::link :href="$this->resourceUrl('emails', $email->id)">{{ $email->subject ?: '(Sem assunto)' }}</x-filament::link>
                        <p class="text-xs text-gray-500">{{ $email->created_at?->format('d/m/Y H:i') }} · {{ $this->statusLabel($email->status) }}</p>
                        @if($email->error_message)<p class="text-sm text-danger-600">{{ $email->error_message }}</p>@endif
                    </li>
                @empty <li class="py-3 text-gray-500">Nenhum e-mail no período.</li> @endforelse
            </ul>
        </x-filament::section>
        <x-filament::section heading="Últimas 5 notas recebidas">
            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                @forelse($dashboard['recentNotes'] as $note)
                    <li class="space-y-1 py-3">
                        <x-filament::link :href="$this->resourceUrl('notes', $note->id)">Nota {{ $note->numero_nota }} — {{ match($note->tipo_documento) { 'sale' => 'Venda', 'remittance' => 'Remessa', default => 'Não classificada' } }}</x-filament::link>
                        <p class="text-xs text-gray-500">{{ $note->created_at?->format('d/m/Y H:i') }} · {{ $this->statusLabel($note->status) }}</p>
                        <p class="text-sm">{{ $note->pending_summary }}</p>
                    </li>
                @empty <li class="py-3 text-gray-500">Nenhuma nota no período.</li> @endforelse
            </ul>
        </x-filament::section>
    </div>

    <x-filament::section heading="Últimas 5 solicitações de CT-e">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr class="border-b border-gray-200 dark:border-white/10">
                    @foreach(['Solicitação', 'Viagem / veículo', 'Status', 'Envio / resposta', 'Documentos / erro'] as $heading)<th class="p-3">{{ $heading }}</th>@endforeach
                </tr></thead>
                <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                    @forelse($dashboard['recentRequests'] as $request)
                        <tr>
                            <td class="p-3"><x-filament::link :href="$this->resourceUrl('requests', $request->id)">#{{ $request->id }}</x-filament::link><p class="text-xs text-gray-500">{{ $request->created_at?->format('d/m/Y H:i') }}</p></td>
                            <td class="p-3">{{ $request->viagem?->numero_viagem ?? '—' }}<p>{{ $request->viagem?->veiculo?->placa ?? '—' }}</p></td>
                            <td class="p-3"><x-filament::badge>{{ $this->statusLabel($request->status) }}</x-filament::badge></td>
                            <td class="p-3"><p>Envio: {{ $request->sent_at?->format('d/m/Y H:i') ?? '—' }}</p><p>Resposta: {{ $request->last_response_at?->format('d/m/Y H:i') ?? '—' }}</p></td>
                            <td class="p-3">{{ $request->documentosFrete->pluck('numero_documento')->implode(', ') ?: 'Sem documento de frete' }}
                                @if($request->error_message)<p class="text-danger-600">{{ $request->error_message }}</p>@endif
                            </td>
                        </tr>
                    @empty <tr><td colspan="5" class="p-4 text-gray-500">Nenhuma solicitação no período.</td></tr> @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section heading="Valores das viagens por veículo" description="Viagens não ignoradas originadas de grupos de notas, pela competência. Cada documento é contado uma única vez, sem rateio entre viagens.">
        <div class="mb-4 flex flex-wrap gap-6 text-sm">
            <p>Viagens: <strong>{{ $dashboard['financial']['trips'] }}</strong></p>
            <p>Documentos: <strong>{{ $dashboard['financial']['documents'] }}</strong></p>
            <p>Bruto: <strong>{{ $money($dashboard['financial']['total']) }}</strong></p>
            <p>ICMS: <strong>{{ $money($dashboard['financial']['tax']) }}</strong></p>
            <p>Líquido: <strong>{{ $money($dashboard['financial']['net']) }}</strong></p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr class="border-b border-gray-200 dark:border-white/10">@foreach(['Veículo', 'Viagens', 'Km pagos', 'Documentos', 'Bruto', 'ICMS', 'Líquido'] as $heading)<th class="p-3">{{ $heading }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                    @forelse($dashboard['financial']['vehicles'] as $row)
                        <tr><td class="p-3">{{ $row['label'] }}</td><td class="p-3">{{ $row['trips'] }}</td><td class="p-3">{{ number_format($row['km'], 1, ',', '.') }}</td><td class="p-3">{{ $row['documents'] }}</td><td class="p-3">{{ $money($row['total']) }}</td><td class="p-3">{{ $money($row['tax']) }}</td><td class="p-3 font-semibold">{{ $money($row['net']) }}</td></tr>
                    @empty <tr><td colspan="7" class="p-4 text-gray-500">Nenhuma viagem no período.</td></tr> @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section heading="Valores por agrupamento / documento de transporte" description="Até 20 agrupamentos com maior valor líquido. CT-es compartilhados são contabilizados uma vez no agrupamento, sem atribuir seu valor integral a cada viagem.">
        <p class="mb-3 text-sm text-gray-500">{{ $dashboard['financial']['group_count'] }} agrupamento(s) no período.</p>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr class="border-b border-gray-200 dark:border-white/10">@foreach(['Agrupamento', 'Veículos', 'Viagens', 'Números dos documentos', 'Bruto', 'Líquido'] as $heading)<th class="p-3">{{ $heading }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                    @forelse($dashboard['financial']['groups'] as $row)
                        <tr><td class="p-3">{{ $row['label'] }}</td><td class="p-3">{{ $row['vehicles'] ?: '—' }}</td><td class="p-3">{{ $row['trips'] }}</td><td class="p-3">{{ $row['numbers'] ?: 'Sem documento' }}</td><td class="p-3">{{ $money($row['total']) }}</td><td class="p-3 font-semibold">{{ $money($row['net']) }}</td></tr>
                    @empty <tr><td colspan="6" class="p-4 text-gray-500">Nenhum agrupamento no período.</td></tr> @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
