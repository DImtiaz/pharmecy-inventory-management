<?php

use App\Support\AmountInWords;

it('writes taka amounts in words with lakh and crore', function () {
    expect(AmountInWords::taka(0))->toBe('Taka Zero Only')
        ->and(AmountInWords::taka(5))->toBe('Taka Five Only')
        ->and(AmountInWords::taka(1250.5))->toBe('Taka One Thousand Two Hundred Fifty and Fifty Paisa Only')
        ->and(AmountInWords::taka(250000))->toBe('Taka Two Lakh Fifty Thousand Only')
        ->and(AmountInWords::taka(12345678))->toBe('Taka One Crore Twenty Three Lakh Forty Five Thousand Six Hundred Seventy Eight Only');
});
