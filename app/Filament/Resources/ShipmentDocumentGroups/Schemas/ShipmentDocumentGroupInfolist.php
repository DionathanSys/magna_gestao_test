<?php

namespace App\Filament\Resources\ShipmentDocumentGroups\Schemas;

use App\Filament\Resources\CteEmailRequests\CteEmailRequestResource;
use App\Filament\Resources\ReceivedFiscalDocuments\ReceivedFiscalDocumentResource;
use App\Filament\Resources\Viagems\ViagemResource;
use App\Models\CteEmailRequest;
use App\Models\DocumentoFrete;
use App\Models\ShipmentDocumentGroup;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ShipmentDocumentGroupInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Grupo')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('pending_summary')->label('O que falta'),
                        TextEntry::make('sale_number')->label('Nota Venda')->placeholder('-'),
                        TextEntry::make('remittance_number')->label('Nota Remessa')->placeholder('-'),
                        TextEntry::make('placa_documento')->label('Placa do documento')->placeholder('-'),
                        TextEntry::make('integrado.nome')->label('Integrado')->placeholder('-'),
                        TextEntry::make('viagem.numero_viagem')->label('Viagem')->placeholder('-')
                            ->url(fn (ShipmentDocumentGroup $record): ?string => $record->viagem_id ? ViagemResource::getUrl('view', ['record' => $record->viagem_id]) : null),
                        TextEntry::make('viagem.veiculo.placa')->label('Veículo')->placeholder('-'),
                        TextEntry::make('viagem.documento_transporte')->label('Agrupamento / documento de transporte')->placeholder('-'),
                        TextEntry::make('matched_at')->label('Pareado em')->dateTime('d/m/Y H:i:s')->placeholder('-'),
                    ]),
                Section::make('Documentos')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('saleDocument.numero_nota')->label('Numero Nota Venda')->placeholder('-')
                            ->url(fn (ShipmentDocumentGroup $record): ?string => $record->sale_document_id ? ReceivedFiscalDocumentResource::getUrl('view', ['record' => $record->sale_document_id]) : null),
                        TextEntry::make('saleDocument.chave_nfe')->label('Chave Venda')->placeholder('-'),
                        TextEntry::make('remittanceDocument.numero_nota')->label('Numero Nota Remessa')->placeholder('-')
                            ->url(fn (ShipmentDocumentGroup $record): ?string => $record->remittance_document_id ? ReceivedFiscalDocumentResource::getUrl('view', ['record' => $record->remittance_document_id]) : null),
                        TextEntry::make('remittanceDocument.chave_nfe')->label('Chave Remessa')->placeholder('-'),
                    ]),
                Section::make('Solicitação automática de CT-e')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('payload.automatic_cte.reason')->label('Motivo de impedimento / análise')->placeholder('Nenhum impedimento registrado'),
                        TextEntry::make('payload.automatic_cte.checked_at')->label('Última tentativa')->dateTime('d/m/Y H:i:s')->placeholder('-'),
                        RepeatableEntry::make('linkedRequests')->label('Solicitações relacionadas')->columnSpanFull()
                            ->state(fn (ShipmentDocumentGroup $record) => self::requests($record)->latest('id')->get())
                            ->columns(2)
                            ->schema([
                                TextEntry::make('id')->label('Solicitação')
                                    ->url(fn (CteEmailRequest $record): string => CteEmailRequestResource::getUrl('view', ['record' => $record])),
                                TextEntry::make('status')->label('Status')->badge(),
                                TextEntry::make('error_message')->label('Erro')->placeholder('-'),
                                TextEntry::make('sent_at')->label('Enviada em')->dateTime('d/m/Y H:i:s')->placeholder('-'),
                            ]),
                    ]),
                Section::make('Documentos de frete vinculados')
                    ->schema([
                        RepeatableEntry::make('linkedFreights')->label('Documentos da viagem / agrupamento')
                            ->state(fn (ShipmentDocumentGroup $record) => DocumentoFrete::query()
                                ->where(function ($query) use ($record): void {
                                    $query->whereIn('cte_email_request_id', self::requests($record)->select('id'));

                                    if ($record->viagem_id) {
                                        $query->orWhere('viagem_id', $record->viagem_id);
                                    }

                                    if ($record->viagem?->documento_transporte) {
                                        $query->orWhere('documento_transporte', $record->viagem->documento_transporte);
                                    }
                                })->get())
                            ->columns(3)
                            ->schema([
                                TextEntry::make('numero_documento')->label('Número'),
                                TextEntry::make('tipo_documento')->label('Tipo'),
                                TextEntry::make('valor_liquido')->label('Valor líquido')->money('BRL'),
                            ]),
                    ]),
            ]);
    }

    private static function requests(ShipmentDocumentGroup $record): Builder
    {
        return CteEmailRequest::query()->where(function ($query) use ($record): void {
            $query->where('shipment_document_group_id', $record->id);

            if ($record->viagem_id) {
                $query->orWhere('viagem_id', $record->viagem_id);
            }

            if ($record->viagem?->documento_transporte) {
                $query->orWhere('documento_transporte', $record->viagem->documento_transporte);
            }
        });
    }
}
