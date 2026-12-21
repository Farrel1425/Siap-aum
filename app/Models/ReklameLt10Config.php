<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReklameLt10Config extends Model
{
    public const CODE = 'REKLAME_PERMANEN_LT10';

    protected $guarded = ['id'];

    protected $casts = ['assignments' => 'array', 'active' => 'boolean'];

    public function jenisIzin()
    {
        return $this->belongsTo(JenisIzin::class);
    }
}
