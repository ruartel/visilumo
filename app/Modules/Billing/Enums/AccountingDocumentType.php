<?php

namespace App\Modules\Billing\Enums;

/**
 * Visibora-internal document types. The mapping to iCount's own document type
 * identifiers is done inside the iCount provider, after verifying the official API
 * documentation; which type is used depends on the merchant's tax status
 * (e.g. an exempt dealer cannot issue a tax invoice).
 */
enum AccountingDocumentType: string
{
    case TaxInvoiceReceipt = 'tax_invoice_receipt';
    case TaxInvoice = 'tax_invoice';
    case Receipt = 'receipt';
    case CreditNote = 'credit_note';
}
