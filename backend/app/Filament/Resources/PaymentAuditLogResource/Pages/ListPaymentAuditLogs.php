<?php

namespace App\Filament\Resources\PaymentAuditLogResource\Pages;

use App\Filament\Resources\PaymentAuditLogResource;
use Filament\Resources\Pages\ListRecords;

class ListPaymentAuditLogs extends ListRecords
{
    protected static string $resource = PaymentAuditLogResource::class;
}
