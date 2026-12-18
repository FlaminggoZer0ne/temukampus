<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SerahTerima extends Model
{
    protected $table = 'serah_terima';

    protected $fillable = ['klaim_id', 'laporan_id', 'petugas_id', 'nama_penerima',
                           'identitas_dicek', 'foto', 'catatan', 'diserahkan_pada'];

    protected $casts = [
        'klaim_id'        => 'integer',
        'laporan_id'      => 'integer',
        'petugas_id'      => 'integer',
        'identitas_dicek' => 'boolean',
        'diserahkan_pada' => 'datetime',
    ];

    public function klaim()   { return $this->belongsTo(Klaim::class); }
    public function laporan() { return $this->belongsTo(Laporan::class); }
    public function petugas() { return $this->belongsTo(User::class, 'petugas_id'); }

    public function getFotoUrlAttribute(): ?string
    {
        return $this->foto ? asset('storage/'.$this->foto) : null;
    }
}
