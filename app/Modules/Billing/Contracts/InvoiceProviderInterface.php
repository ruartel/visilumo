<?php

namespace App\Modules\Billing\Contracts;

use App\Modules\Billing\Data\InvoiceDocumentRequest;
use App\Modules\Billing\Data\InvoiceDocumentResult;

/**
 * Accounting documents provider (iCount). Called ONLY after a payment has been
 * confirmed server-side. The idempotency key (one per payment) must be stored with
 * the created document reference so a retry never issues a second document.
 */
interface InvoiceProviderInterface
{
    public function key(): string;

    public function createDocument(InvoiceDocumentRequest $request): InvoiceDocumentResult;

    /** Credit / cancellation document for a refund. */
    public function createCreditDocument(InvoiceDocumentRequest $request, string $originalDocumentId): InvoiceDocumentResult;
}
