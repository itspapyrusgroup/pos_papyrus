<?php

use App\Services\MemberPhone;

test('normalizes common Indonesian mobile phone formats to one identity', function () {
    expect(MemberPhone::normalize('081234567890'))->toBe('6281234567890')
        ->and(MemberPhone::normalize('6281234567890'))->toBe('6281234567890')
        ->and(MemberPhone::normalize('+6281234567890'))->toBe('6281234567890');
});

test('rejects invalid phone numbers instead of stripping arbitrary characters', function () {
    expect(fn () => MemberPhone::normalize('0812ABC345'))->toThrow(\InvalidArgumentException::class)
        ->and(fn () => MemberPhone::normalize('123'))->toThrow(\InvalidArgumentException::class);
});
