<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a finding in abuse_flags was about (see App\Support\Moderation). One row per flag, kept by BioHop. */
class BioFlagScope extends Model
{
    protected $primaryKey = 'flag_id';

    public $incrementing = false;

    protected $fillable = ['flag_id', 'destinations', 'before'];

    protected $casts = ['destinations' => 'array'];
}
