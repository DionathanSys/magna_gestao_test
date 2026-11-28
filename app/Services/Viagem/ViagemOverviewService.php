<?php

namespace App\Services\Viagem;

use App\Models\CteEmailRequest;
use App\Models\DocumentoFrete;
use App\Models\ShipmentDocumentGroup;
use App\Models\Viagem;
use Illuminate\Database\Eloquent\Builder;

class ViagemOverviewService
{
    public function data(Viagem $viagem): array
    {
        $viagem->loadMissing(['veiculo', 'cargas.integrado', 'attachments.incomingEmailAttachment', 'attachments.receivedFiscalDocument.xmlAttachment', 'attachments.receivedFiscalDocument.pdfAttachment', 'comentarios.creator', 'creator', 'checker']);

        $requests = CteEmailRequest::query()
            ->where(function (Builder $query) use ($viagem): void {
                $query->where('viagem_id', $viagem->id)
                    ->orWhereHas('shipmentDocumentGroup', fn (Builder $group) => $group->where('viagem_id', $viagem->id));

                if (filled($viagem->documento_transporte)) {
                    $query->orWhere('documento_transporte', $viagem->documento_transporte);
                }
            })
            ->with(['messages.incomingEmail.attachments', 'documentosFrete'])
            ->latest('id')->get();

        $groups = ShipmentDocumentGroup::query()
            ->where(function (Builder $query) use ($viagem, $requests): void {
                $query->where('viagem_id', $viagem->id)
                    ->orWhereIn('id', $requests->pluck('shipment_document_group_id')->filter());
            })
            ->with(['integrado', 'saleDocument.xmlAttachment', 'saleDocument.pdfAttachment', 'remittanceDocument.xmlAttachment', 'remittanceDocument.pdfAttachment'])
            ->latest('id')->get();

        $documents = DocumentoFrete::query()
            ->where(function (Builder $query) use ($viagem, $requests): void {
                $query->where('viagem_id', $viagem->id)
                    ->orWhereIn('cte_email_request_id', $requests->modelKeys());

                if (filled($viagem->documento_transporte)) {
                    $query->orWhere('documento_transporte', $viagem->documento_transporte);
                }
            })->latest('id')->get();

        $notes = $groups->flatMap(fn ($group) => [$group->saleDocument, $group->remittanceDocument])
            ->concat($viagem->attachments->pluck('receivedFiscalDocument'))
            ->filter()->unique('id')->values();

        $attachments = $viagem->attachments->pluck('incomingEmailAttachment')
            ->concat($notes->flatMap(fn ($note) => [$note->xmlAttachment, $note->pdfAttachment]))
            ->concat($requests->flatMap(fn ($request) => $request->messages->flatMap(fn ($message) => $message->incomingEmail?->attachments ?? [])))
            ->filter()->unique('id')->values();

        return compact('requests', 'groups', 'documents', 'notes', 'attachments');
    }
}
