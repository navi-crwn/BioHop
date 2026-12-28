<?php

namespace Hop\Bio\Support;

/*
| Browsers still send older names of time zones (Asia/Calcutta). PHP on Ubuntu and Debian does not know those without the
| package tzdata-legacy, so they become today's name before anything checks or stores them.
*/
class ZoneName
{
    private const RENAMED = [
        'africa/asmera' => 'Africa/Asmara', 'america/buenos_aires' => 'America/Argentina/Buenos_Aires',
        'america/catamarca' => 'America/Argentina/Catamarca', 'america/coral_harbour' => 'America/Atikokan',
        'america/cordoba' => 'America/Argentina/Cordoba', 'america/godthab' => 'America/Nuuk',
        'america/indianapolis' => 'America/Indiana/Indianapolis', 'america/jujuy' => 'America/Argentina/Jujuy',
        'america/louisville' => 'America/Kentucky/Louisville', 'america/mendoza' => 'America/Argentina/Mendoza',
        'asia/calcutta' => 'Asia/Kolkata', 'asia/katmandu' => 'Asia/Kathmandu', 'asia/rangoon' => 'Asia/Yangon',
        'asia/saigon' => 'Asia/Ho_Chi_Minh', 'atlantic/faeroe' => 'Atlantic/Faroe', 'europe/kiev' => 'Europe/Kyiv',
        'pacific/enderbury' => 'Pacific/Kanton', 'pacific/ponape' => 'Pacific/Pohnpei', 'pacific/truk' => 'Pacific/Chuuk',
    ];

    public static function today(mixed $name): mixed
    {
        return is_string($name) ? (self::RENAMED[strtolower($name)] ?? $name) : $name;
    }
}
