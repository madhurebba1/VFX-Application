<?php

namespace App\Enums;

enum LedgerAccount: string
{
    case GatewayClearing = 'gateway_clearing';
    case SellerPayable = 'seller_payable';
    case PlatformCommission = 'platform_commission';
    case GatewayFeeExpense = 'gateway_fee_expense';
    case GatewayTaxExpense = 'gateway_tax_expense';
    case DisputeClearing = 'dispute_clearing';
    case SellerSettled = 'seller_settled';
}
