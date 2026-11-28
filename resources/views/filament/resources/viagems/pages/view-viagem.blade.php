<x-filament-panels::page>
    @php
        $overview = $this->overview;
        $trip = $this->getRecord();
        $money = fn ($value) => 'R$ '.number_format((float) $value, 2, ',', '.');
        $date = fn ($value, $format = 'd/m/Y H:i') => $value ? \Carbon\Carbon::parse($value)->format($format) : '—';
        $url = fn ($resource, $record) => $resource::hasPage('view')
            ? $resource::getUrl('view', ['record' => $record])
            : $resource::getUrl('index', ['tableSearch' => (string) $record->numero_documento]);
        $sections = ['documents' => 'Documentos de frete', 'groups' => 'Grupos de notas', 'requests' => 'Solicitações', 'notes' => 'Notas fiscais', 'attachments' => 'Anexos'];
    @endphp

    <div class="dc-dashboard trip-overview">
        <section class="dc-toolbar">
            <div>
                <span class="dc-eyebrow"><x-filament::icon icon="heroicon-o-truck" /> Visão completa da viagem</span>
                <h2>Viagem {{ $trip->numero_viagem ?: '#'.$trip->id }}</h2>
                <p>{{ $trip->veiculo?->placa ?? 'Sem veículo' }} · {{ $trip->cliente ?: 'Sem cliente' }} · {{ $trip->unidade_negocio ?: 'Sem unidade' }}</p>
                <div class="dc-stat-footer">
                    <span class="dc-badge {{ $trip->conferido ? 'dc-tone-success' : 'dc-tone-warning' }}">{{ $trip->conferido ? 'Conferida' : 'Aguardando conferência' }}</span>
                    @if($trip->ignorar)<span class="dc-badge dc-tone-neutral">Ignorada</span>@endif
                    @if($trip->possui_pendencia)<span class="dc-badge dc-tone-warning">Com pendências</span>@endif
                </div>
            </div>
            <a href="{{ \App\Filament\Resources\Viagems\ViagemResource::getUrl('index') }}" class="dc-text-link"><x-filament::icon icon="heroicon-m-arrow-left" /> Todas as viagens</a>
        </section>

        <nav class="trip-navigation" aria-label="Seções da viagem">
            @foreach($sections as $key => $label)
                <a href="#trip-{{ $key }}" class="dc-note-link">{{ $label }} <span>{{ $overview[$key]->count() }}</span></a>
            @endforeach
        </nav>

        <div class="dc-finance-stats">
            <div class="dc-finance-stat"><span>Frete bruto</span><strong>{{ $money($overview['documents']->sum('valor_total')) }}</strong><small>{{ $overview['documents']->count() }} documentos relacionados</small></div>
            <div class="dc-finance-stat"><span>ICMS</span><strong>{{ $money($overview['documents']->sum('valor_icms')) }}</strong><small>Imposto dos documentos</small></div>
            <div class="dc-finance-stat" data-highlight><span>Frete líquido</span><strong>{{ $money($overview['documents']->sum('valor_liquido')) }}</strong><small>Bruto menos ICMS</small></div>
            <div class="dc-finance-stat"><span>Quilometragem paga</span><strong>{{ number_format((float) $trip->km_pago, 2, ',', '.') }} km</strong><small>{{ number_format((float) $trip->km_rodado, 2, ',', '.') }} km rodados · {{ number_format((float) $trip->km_dispersao, 2, ',', '.') }} km de dispersão</small></div>
        </div>

        <div class="dc-columns">
            <x-document-control.panel title="Dados da viagem" description="Referências e acompanhamento operacional" icon="heroicon-o-identification">
                <dl class="trip-details">
                    @foreach([
                        'Documento de transporte' => $trip->documento_transporte,
                        'Número interno' => $trip->numero_interno,
                        'Competência' => $date($trip->data_competencia, 'd/m/Y'),
                        'Início' => $date($trip->data_inicio),
                        'Fim' => $date($trip->data_fim),
                        'Motoristas' => collect([$trip->motorista1, $trip->motorista2])->filter()->implode(' / '),
                        'Criada por' => $trip->creator?->name,
                        'Conferida por' => $trip->checker?->name,
                    ] as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>
                    @endforeach
                </dl>
                @if($trip->possui_pendencia)<div class="trip-notice dc-inline-message" data-tone="warning">{{ $trip->pendencias_resumo }}</div>@endif
            </x-document-control.panel>
            <x-document-control.panel title="Cargas e destinos" :description="$trip->cargas->count().' cargas vinculadas'" icon="heroicon-o-map-pin">
                <div class="dc-list">
                    @forelse($trip->cargas as $load)
                        <article class="dc-item">
                            <h3 class="dc-item-title">{{ $load->integrado?->nome ?? 'Sem integrado' }}</h3>
                            <div class="dc-meta"><span>{{ $load->integrado?->municipio ?: 'Município não informado' }}</span><span>Carga #{{ $load->id }}</span></div>
                        </article>
                    @empty <x-document-control.empty title="Nenhuma carga vinculada" /> @endforelse
                </div>
            </x-document-control.panel>
        </div>

        <section id="trip-documents">
            <x-document-control.panel title="Documentos de frete" description="Vínculos diretos, por solicitação e pelo documento de transporte" icon="heroicon-o-document-check">
                @if($overview['documents']->isNotEmpty())
                    <div class="dc-table-wrap"><table class="dc-table">
                        <thead><tr><th>Documento</th><th>Destino / emissão</th><th>Vínculo</th><th class="dc-money">Bruto</th><th class="dc-money">ICMS</th><th class="dc-money">Líquido</th></tr></thead>
                        <tbody>
                            @foreach($overview['documents'] as $document)
                                <tr>
                                    <td><a class="dc-text-link" href="{{ $url(\App\Filament\Resources\DocumentoFretes\DocumentoFreteResource::class, $document) }}">{{ $document->tipo_documento?->value }} nº {{ $document->numero_documento }}</a><small>{{ $document->documento_transporte ?: 'Sem doc. transporte' }}</small></td>
                                    <td>{{ $document->parceiro_destino ?: '—' }}<small>{{ $date($document->data_emissao, 'd/m/Y') }}</small></td>
                                    <td>{{ $document->viagem_id === $trip->id ? 'Direto' : 'Agrupado / relacionado' }}@if($document->cte_email_request_id)<small><a href="{{ $url(\App\Filament\Resources\CteEmailRequests\CteEmailRequestResource::class, $document->cte_email_request_id) }}">Solicitação #{{ $document->cte_email_request_id }}</a></small>@endif</td>
                                    <td class="dc-money">{{ $money($document->valor_total) }}</td><td class="dc-money">{{ $money($document->valor_icms) }}</td><td class="dc-money dc-net">{{ $money($document->valor_liquido) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @else <x-document-control.empty icon="heroicon-o-document-check" title="Nenhum documento de frete" description="Os documentos aparecerão aqui quando forem vinculados ou recebidos na emissão." /> @endif
                <x-slot:footer>Documentos compartilhados são exibidos uma única vez, com seu valor integral, sem rateio entre viagens.</x-slot:footer>
            </x-document-control.panel>
        </section>

        <div class="dc-columns">
            <section id="trip-groups">
                <x-document-control.panel title="Grupos de notas" description="Pares de venda e remessa relacionados à operação" icon="heroicon-o-link">
                    <div class="dc-list">
                        @forelse($overview['groups'] as $group)
                            <article class="dc-item">
                                <div class="dc-item-top"><a class="dc-item-title" href="{{ $url(\App\Filament\Resources\ShipmentDocumentGroups\ShipmentDocumentGroupResource::class, $group) }}">Grupo #{{ $group->id }}</a><x-document-control.status :status="$group->status" :label="$this->statusLabel($group->status)" /></div>
                                <div class="dc-note-pair">
                                    @foreach(['saleDocument' => 'Venda', 'remittanceDocument' => 'Remessa'] as $relation => $label)
                                        @if($group->$relation)<a class="dc-note-link" href="{{ $url(\App\Filament\Resources\ReceivedFiscalDocuments\ReceivedFiscalDocumentResource::class, $group->$relation) }}"><span>{{ $label }}</span> {{ $group->$relation->numero_nota }}</a>@else <span class="dc-note-link">{{ $label }} pendente</span>@endif
                                    @endforeach
                                </div>
                                <p class="dc-inline-message">{{ $group->integrado?->nome ?: 'Sem integrado' }} · {{ $group->pending_summary }}</p>
                                @if(data_get($group->payload, 'automatic_cte.reason'))<p class="dc-inline-message" data-tone="warning">{{ data_get($group->payload, 'automatic_cte.reason') }}</p>@endif
                                <div class="dc-related-requests">
                                    @foreach($overview['requests']->where('shipment_document_group_id', $group->id) as $request)
                                        <a href="{{ $url(\App\Filament\Resources\CteEmailRequests\CteEmailRequestResource::class, $request) }}">Solicitação #{{ $request->id }}</a>
                                    @endforeach
                                </div>
                            </article>
                        @empty <x-document-control.empty title="Nenhum grupo de notas" /> @endforelse
                    </div>
                </x-document-control.panel>
            </section>
            <section id="trip-requests">
                <x-document-control.panel title="Solicitações de CT-e" description="Histórico de envio, retorno e emissão" icon="heroicon-o-paper-airplane">
                    <div class="dc-list">
                        @forelse($overview['requests'] as $request)
                            <article class="dc-item">
                                <div class="dc-item-top"><a class="dc-item-title" href="{{ $url(\App\Filament\Resources\CteEmailRequests\CteEmailRequestResource::class, $request) }}">Solicitação #{{ $request->id }}</a><x-document-control.status :status="$request->status" :label="$this->statusLabel($request->status)" /></div>
                                <div class="dc-meta"><span>Solicitada: {{ $date($request->requested_at) }}</span><span>Envio: {{ $date($request->sent_at) }}</span><span>Retorno: {{ $date($request->last_response_at) }}</span><span>Conclusão: {{ $date($request->completed_at) }}</span></div>
                                @foreach($request->documentosFrete as $document)<div class="dc-document-line"><x-filament::icon icon="heroicon-o-check-badge" /><a href="{{ $url(\App\Filament\Resources\DocumentoFretes\DocumentoFreteResource::class, $document) }}">{{ $document->tipo_documento?->value }} nº {{ $document->numero_documento }}</a><strong>{{ $money($document->valor_liquido) }}</strong></div>@endforeach
                                @if($request->error_message)<p class="dc-inline-message" data-tone="danger">{{ $request->error_message }}</p>@endif
                                @foreach($request->messages as $message)
                                    @if($message->incomingEmail)<div class="dc-related-requests"><a href="{{ $url(\App\Filament\Resources\IncomingEmails\IncomingEmailResource::class, $message->incomingEmail) }}"><x-filament::icon icon="heroicon-o-envelope" /> {{ $message->incomingEmail->subject ?: 'E-mail #'.$message->incoming_email_id }}</a></div>@endif
                                @endforeach
                            </article>
                        @empty <x-document-control.empty title="Nenhuma solicitação de CT-e" /> @endforelse
                    </div>
                </x-document-control.panel>
            </section>
        </div>

        <div class="dc-columns">
            <section id="trip-notes">
                <x-document-control.panel title="Notas fiscais" description="Documentos fiscais de origem dos grupos" icon="heroicon-o-document-duplicate">
                    <div class="dc-list">
                        @forelse($overview['notes'] as $note)
                            <article class="dc-item">
                                <div class="dc-item-top"><a class="dc-item-title" href="{{ $url(\App\Filament\Resources\ReceivedFiscalDocuments\ReceivedFiscalDocumentResource::class, $note) }}">Nota {{ $note->numero_nota }} · {{ match($note->tipo_documento) { 'sale' => 'Venda', 'remittance' => 'Remessa', default => 'Não classificada' } }}</a><x-document-control.status :status="$note->status" :label="$this->statusLabel($note->status)" /></div>
                                <p class="dc-inline-message">{{ $note->destinatario_nome ?: 'Destinatário não informado' }}</p>
                                <div class="dc-meta"><span>Emissão: {{ $date($note->emitido_em) }}</span></div>
                                <p class="trip-key">{{ $note->chave_nfe }}</p>
                                <div class="dc-related-requests">@foreach(['xmlAttachment' => 'XML', 'pdfAttachment' => 'PDF'] as $relation => $label)@if($note->$relation)<a href="{{ route('attachments.view', $note->$relation->id) }}" target="_blank" rel="noopener">Abrir {{ $label }} <x-filament::icon icon="heroicon-m-arrow-up-right" /></a>@endif @endforeach</div>
                            </article>
                        @empty <x-document-control.empty title="Nenhuma nota fiscal vinculada" /> @endforelse
                    </div>
                </x-document-control.panel>
            </section>
            <section id="trip-attachments">
                <x-document-control.panel title="Anexos" description="Arquivos da viagem, das notas e dos retornos por e-mail" icon="heroicon-o-paper-clip">
                    <div class="dc-list">
                        @forelse($overview['attachments'] as $attachment)
                            <article class="dc-item dc-activity">
                                <span class="dc-heading-icon"><x-filament::icon icon="heroicon-o-document" /></span>
                                <div class="dc-activity-content">
                                    <a class="dc-item-title" href="{{ route('attachments.view', $attachment->id) }}" target="_blank" rel="noopener">{{ $attachment->original_filename ?: 'Arquivo #'.$attachment->id }} <x-filament::icon icon="heroicon-m-arrow-up-right" /></a>
                                    <div class="dc-meta"><span>{{ strtoupper($attachment->kind ?? 'arquivo') }}</span><span>{{ number_format((float) $attachment->size_bytes / 1024, 1, ',', '.') }} KB</span><span>{{ $date($attachment->created_at) }}</span></div>
                                </div>
                            </article>
                        @empty <x-document-control.empty icon="heroicon-o-paper-clip" title="Nenhum anexo disponível" /> @endforelse
                    </div>
                </x-document-control.panel>
            </section>
        </div>

        <x-document-control.panel title="Comentários" description="Observações registradas na viagem" icon="heroicon-o-chat-bubble-left-right">
            <div class="dc-list">
                @forelse($trip->comentarios->sortByDesc('created_at') as $comment)
                    <article class="dc-item"><div class="dc-item-top"><span class="dc-item-title">{{ $comment->creator?->name ?? 'Usuário não informado' }}</span><span class="dc-timestamp">{{ $date($comment->created_at) }}</span></div><p class="trip-comment">{{ trim(strip_tags($comment->conteudo ?? '')) }}</p></article>
                @empty <x-document-control.empty title="Nenhum comentário registrado" /> @endforelse
            </div>
        </x-document-control.panel>
    </div>
</x-filament-panels::page>
