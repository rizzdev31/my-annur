<?php

namespace App\Services;

use App\Models\OutboxLaporan;
use App\Jobs\KirimLaporanJob;
use Illuminate\Support\Str;

/**
 * Memasukkan laporan ke outbox + dispatch job pengiriman ke RamahAnak.
 * Idempotent via ref_id (firstOrCreate) — aman dari dobel kirim.
 */
class OutboxService
{
    /**
     * @param string $jenis pelanggaran|apresiasi|konselor|telat
     * @param array  $payload body sesuai kontrak RamahAnak (tanpa ref_id/app — ditambah di sini)
     * @param string|null $refId kunci idempotency stabil (auto bila null)
     * @param string|null $actor jejak: siapa tendik pengirim
     */
    public function enqueue(string $jenis, array $payload, ?string $refId = null, ?string $actor = null): OutboxLaporan
    {
        $refId ??= strtoupper($jenis) . '-' . Str::uuid();
        $payload['ref_id'] = $refId;
        $payload['app']    = config('ramahanak.app');
        if ($actor) $payload['actor'] = $actor;

        // Integrasi dipending → barisnya lahir `ditahan`, bukan `pending`.
        //
        // Dulu statusnya selalu `pending` dan hanya dispatch-nya yang dilewati.
        // Bedanya tampak kecil sampai ada yang menyalakan sakelarnya: 8 Des 2026
        // ada 3.087 baris `pending` tertumpuk sejak 31 Agu, dan `ramahanak:flush`
        // memproses `pending,failed` tanpa batas umur — satu perintah akan
        // mengirim tiga bulan kejadian sekaligus. `ditahan` membuat penundaan itu
        // dinyatakan pada barisnya sendiri, sehingga melepasnya harus disengaja
        // (`ramahanak:lepas`) dan bisa bertahap.
        $aktif = (bool) config('ramahanak.enabled');

        $row = OutboxLaporan::firstOrCreate(
            ['ref_id' => $refId],
            ['jenis' => $jenis, 'payload' => $payload, 'actor' => $actor,
             'status' => $aktif ? 'pending' : 'ditahan']
        );

        if ($row->wasRecentlyCreated && $aktif) {
            KirimLaporanJob::dispatch($row->id);
        }

        return $row;
    }
}
