<?php

namespace App\Enums;

/**
 * Licensed taxi drivers can take paid rides today. Private drivers are
 * supported in the data model but only receive rides once the platform
 * setting `private_drivers_enabled` is turned on (after the law allows it).
 */
enum DriverType: string
{
    case Taxi = 'taxi';
    case Private = 'private';
}
