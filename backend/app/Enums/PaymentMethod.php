<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Bit = 'bit';
    /** Old rides only; no longer offered. */
    case Card = 'card';
}
