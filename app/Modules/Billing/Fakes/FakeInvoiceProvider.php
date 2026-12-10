<?php

namespace App\Modules\Billing\Fakes;

use App\Modules\Billing\Contracts\InvoiceProviderInterface;
use App\Modules\Billing\Data\InvoiceDocumentRequest;
use App\Modules\Billing\Data\InvoiceDocumentResult;
use App\Modules\Billing\Enums\AccountingDocumentType;
use Illuminate\Support\Facades\Cache;

/** Offline accounting provider. Idempotent per request key, like the real integration must be. */
class FakeInvoiceProvider implements InvoiceProviderInterface
{
    public function key(): string
    {
        return 'fake';
    }

    public function createDocument(InvoiceDocumentRequest $request): InvoiceDocumentResult
    {
        return Cache::rememberForever('fake_invoice.'.$request->idempotencyKey, function () use ($request) {
            $number = (string) Cache::increment('fake_invoice.sequence');

            return new InvoiceDocumentResult(
                documentId: 'fake_doc_'.substr(hash('sha256', $request->idempotencyKey), 0, 16),
                documentNumber: 'SIM-'.str_pad($number, 6, '0', STR_PAD_LEFT),
                documentType: $request->documentType,
            );
        });
    }

    public function createCreditDocument(InvoiceDocumentRequest $request, string $originalDocumentId): InvoiceDocumentResult
    {
        $result = $this->createDocument($request);

        return new InvoiceDocumentResult($result->documentId, $result->documentNumber, AccountingDocumentType::CreditNote);
    }
}
