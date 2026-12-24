<?php

namespace EgyptPayments\Enums;

enum PaymentMethod: string
{
    case Card = 'card';
    case Wallet = 'wallet';
    case Instapay = 'instapay';
    case Kiosk = 'kiosk';
    case Bnpl = 'bnpl';
    case Valu = 'valu';
    case Aman = 'aman';
    case BankInstallments = 'bank_installments';
    case ApplePay = 'apple_pay';
}
