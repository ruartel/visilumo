<?php

namespace App\Modules\Billing\Data;

use App\Modules\Billing\Enums\AccountingDocumentType;

final readonly class InvoiceDocumentRequest
{
    /** @param list<InvoiceLine> $lines */
    public function __construct(
        public string $idempotencyKey,
        public AccountingDocumentType $documentType,
        public string $customerName,
        public ?string $customerTaxId,
        public ?string $customerEmail,
        public array $lines,
        public int $totalMinor,
        public string $currency,
        public string $paymentReference,
    ) {}
}
