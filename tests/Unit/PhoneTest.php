<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function test_normalizes_international_and_local_formats(): void
    {
        $this->assertSame('254712345678', Phone::normalize('+254 712-345-678'));
        $this->assertSame('254712345678', Phone::normalize('00254712345678'));
        $this->assertSame('254712345678', Phone::normalize('0712345678', '254'));
        $this->assertSame('254712345678', Phone::normalize('712345678', '254'));
        $this->assertSame('254712345678', Phone::normalize('254712345678', '254'));
        $this->assertSame('15551020928', Phone::normalize('+1 555 102 0928', '254'));
        $this->assertFalse(Phone::isValid('12'));
    }
}
