<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CteEmailRequests\CteEmailRequestResource;
use App\Filament\Resources\IncomingEmails\IncomingEmailResource;
use App\Filament\Resources\ReceivedFiscalDocuments\ReceivedFiscalDocumentResource;
use App\Filament\Resources\ShipmentDocumentGroups\ShipmentDocumentGroupResource;
use App\Filament\Resources\Viagems\ViagemResource;
use App\Services\MailInbound\DocumentControlDashboardService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use UnitEnum;

class ControleDocumental extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-magnifying-glass';

    protected static string|UnitEnum|null $navigationGroup = 'Automacoes';

    protected static ?string $navigationLabel = 'Controle Documental';

    protected static ?string $title = 'Controle Documental e CT-e';

    protected static ?int $navigationSort = -1;

    protected string $view = 'filament.pages.controle-documental';

    public string $startDate;

    public string $endDate;

    #[Locked]
    public array $appliedPeriod = [];

    public function mount(): void
    {
        $this->startDate = now()->startOfMonth()->toDateString();
        $this->endDate = now()->toDateString();
        $this->appliedPeriod = [$this->startDate, $this->endDate];
    }

    public function refreshDashboard(): void
    {
        $this->validate([
            'startDate' => ['required', 'date_format:Y-m-d'],
            'endDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:startDate'],
        ]);

        $this->appliedPeriod = [$this->startDate, $this->endDate];
        unset($this->dashboard);
    }

    #[Computed]
    public function dashboard(): array
    {
        return app(DocumentControlDashboardService::class)->data(
            CarbonImmutable::parse($this->appliedPeriod[0])->startOfDay(),
            CarbonImmutable::parse($this->appliedPeriod[1])->endOfDay(),
        );
    }

    public function resourceUrl(string $entity, ?int $id = null): string
    {
        $resource = match ($entity) {
            'emails' => IncomingEmailResource::class,
            'notes' => ReceivedFiscalDocumentResource::class,
            'groups' => ShipmentDocumentGroupResource::class,
            'requests' => CteEmailRequestResource::class,
            'trips' => ViagemResource::class,
        };

        return $resource::getUrl($id ? 'view' : 'index', $id ? ['record' => $id] : []);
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
}
