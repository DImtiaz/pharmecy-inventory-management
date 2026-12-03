<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Model;

/** A dosage form name as written by a catalog source, mapped to our DosageForm enum. */
class DosageFormName extends Model
{
    use BelongsToShop;

    protected $table = 'dosage_forms';

    protected $guarded = ['id'];
}
