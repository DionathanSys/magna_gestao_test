<?php

namespace App\Services\MailInbound;

use App\Models\CteEmailRequest;
use App\Models\DocumentoFrete;
use App\Models\IncomingEmail;
use App\Models\ReceivedFiscalDocument;
use App\Models\ShipmentDocumentGroup;
use App\Models\Viagem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DocumentControlDashboardService
{
    public function data(CarbonInterface $from, CarbonInterface $until): array
    {
        $emails = IncomingEmail::query()->whereBetween('created_at', [$from, $until]);
        $notes = ReceivedFiscalDocument::query()->whereBetween('created_at', [$from, $until]);
        $groups = ShipmentDocumentGroup::query()->whereBetween('created_at', [$from, $until]);
        $requests = $this->requests()->whereBetween('created_at', [$from, $until]);

        $recentGroups = (clone $groups)->with([
            'saleDocument', 'remittanceDocument', 'viagem.veiculo', 'integrado',
        ])->latest('created_at')->latest('id')->limit(5)->get();

        $recentRequests = $this->requests()
            ->where(function (Builder $query) use ($recentGroups): void {
                $query->whereIn('shipment_document_group_id', $recentGroups->modelKeys())
                    ->orWhereIn('viagem_id', $recentGroups->pluck('viagem_id')->filter())
                    ->orWhereIn('documento_transporte', $recentGroups->pluck('viagem.documento_transporte')->filter());
            })
            ->with('documentosFrete')->latest('id')->get();

        $recentDocuments = $this->documentsForTrips(
            $recentGroups->pluck('viagem_id')->filter()->all(),
            $recentGroups->pluck('viagem.documento_transporte')->filter(),
        )->get();

        foreach ($recentGroups as $group) {
            $group->setRelation('dashboardRequests', $recentRequests->filter(fn ($request): bool => $request->shipment_document_group_id === $group->id
                || ($group->viagem_id && $request->viagem_id === $group->viagem_id)
                || ($group->viagem?->documento_transporte && $request->documento_transporte === $group->viagem->documento_transporte)
            )->values());
            $group->setRelation('dashboardDocuments', $recentDocuments->filter(fn ($document): bool => ($group->viagem_id && $document->viagem_id === $group->viagem_id)
                || ($group->viagem?->documento_transporte && $document->documento_transporte === $group->viagem->documento_transporte)
                || $group->dashboardRequests->contains('id', $document->cte_email_request_id)
            )->values());
        }

        $pendingQueries = [
            'unpaired_notes' => (clone $notes)->where('status', '!=', 'cancelled')
                ->doesntHave('saleGroups')->doesntHave('remittanceGroups'),
            'groups_without_trip' => (clone $groups)->where('status', '!=', 'cancelled')->whereDoesntHave('viagem'),
            'trips_without_request' => $this->trips()->whereIn('id', (clone $groups)->select('viagem_id'))
                ->where('ignorar', false)
                ->whereNotIn('id', $this->requests()->where('status', '!=', 'cancelled')->whereNotNull('viagem_id')->select('viagem_id'))
                ->where(function (Builder $query): void {
                    $query->whereNull('documento_transporte')->orWhereNotIn('documento_transporte',
                        $this->requests()->where('status', '!=', 'cancelled')->whereNotNull('documento_transporte')->select('documento_transporte'));
                }),
            'awaiting_return' => (clone $requests)->whereIn('status', ['sent', 'response_received', 'processing']),
            'completed_without_document' => (clone $requests)->where('status', 'completed')->doesntHave('documentosFrete'),
            'failed_requests' => (clone $requests)->where('status', 'failed'),
        ];

        return [
            'statuses' => [
                'emails' => $this->counts($emails),
                'notes' => $this->counts($notes),
                'groups' => $this->counts($groups),
                'requests' => $this->counts($requests),
            ],
            'pending' => array_map(fn (Builder $query): int => (clone $query)->count(), $pendingQueries),
            'pendingRecords' => array_map(fn (Builder $query) => (clone $query)->oldest('created_at')->oldest('id')->limit(5)->get(), $pendingQueries),
            'recentEmails' => (clone $emails)->latest('created_at')->latest('id')->limit(5)->get(),
            'recentNotes' => (clone $notes)->with(['saleGroups', 'remittanceGroups'])->latest('created_at')->latest('id')->limit(5)->get(),
            'recentGroups' => $recentGroups,
            'recentRequests' => (clone $requests)->with(['viagem.veiculo', 'documentosFrete'])->latest('created_at')->latest('id')->limit(5)->get(),
            'financial' => $this->financial($from, $until),
        ];
    }

    private function counts(Builder $query): array
    {
        return (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')
            ->pluck('total', 'status')->map(fn ($total): int => (int) $total)->all();
    }

    private function trips(): Builder
    {
        return Viagem::query()->whereIn('id', ShipmentDocumentGroup::query()->whereNotNull('viagem_id')->select('viagem_id'));
    }

    private function requests(): Builder
    {
        return CteEmailRequest::query()->where(function (Builder $query): void {
            $query->whereHas('shipmentDocumentGroup')
                ->orWhereIn('viagem_id', $this->trips()->select('id'))
                ->orWhereIn('documento_transporte', $this->trips()->whereNotNull('documento_transporte')->where('documento_transporte', '!=', '')->select('documento_transporte'));
        });
    }

    private function financial(CarbonInterface $from, CarbonInterface $until): array
    {
        $trips = $this->trips()->whereBetween('data_competencia', [$from, $until])
            ->where('ignorar', false)->with('veiculo')->get();
        $ids = $trips->modelKeys();
        $transportNumbers = $trips->pluck('documento_transporte')->filter()->unique();

        // Fetch each fiscal document once, including documents shared by transport number.
        $documents = $this->documentsForTrips($ids, $transportNumbers)->with(['veiculo', 'cteEmailRequest.shipmentDocumentGroup'])->get();

        $vehicles = $trips->pluck('veiculo_id')->merge($documents->pluck('veiculo_id'))->unique()->map(function ($id) use ($trips, $documents): array {
            $vehicleTrips = $trips->where('veiculo_id', $id);
            $vehicleDocuments = $documents->where('veiculo_id', $id);

            return [
                'label' => $vehicleTrips->first()?->veiculo?->placa ?? $vehicleDocuments->first()?->veiculo?->placa ?? 'Sem veículo',
                'trips' => $vehicleTrips->count(),
                'km' => (float) $vehicleTrips->sum('km_pago'),
                ...$this->amounts($vehicleDocuments),
            ];
        })->sortBy('label')->values();

        $byTrip = $trips->keyBy('id');
        $groupDocuments = $documents->groupBy(function ($document) use ($byTrip): string {
            $trip = $byTrip->get($document->viagem_id)
                ?? $byTrip->get($document->cteEmailRequest?->viagem_id)
                ?? $byTrip->get($document->cteEmailRequest?->shipmentDocumentGroup?->viagem_id);

            return $trip ? $this->tripGroupKey($trip) : 'documento:'.$document->documento_transporte;
        });
        $groupTrips = $trips->groupBy(fn ($trip): string => $this->tripGroupKey($trip));
        $groupKeys = $groupTrips->keys()->merge($groupDocuments->keys())->unique();
        $groupRows = $groupKeys->map(function ($key) use ($groupTrips, $groupDocuments): array {
            $items = $groupTrips->get($key, collect());
            $freights = $groupDocuments->get($key, collect());

            return [
                'label' => $items->first()?->documento_transporte ?: ($freights->first()?->documento_transporte ?: 'Sem documento de transporte'),
                'vehicles' => $items->pluck('veiculo.placa')->merge($freights->pluck('veiculo.placa'))->filter()->unique()->implode(', '),
                'trips' => $items->count(),
                'numbers' => $freights->pluck('numero_documento')->implode(', '),
                ...$this->amounts($freights),
            ];
        })->sortByDesc('net')->values();

        return [
            'trips' => $trips->count(),
            ...$this->amounts($documents),
            'vehicles' => $vehicles,
            'groups' => $groupRows->take(20),
            'group_count' => $groupRows->count(),
        ];
    }

    private function tripGroupKey(Viagem $trip): string
    {
        return $trip->documento_transporte ? 'documento:'.$trip->documento_transporte : 'viagem:'.$trip->id;
    }

    private function documentsForTrips(array $ids, Collection $transportNumbers): Builder
    {
        return DocumentoFrete::query()->where(function (Builder $query) use ($ids, $transportNumbers): void {
            $query->whereIn('viagem_id', $ids)->orWhereIn('documento_transporte', $transportNumbers)
                ->orWhereHas('cteEmailRequest', fn (Builder $request) => $request->whereIn('viagem_id', $ids)
                    ->orWhereIn('documento_transporte', $transportNumbers)
                    ->orWhereHas('shipmentDocumentGroup', fn (Builder $group) => $group->whereIn('viagem_id', $ids)));
        });
    }

    private function amounts(Collection $documents): array
    {
        return [
            'documents' => $documents->count(),
            'total' => (float) $documents->sum('valor_total'),
            'tax' => (float) $documents->sum('valor_icms'),
            'net' => (float) $documents->sum('valor_liquido'),
        ];
    }
}
