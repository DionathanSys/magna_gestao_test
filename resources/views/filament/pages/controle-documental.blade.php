<x-filament-panels::page>
    @php
        $dashboard = $this->dashboard;
        $money = fn ($value) => 'R$ '.number_format($value, 2, ',', '.');
        $summaries = [
            'emails' => ['title' => 'E-mails recebidos', 'icon' => 'heroicon-o-envelope', 'accent' => 'indigo'],
            'notes' => ['title' => 'Notas recebidas', 'icon' => 'heroicon-o-document-duplicate', 'accent' => 'teal'],
            'groups' => ['title' => 'Grupos de notas', 'icon' => 'heroicon-o-link', 'accent' => 'amber'],
            'requests' => ['title' => 'Solicitações de CT-e', 'icon' => 'heroicon-o-paper-airplane', 'accent' => 'indigo'],
        ];
        $pendingLabels = [
            'unpaired_notes' => ['label' => 'Notas sem par', 'hint' => 'Aguardando venda ou remessa', 'icon' => 'heroicon-o-document-duplicate'],
            'groups_without_trip' => ['label' => 'Grupos sem viagem', 'hint' => 'Dados ou criação pendentes', 'icon' => 'heroicon-o-link'],
            'trips_without_request' => ['label' => 'Viagens sem solicitação ativa', 'hint' => 'Verifique os dados para emissão', 'icon' => 'heroicon-o-truck'],
            'awaiting_return' => ['label' => 'Aguardando retorno do CT-e', 'hint' => 'Solicitações enviadas ou em processamento', 'icon' => 'heroicon-o-clock'],
            'completed_without_document' => ['label' => 'Concluídas sem documento', 'hint' => 'Conferência do resultado necessária', 'icon' => 'heroicon-o-exclamation-triangle'],
            'failed_requests' => ['label' => 'Solicitações com falha', 'hint' => 'Consulte o erro e reavalie o envio', 'icon' => 'heroicon-o-exclamation-circle'],
        ];
        $activeQueues = count(array_filter($dashboard['pending']));
    @endphp

    <div class="dc-dashboard" wire:loading.class="opacity-60" wire:target="refreshDashboard">
        <section class="dc-toolbar" aria-label="Filtros do dashboard">
            <div>
                <span class="dc-eyebrow"><x-filament::icon icon="heroicon-o-squares-2x2" /> Central de acompanhamento</span>
                <h2>Do recebimento à emissão.</h2>
                <p>Notas, viagens e CT-es conectados em uma única visão.</p>
            </div>
            <form wire:submit="refreshDashboard" class="dc-filter">
                <div class="dc-filter-field">{{ $this->form }}</div>
                <x-filament::button type="submit" icon="heroicon-o-arrow-path" wire:loading.attr="disabled">Atualizar</x-filament::button>
            </form>
        </section>

        <div class="dc-columns">
            @foreach($summaries as $entity => $summary)
                <section class="dc-card dc-stat" data-accent="{{ $summary['accent'] }}" aria-label="{{ $summary['title'] }} por status">
                    <div class="dc-stat-top">
                        <div>
                            <h2 class="dc-stat-label">{{ $summary['title'] }}</h2>
                            <p class="dc-stat-value dc-number">{{ number_format(array_sum($dashboard['statuses'][$entity]), 0, ',', '.') }}</p>
                        </div>
                        <span class="dc-stat-icon"><x-filament::icon :icon="$summary['icon']" /></span>
                    </div>
                    <div class="dc-stat-footer">
                        @forelse($dashboard['statuses'][$entity] as $status => $count)
                            <x-document-control.status :status="$status" :label="$this->statusLabel($status)" :count="$count" />
                        @empty
                            <span class="dc-timestamp">Sem movimentação no período</span>
                        @endforelse
                        <a href="{{ $this->resourceUrl($entity) }}" class="dc-text-link" aria-label="Consultar {{ $summary['title'] }}">Consultar <x-filament::icon icon="heroicon-m-arrow-up-right" /></a>
                    </div>
                </section>
            @endforeach
        </div>

        <div class="dc-columns">
            <x-document-control.panel class="dc-feed-card" title="Grupos de notas" description="Últimos 5 grupos de notas · venda + remessa" icon="heroicon-o-link" :href="$this->resourceUrl('groups')">
                <div class="dc-list">
                    @forelse($dashboard['recentGroups'] as $group)
                        <article class="dc-item">
                            <div class="dc-item-top">
                                <a href="{{ $this->resourceUrl('groups', $group->id) }}" class="dc-item-title">Grupo #{{ $group->id }}</a>
                                <x-document-control.status :status="$group->status" :label="$this->statusLabel($group->status)" />
                            </div>
                            <div class="dc-note-pair">
                                @if($group->saleDocument)
                                    <a href="{{ $this->resourceUrl('notes', $group->saleDocument->id) }}" class="dc-note-link"><span>Venda</span> {{ $group->sale_number ?: '—' }}</a>
                                @else <span class="dc-note-link"><span>Venda</span> Pendente</span> @endif
                                <x-filament::icon icon="heroicon-m-plus" />
                                @if($group->remittanceDocument)
                                    <a href="{{ $this->resourceUrl('notes', $group->remittanceDocument->id) }}" class="dc-note-link"><span>Remessa</span> {{ $group->remittance_number ?: '—' }}</a>
                                @else <span class="dc-note-link"><span>Remessa</span> Pendente</span> @endif
                            </div>
                            <div class="dc-meta">
                                <span><x-filament::icon icon="heroicon-o-truck" /> {{ $group->viagem?->veiculo?->placa ?? 'Sem veículo' }}</span>
                                @if($group->viagem)
                                    <a href="{{ $this->resourceUrl('trips', $group->viagem_id) }}">Viagem {{ $group->viagem->numero_viagem ?: '#'.$group->viagem_id }} <x-filament::icon icon="heroicon-m-arrow-up-right" /></a>
                                @else <span>Viagem não criada</span> @endif
                                <span class="dc-timestamp">{{ $group->created_at?->format('d/m · H:i') }}</span>
                            </div>
                            @if($group->integrado)<p class="dc-inline-message">{{ $group->integrado->nome }}</p>@endif
                            <div class="dc-related-requests">
                                @forelse($group->dashboardRequests as $request)
                                    <a href="{{ $this->resourceUrl('requests', $request->id) }}">Solicitação #{{ $request->id }} · {{ $this->statusLabel($request->status) }}</a>
                                @empty <span class="dc-timestamp">Sem solicitação de CT-e</span> @endforelse
                            </div>
                            @foreach($group->dashboardDocuments as $document)
                                <div class="dc-document-line"><x-filament::icon icon="heroicon-o-check-badge" /><span>{{ $document->tipo_documento?->value }} nº {{ $document->numero_documento }}</span><strong>{{ $money($document->valor_liquido) }}</strong></div>
                            @endforeach
                            @if(data_get($group->payload, 'automatic_cte.reason'))
                                <p class="dc-inline-message" data-tone="warning">{{ data_get($group->payload, 'automatic_cte.reason') }}</p>
                            @elseif($group->status !== 'trip_created')
                                <p class="dc-inline-message">{{ $group->pending_summary }}</p>
                            @endif
                        </article>
                    @empty
                        <x-document-control.empty icon="heroicon-o-link" title="Nenhum grupo no período" description="Os pares de venda e remessa aparecerão aqui assim que forem identificados." />
                    @endforelse
                </div>
                <x-slot:footer>Cada grupo mantém o vínculo entre as notas de origem, a viagem e os documentos emitidos.</x-slot:footer>
            </x-document-control.panel>

            <x-document-control.panel class="dc-feed-card" title="Solicitações de CT-e" description="Últimas 5 solicitações · acompanhe o retorno" icon="heroicon-o-paper-airplane" :href="$this->resourceUrl('requests')">
                <div class="dc-list">
                    @forelse($dashboard['recentRequests'] as $request)
                        <article class="dc-item">
                            <div class="dc-item-top">
                                <a href="{{ $this->resourceUrl('requests', $request->id) }}" class="dc-item-title">Solicitação #{{ $request->id }}</a>
                                <x-document-control.status :status="$request->status" :label="$this->statusLabel($request->status)" />
                            </div>
                            <div class="dc-meta">
                                <span><x-filament::icon icon="heroicon-o-truck" /> {{ $request->viagem?->veiculo?->placa ?? 'Sem veículo' }}</span>
                                @if($request->viagem)<a href="{{ $this->resourceUrl('trips', $request->viagem_id) }}">Viagem {{ $request->viagem->numero_viagem ?: '#'.$request->viagem_id }}</a>@endif
                                <span class="dc-timestamp">{{ $request->created_at?->format('d/m · H:i') }}</span>
                            </div>
                            <div class="dc-meta">
                                <span>Envio: {{ $request->sent_at?->format('d/m H:i') ?? 'aguardando' }}</span>
                                <span>Retorno: {{ $request->last_response_at?->format('d/m H:i') ?? 'aguardando' }}</span>
                            </div>
                            @forelse($request->documentosFrete as $document)
                                <div class="dc-document-line"><x-filament::icon icon="heroicon-o-check-badge" /><span>{{ $document->tipo_documento?->value }} nº {{ $document->numero_documento }}</span><strong>{{ $money($document->valor_liquido) }}</strong></div>
                            @empty <p class="dc-inline-message">Nenhum documento de frete vinculado.</p> @endforelse
                            @if($request->error_message)<p class="dc-inline-message" data-tone="danger">{{ $request->error_message }}</p>@endif
                        </article>
                    @empty
                        <x-document-control.empty icon="heroicon-o-paper-airplane" title="Nenhuma solicitação no período" description="Acompanhe aqui o envio automático e os CT-es recebidos em resposta." />
                    @endforelse
                </div>
                <x-slot:footer>Abra uma solicitação para consultar as notas, as mensagens e o resultado da emissão.</x-slot:footer>
            </x-document-control.panel>
        </div>

        <div class="dc-columns">
            <x-document-control.panel title="O que precisa de atenção" :description="$activeQueues ? $activeQueues.' etapas com pendências no período' : 'Tudo em dia nas etapas monitoradas'" icon="heroicon-o-queue-list">
                <div class="dc-queue">
                    @foreach($pendingLabels as $key => $pending)
                        @php $count = $dashboard['pending'][$key]; @endphp
                        <details class="dc-queue-row" data-clear="{{ $count ? 'false' : 'true' }}" data-severity="{{ in_array($key, ['completed_without_document', 'failed_requests']) ? 'danger' : 'warning' }}">
                            <summary>
                                <span class="dc-queue-icon"><x-filament::icon :icon="$count ? $pending['icon'] : 'heroicon-o-check'" /></span>
                                <span><span class="dc-queue-label">{{ $pending['label'] }}</span><span class="dc-queue-hint">{{ $count ? $pending['hint'] : 'Nenhuma pendência nesta etapa' }}</span></span>
                                <span class="dc-queue-count dc-number">{{ $count }}</span>
                                <x-filament::icon icon="heroicon-m-chevron-right" class="dc-queue-chevron" />
                            </summary>
                            <div class="dc-queue-records">
                                @forelse($dashboard['pendingRecords'][$key] as $record)
                                    @php
                                        $entity = match($key) { 'unpaired_notes' => 'notes', 'groups_without_trip' => 'groups', 'trips_without_request' => 'trips', default => 'requests' };
                                        $reference = match($key) { 'unpaired_notes' => 'Nota '.$record->numero_nota, 'groups_without_trip' => 'Grupo #'.$record->id, 'trips_without_request' => 'Viagem '.($record->numero_viagem ?: '#'.$record->id), default => 'Solicitação #'.$record->id };
                                    @endphp
                                    <a href="{{ $this->resourceUrl($entity, $record->id) }}"><span>{{ $reference }}</span><span class="dc-timestamp">{{ $record->created_at?->format('d/m H:i') }}</span></a>
                                @empty <span class="dc-timestamp">Nenhum registro para tratar.</span> @endforelse
                            </div>
                        </details>
                    @endforeach
                </div>
                <x-slot:footer>Expanda uma etapa para acessar até 5 pendências mais antigas. Uma operação pode aparecer em mais de uma etapa.</x-slot:footer>
            </x-document-control.panel>

            <div x-data="{ activity: 'emails' }">
                <x-document-control.panel title="Últimos recebimentos" description="Os 5 registros mais recentes de cada tipo" icon="heroicon-o-inbox-arrow-down">
                    <x-slot:menu>
                        <div class="dc-tabs" aria-label="Tipo de recebimento">
                            <button type="button" class="dc-tab" :aria-pressed="activity === 'emails'" @click="activity = 'emails'">E-mails</button>
                            <button type="button" class="dc-tab" :aria-pressed="activity === 'notes'" @click="activity = 'notes'">Notas</button>
                        </div>
                    </x-slot:menu>
                    <div x-show="activity === 'emails'" class="dc-list">
                        @forelse($dashboard['recentEmails'] as $email)
                            <article class="dc-item dc-activity">
                                <span class="dc-heading-icon"><x-filament::icon icon="heroicon-o-envelope" /></span>
                                <div class="dc-activity-content">
                                    <a href="{{ $this->resourceUrl('emails', $email->id) }}" class="dc-item-title">{{ $email->subject ?: '(Sem assunto)' }}</a>
                                    <div class="dc-activity-meta"><x-document-control.status :status="$email->status" :label="$this->statusLabel($email->status)" /><span class="dc-timestamp">{{ $email->created_at?->format('d/m · H:i') }}</span></div>
                                    @if($email->error_message)<p class="dc-inline-message" data-tone="danger">{{ $email->error_message }}</p>@endif
                                </div>
                            </article>
                        @empty <x-document-control.empty title="Nenhum e-mail no período" /> @endforelse
                    </div>
                    <div x-show="activity === 'notes'" x-cloak class="dc-list">
                        @forelse($dashboard['recentNotes'] as $note)
                            <article class="dc-item dc-activity">
                                <span class="dc-heading-icon"><x-filament::icon icon="heroicon-o-document-text" /></span>
                                <div class="dc-activity-content">
                                    <a href="{{ $this->resourceUrl('notes', $note->id) }}" class="dc-item-title">Nota {{ $note->numero_nota }} · {{ match($note->tipo_documento) { 'sale' => 'Venda', 'remittance' => 'Remessa', default => 'Não classificada' } }}</a>
                                    <div class="dc-activity-meta"><x-document-control.status :status="$note->status" :label="$this->statusLabel($note->status)" /><span class="dc-timestamp">{{ $note->created_at?->format('d/m · H:i') }}</span></div>
                                    <p class="dc-inline-message">{{ $note->pending_summary }}</p>
                                </div>
                            </article>
                        @empty <x-document-control.empty title="Nenhuma nota no período" /> @endforelse
                    </div>
                    <x-slot:footer>
                        <a x-show="activity === 'emails'" href="{{ $this->resourceUrl('emails') }}" class="dc-text-link">Todos os e-mails <x-filament::icon icon="heroicon-m-arrow-right" /></a>
                        <a x-show="activity === 'notes'" x-cloak href="{{ $this->resourceUrl('notes') }}" class="dc-text-link">Todas as notas <x-filament::icon icon="heroicon-m-arrow-right" /></a>
                    </x-slot:footer>
                </x-document-control.panel>
            </div>
        </div>

        <section aria-label="Visão financeira">
            <div class="dc-section-title">
                <div><h2>Visão financeira</h2><p>Valores das viagens originadas dos grupos de notas, pela competência.</p></div>
                <span class="dc-badge dc-tone-neutral"><x-filament::icon icon="heroicon-o-shield-check" /> Sem duplicar CT-es compartilhados</span>
            </div>
            <div class="dc-finance-stats">
                <div class="dc-finance-stat"><span>Viagens no período</span><strong>{{ number_format($dashboard['financial']['trips'], 0, ',', '.') }}</strong><small>{{ $dashboard['financial']['documents'] }} documentos de frete</small></div>
                <div class="dc-finance-stat"><span>Frete bruto</span><strong>{{ $money($dashboard['financial']['total']) }}</strong><small>Documentos vinculados às viagens</small></div>
                <div class="dc-finance-stat"><span>ICMS</span><strong>{{ $money($dashboard['financial']['tax']) }}</strong><small>Imposto dos documentos</small></div>
                <div class="dc-finance-stat" data-highlight><span>Frete líquido</span><strong>{{ $money($dashboard['financial']['net']) }}</strong><small>Bruto menos ICMS</small></div>
            </div>
            <div class="dc-columns">
                <x-document-control.panel title="Valores das viagens por veículo" description="Consolidado de viagens e documentos" icon="heroicon-o-truck">
                    @if($dashboard['financial']['vehicles']->isNotEmpty())
                        <div class="dc-table-wrap">
                            <table class="dc-table">
                                <thead><tr><th scope="col">Veículo / operação</th><th scope="col" class="dc-money">Km pagos</th><th scope="col" class="dc-money">Bruto</th><th scope="col" class="dc-money">ICMS</th><th scope="col" class="dc-money">Líquido</th></tr></thead>
                                <tbody>
                                    @foreach($dashboard['financial']['vehicles'] as $row)
                                        <tr><td><strong>{{ $row['label'] }}</strong><small>{{ $row['trips'] }} viagens · {{ $row['documents'] }} docs.</small></td><td class="dc-money">{{ number_format($row['km'], 1, ',', '.') }}</td><td class="dc-money">{{ $money($row['total']) }}</td><td class="dc-money">{{ $money($row['tax']) }}</td><td class="dc-money dc-net">{{ $money($row['net']) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else <x-document-control.empty icon="heroicon-o-truck" title="Nenhuma viagem no período" description="Os valores aparecerão quando houver viagens e documentos vinculados." /> @endif
                </x-document-control.panel>

                <x-document-control.panel title="Valores por agrupamento" :description="$dashboard['financial']['group_count'].' agrupamentos · até 20 maiores valores líquidos'" icon="heroicon-o-squares-plus">
                    @if($dashboard['financial']['groups']->isNotEmpty())
                        <div class="dc-table-wrap">
                            <table class="dc-table">
                                <thead><tr><th scope="col">Agrupamento</th><th scope="col">Documentos</th><th scope="col" class="dc-money">Bruto</th><th scope="col" class="dc-money">Líquido</th></tr></thead>
                                <tbody>
                                    @foreach($dashboard['financial']['groups'] as $row)
                                        <tr><td><strong>{{ $row['label'] }}</strong><small>{{ $row['vehicles'] ?: 'Sem veículo' }} · {{ $row['trips'] }} viagens</small></td><td class="dc-document-numbers">{{ $row['numbers'] ?: 'Sem documento' }}</td><td class="dc-money">{{ $money($row['total']) }}</td><td class="dc-money dc-net">{{ $money($row['net']) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else <x-document-control.empty icon="heroicon-o-squares-plus" title="Nenhum agrupamento no período" /> @endif
                    <x-slot:footer>Agrupamento pelo documento de transporte. Cada CT-e é contado uma vez, sem rateio por viagem.</x-slot:footer>
                </x-document-control.panel>
            </div>
        </section>

        <details class="dc-methodology">
            <summary>Como os indicadores são calculados</summary>
            <p>Período aplicado: {{ \Carbon\CarbonImmutable::parse($this->appliedPeriod[0])->format('d/m/Y') }} a {{ \Carbon\CarbonImmutable::parse($this->appliedPeriod[1])->format('d/m/Y') }}. Contagens, pendências e registros recentes usam a data de entrada no sistema. Os valores usam a competência das viagens não ignoradas e incluem documentos vinculados mesmo quando recebidos depois. Solicitações e valores consideram somente o fluxo de notas recebidas.</p>
        </details>
    </div>
</x-filament-panels::page>
