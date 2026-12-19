<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['triggered_by', 'closed_count'])]
class AutoCheckoutRun extends Model {}
