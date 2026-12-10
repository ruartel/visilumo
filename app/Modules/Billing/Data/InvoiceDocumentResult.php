<?php

namespace App\Modules\Billing\Data;

use App\Modules\Billing\Enums\AccountingDocumentType;

final readonly class InvoiceDocumentResult
{
    public function __construct(
        public string $documentId,
        public string $documentNumber,
        public AccountingDocumentType $documentType,
        public ?string $documentUrl = null,
    ) {}
}
