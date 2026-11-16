<?php

namespace App\Models;

use App\Services\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Jejak percobaan absen mengajar yang ditolak.
 *
 * Hanya untuk MENGHITUNG — tidak dipakai logika apa pun, tidak memengaruhi
 * gaji, kinerja, maupun status sesi.
 */
class LogAbsenDitolak extends Model
{
    protected $table = 'log_absen_ditolak';

    protected $fillable = [
        'tenaga_pendidik_id', 'jadwal_mengajar_id', 'tanggal', 'sebab',
        'jam_mulai', 'jam_selesai', 'dicoba_pada', 'selisih_menit',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'dicoba_pada' => 'datetime'];
    }

    public function tenagaPendidik()
    {
        return $this->belongsTo(TenagaPendidik::class);
    }

    /**
     * Catat satu penolakan.
     *
     * Dibungkus try/catch dan SELALU diam bila gagal: ini alat ukur, dan
     * alat ukur tidak boleh menjatuhkan jalur yang diukurnya. Guru yang
     * sudah ditolak karena jendela tidak boleh ikut melihat galat kedua
     * hanya karena pencatatannya bermasalah.
     */
    public static function catat(
        int $tenagaPendidikId,
        ?int $jadwalId,
        string $sebab,
        ?string $jamMulai,
        ?string $jamSelesai,
        ?int $selisihMenit = null,
        ?Carbon $dicobaPada = null,
    ): void {
        try {
            $waktu = $dicobaPada ?: TimezoneHelper::now();

            self::create([
                'tenaga_pendidik_id' => $tenagaPendidikId,
                'jadwal_mengajar_id' => $jadwalId,
                'tanggal'            => $waktu->toDateString(),
                'sebab'              => $sebab,
                'jam_mulai'          => $jamMulai,
                'jam_selesai'        => $jamSelesai,
                'dicoba_pada'        => $waktu,
                'selisih_menit'      => $selisihMenit,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[LogAbsenDitolak] gagal mencatat: ' . $e->getMessage());
        }
    }
}
