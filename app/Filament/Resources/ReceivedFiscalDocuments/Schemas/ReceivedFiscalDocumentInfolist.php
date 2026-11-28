<?php

namespace App\Filament\Resources\ReceivedFiscalDocuments\Schemas;

use App\Filament\Resources\IncomingEmails\IncomingEmailResource;
use App\Filament\Resources\ShipmentDocumentGroups\ShipmentDocumentGroupResource;
use App\Filament\Resources\Viagems\ViagemResource;
use App\Models\ReceivedFiscalDocument;
use App\Models\ShipmentDocumentGroup;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ReceivedFiscalDocumentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Documento')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('tipo_documento')->label('Tipo')->badge(),
                        TextEntry::make('numero_nota')->label('Numero Nota'),
                        TextEntry::make('chave_nfe')->label('Chave')->columnSpanFull(),
                        TextEntry::make('emitente_nome')->label('Emitente')->placeholder('-'),
                        TextEntry::make('emitente_documento')->label('Doc. Emissor')->placeholder('-'),
                        TextEntry::make('destinatario_nome')->label('Destinatario')->placeholder('-'),
                        TextEntry::make('destinatario_documento')->label('Doc. Destinatario')->placeholder('-'),
                        TextEntry::make('transportador_documento')->label('Doc. Transportador')->placeholder('-'),
                        TextEntry::make('placa_transportador')->label('Placa')->placeholder('-'),
                        TextEntry::make('referenced_nfe_key')->label('Chave Referenciada')->placeholder('-'),
                        TextEntry::make('referenced_sale_number')->label('Numero Venda Referenciado')->placeholder('-'),
                        TextEntry::make('integrado.nome')->label('Integrado')->placeholder('-'),
                        TextEntry::make('pending_summary')->label('O que falta')->columnSpanFull(),
                        TextEntry::make('incomingEmail.subject')->label('E-mail de origem')->placeholder('-')
                            ->url(fn (ReceivedFiscalDocument $record): ?string => $record->incoming_email_id ? IncomingEmailResource::getUrl('view', ['record' => $record->incoming_email_id]) : null),
                    ]),
                Section::make('Grupos de notas e viagens de origem')
                    ->schema([
                        RepeatableEntry::make('linkedGroups')->label('Vínculos')
                            ->state(fn (ReceivedFiscalDocument $record) => $record->saleGroups()->with('viagem.veiculo')->get()
                                ->merge($record->remittanceGroups()->with('viagem.veiculo')->get())->unique('id'))
                            ->columns(2)
                            ->schema([
                                TextEntry::make('id')->label('Grupo de notas')
                                    ->url(fn (ShipmentDocumentGroup $record): string => ShipmentDocumentGroupResource::getUrl('view', ['record' => $record])),
                                TextEntry::make('status')->label('Status')->badge(),
                                TextEntry::make('viagem.numero_viagem')->label('Viagem')->placeholder('Ainda não criada')
                                    ->url(fn (ShipmentDocumentGroup $record): ?string => $record->viagem_id ? ViagemResource::getUrl('view', ['record' => $record->viagem_id]) : null),
                                TextEntry::make('viagem.veiculo.placa')->label('Veículo')->placeholder('-'),
                                TextEntry::make('viagem.documento_transporte')->label('Agrupamento / documento de transporte')->placeholder('-'),
                            ]),
                    ]),
            ]);
    }
}
