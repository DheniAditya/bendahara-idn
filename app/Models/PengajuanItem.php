<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengajuanItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'volume' => 'float',
            'harga' => 'integer',
            'jumlah' => 'integer',
        ];
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(Pengajuan::class);
    }

    public function volumeText(): string
    {
        $v = (float) $this->volume;

        return floor($v) == $v ? number_format($v, 0, ',', '.') : rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    }
}
