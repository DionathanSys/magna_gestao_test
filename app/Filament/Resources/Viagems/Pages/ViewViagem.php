<?php

namespace App\Filament\Resources\Viagems\Pages;

use App\Filament\Resources\Viagems\ViagemResource;
use App\Services\Viagem\ViagemOverviewService;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Livewire\Attributes\Computed;

class ViewViagem extends ViewRecord
{
    protected static string $resource = ViagemResource::class;

    protected string $view = 'filament.resources.viagems.pages.view-viagem';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->authorizeAccess();
    }

    #[Computed]
    public function overview(): array
    {
        return app(ViagemOverviewService::class)->data($this->getRecord());
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            'stored' => 'Recebido',
            'parsed' => 'Interpretado',
            'processed' => 'Processado',
            'ignored' => 'Ignorado',
            'matched' => 'Pareado',
            'pending_data' => 'Dados pendentes',
            'trip_created' => 'Viagem criada',
            'pending_send' => 'Aguardando envio',
            'sending' => 'Enviando',
            'sent' => 'Enviado',
            'response_received' => 'Resposta recebida',
            'processing' => 'Processando',
            'completed' => 'Concluído',
            'failed' => 'Falha',
            'cancelled' => 'Cancelado',
            default => $status,
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
