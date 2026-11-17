<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Une plage d'ouverture (modélisation § 2.2). Lue et écrite par App\Support\HeuresOuverture. */
class WorkingHour extends Model
{
    protected function casts(): array
    {
        return ['day_of_week' => 'integer'];
    }
}
