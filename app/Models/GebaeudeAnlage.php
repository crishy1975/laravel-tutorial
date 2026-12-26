<?php
// PFAD: app/Models/GebaeudeAnlage.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Verknüpfung Anlage (Kodex vom Amt) → Gebäude */
class GebaeudeAnlage extends Model
{
    protected $table = 'gebaeude_anlagen';

    protected $fillable = ['kodex', 'gebaeude_id'];

    protected $casts = ['gebaeude_id' => 'integer'];

    public function gebaeude(): BelongsTo
    {
        return $this->belongsTo(Gebaeude::class, 'gebaeude_id');
    }
}
