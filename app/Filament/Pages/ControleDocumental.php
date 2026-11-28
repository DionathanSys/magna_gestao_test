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
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Malzariey\FilamentDaterangepickerFilter\Fields\DateRangePicker;
use UnitEnum;

class ControleDocumental extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-magnifying-glass';

    protected static string|UnitEnum|null $navigationGroup = 'Automacoes';

    protected static ?string $navigationLabel = 'Controle Documental';

    protected static ?string $title = 'Controle Documental e CT-e';

    protected static ?int $navigationSort = -1;

    protected string $view = 'filament.pages.controle-documental';

    public ?array $data = [];

    #[Locked]
    public array $appliedPeriod = [];

    public function mount(): void
    {
        $this->appliedPeriod = [now()->startOfMonth()->toDateString(), now()->toDateString()];
        $this->form->fill([
            'period' => now()->startOfMonth()->format('d/m/Y').' - '.now()->format('d/m/Y'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DateRangePicker::make('period')
                ->label('Período de acompanhamento')
                ->format('d/m/Y')
                ->autoApply()
                ->alwaysShowCalendar()
                ->firstDayOfWeek(1)
                ->disableClear()
                ->required(),
        ])->statePath('data');
    }

    public function refreshDashboard(): void
    {
        $state = $this->form->getState();

        try {
            [$start, $end] = explode(' - ', (string) $state['period'], 2) + [null, null];
            $from = CarbonImmutable::createFromFormat('!d/m/Y', $start);
            $until = CarbonImmutable::createFromFormat('!d/m/Y', $end);

            if ($from->format('d/m/Y') !== $start || $until->format('d/m/Y') !== $end || $until->lt($from)) {
                throw new \InvalidArgumentException;
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'data.period' => 'Selecione um intervalo válido, com a data final igual ou posterior à inicial.',
            ]);
        }

        $this->appliedPeriod = [$from->toDateString(), $until->toDateString()];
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
