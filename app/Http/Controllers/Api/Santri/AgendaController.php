<?php

namespace App\Http\Controllers\Api\Santri;

use App\Http\Controllers\Controller;
use App\Models\AgendaPeserta;
use App\Services\AgendaSantriService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Agenda Santri — pintu wali.
 *
 * Read-only, seperti seluruh portal wali: kehadiran dicatat oleh petugas
 * yang memindai, bukan oleh wali yang menekan tombol. Itu bukan pembatasan
 * teknis melainkan inti fiturnya — kehadiran harus disaksikan.
 *
 * Yang dikirim ke sini hanya agenda yang santrinya memang terdaftar sebagai
 * peserta, dan token QR-nya hanya miliknya sendiri.
 */
class AgendaController extends Controller
{
    /** GET /api/santri/agenda */
    public function index(Request $request): JsonResponse
    {
        $santri = $request->user();

        $baris = AgendaPeserta::with('agenda')
            ->where('santri_id', $santri->id)
            ->whereHas('agenda', fn ($q) => $q->whereIn('status', [
                AgendaSantriService::TERBIT, AgendaSantriService::SELESAI,
            ]))
            ->get()
            // Yang paling dekat lebih dulu; yang sudah lewat turun ke bawah.
            ->sortByDesc(fn ($p) => $p->agenda->tanggal?->timestamp ?? 0)
            ->values();

        $hariIni = now()->startOfDay();

        $bentuk = function (AgendaPeserta $p) use ($hariIni) {
            $a = $p->agenda;

            return [
                'id'            => $a->id,
                'judul'         => $a->judul,
                'jenis'         => $a->jenis,
                'penjengukan'   => $a->penjengukan(),
                'deskripsi'     => $a->deskripsi,
                'lokasi'        => $a->lokasi,
                'tanggal'       => $a->tanggal?->toDateString(),
                'tanggal_teks'  => $a->tanggal?->locale('id')->isoFormat('dddd, D MMMM YYYY'),
                'jam_mulai'     => $a->jam_mulai ? substr($a->jam_mulai, 0, 5) : null,
                'jam_selesai'   => $a->jam_selesai ? substr($a->jam_selesai, 0, 5) : null,
                'batas_kembali' => $a->batas_kembali ? substr($a->batas_kembali, 0, 5) : null,
                'wajib_kembali' => (bool) $a->wajib_kembali,
                'status_agenda' => $a->status,
                'lampau'        => $a->tanggal?->lt($hariIni) ?? false,

                // QR hanya diberikan selama agenda masih berjalan. Setelah
                // ditutup ia tidak berguna, dan menampilkannya hanya mengundang
                // wali mencoba memindaikan sesuatu yang sudah tidak berlaku.
                'qr'     => $a->terbit() ? AgendaSantriService::isiQr($p) : null,
                'status' => $p->status,
                'waktu'  => [
                    'hadir'   => $p->waktu_hadir?->format('H:i'),
                    'jemput'  => $p->waktu_jemput?->format('H:i'),
                    'kembali' => $p->waktu_kembali?->format('H:i'),
                ],
                'terlambat_menit' => $p->terlambat_menit,
                'terlambat_teks'  => $p->terlambat()
                    ? AgendaSantriService::sebutDurasi((int) $p->terlambat_menit)
                    : null,
                'penjemput' => $p->penjemput_nama,
                'catatan'   => $p->catatan,
            ];
        };

        $semua = $baris->map($bentuk);

        return response()->json([
            'success' => true,
            'data'    => $semua->all(),
            // Dipisah supaya PWA bisa menonjolkan yang masih berlaku tanpa
            // menghitung ulang aturannya sendiri di sisi klien.
            'aktif'   => $semua->filter(fn ($x) => $x['status_agenda'] === AgendaSantriService::TERBIT)->values()->all(),
            'riwayat' => $semua->filter(fn ($x) => $x['status_agenda'] !== AgendaSantriService::TERBIT)->values()->all(),
        ]);
    }
}
