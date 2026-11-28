<?php

namespace App\Services\MailInbound;

use App\Events\MailInbound\ShipmentDocumentsMatched;
use App\Models\ReceivedFiscalDocument;
use App\Models\ShipmentDocumentGroup;
use Illuminate\Support\Facades\DB;

class ShipmentDocumentMatcher
{
    public function match(ReceivedFiscalDocument $document): ?ShipmentDocumentGroup
    {
        return DB::transaction(function () use ($document) {
            if ($document->status === 'cancelled') {
                return null;
            }

            if ($document->tipo_documento === 'sale') {
                if (! $document->referenced_nfe_key) {
                    return null;
                }

                $remittance = ReceivedFiscalDocument::query()
                    ->where('tipo_documento', 'remittance')
                    ->where('chave_nfe', $document->referenced_nfe_key)
                    ->where('status', '!=', 'cancelled')
                    ->first();

                if (! $remittance) {
                    return null;
                }

                return $this->upsertGroup($document, $remittance);
            }

            if ($document->tipo_documento === 'remittance') {
                if (! $document->chave_nfe || ! $document->referenced_sale_number) {
                    return null;
                }

                $sale = ReceivedFiscalDocument::query()
                    ->where('tipo_documento', 'sale')
                    ->where('numero_nota', $document->referenced_sale_number)
                    ->where('referenced_nfe_key', $document->chave_nfe)
                    ->where('status', '!=', 'cancelled')
                    ->first();

                if (! $sale) {
                    return null;
                }

                return $this->upsertGroup($sale, $document);
            }

            return null;
        });
    }

    protected function upsertGroup(ReceivedFiscalDocument $sale, ReceivedFiscalDocument $remittance): ShipmentDocumentGroup
    {
        $group = ShipmentDocumentGroup::query()->firstOrCreate(
            [
                'sale_document_id' => $sale->id,
                'remittance_document_id' => $remittance->id,
            ],
            [
                'sale_nfe_key' => $sale->chave_nfe,
                'remittance_nfe_key' => $remittance->chave_nfe,
                'sale_number' => $sale->numero_nota,
                'remittance_number' => $remittance->numero_nota,
                'integrado_id' => $remittance->integrado_id,
                'status' => 'matched',
                'matched_at' => now(),
                'payload' => [],
            ]
        );

        if (! $group->integrado_id && $remittance->integrado_id) {
            $group->update(['integrado_id' => $remittance->integrado_id]);
        }

        if ($group->status !== 'cancelled' && ! $group->viagem_id) {
            DB::afterCommit(fn () => event(new ShipmentDocumentsMatched($group->id)));
        }

        return $group;
    }
}
