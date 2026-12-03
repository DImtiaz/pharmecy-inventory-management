<?php

use App\Enums\PackUnit;
use App\Models\Medicine;
use App\Services\Stock\UnitConverter;

beforeEach(fn () => $this->units = new UnitConverter);

it('converts box, strip and piece to pieces', function () {
    $m = Medicine::factory()->make(['units_per_strip' => 10, 'strips_per_box' => 10]);

    expect($this->units->toPieces($m, PackUnit::Box, 3))->toBe(300)
        ->and($this->units->toPieces($m, 'strip', 5))->toBe(50)
        ->and($this->units->toPieces($m, PackUnit::Piece, 7))->toBe(7);
});

it('handles single-level items such as a syrup bottle', function () {
    $m = Medicine::factory()->bottle()->make();

    expect($this->units->availableUnits($m))->toBe([['unit' => 'piece', 'pieces' => 1]])
        ->and(fn () => $this->units->toPieces($m, PackUnit::Strip, 1))->toThrow(InvalidArgumentException::class)
        ->and($this->units->describe($m, 3))->toBe('3 bottle');
});

it('handles boxes without a strip level (box of vials)', function () {
    $m = Medicine::factory()->make(['units_per_strip' => null, 'strips_per_box' => 10, 'dosage_form' => 'injection']);

    expect($this->units->piecesPer($m, PackUnit::Box))->toBe(10)
        ->and(array_column($this->units->availableUnits($m), 'unit'))->toBe(['box', 'piece']);
});

it('breaks pieces down into boxes, strips and loose pieces', function () {
    $m = Medicine::factory()->make(['units_per_strip' => 10, 'strips_per_box' => 10]);

    expect($this->units->breakdown($m, 234))->toBe(['box' => 2, 'strip' => 3, 'piece' => 4])
        ->and($this->units->describe($m, 234))->toBe('2 box, 3 strip, 4 tablet')
        ->and($this->units->describe($m, 7))->toBe('7 tablet');
});
