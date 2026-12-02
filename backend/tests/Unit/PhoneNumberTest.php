<?php

namespace Tests\Unit;

use App\Services\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public static function numbers(): array
    {
        return [
            ['050-1234567', '+972501234567'],
            ['0521234567', '+972521234567'],
            ['+972 54 123 4567', '+972541234567'],
            ['972541234567', '+972541234567'],
            ['03-1234567', null],      // landline
            ['12345', null],
            ['0501234', null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_normalizes_israeli_mobile_numbers(string $input, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
    }
}
