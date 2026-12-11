<?php

namespace App\Http\Controllers\Api\Santri;

use App\Http\Controllers\Controller;
use App\Services\BarcodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bahan kartu identitas santri yang tidak ikut /beranda.
 *
 * Barcode-nya SENGAJA datang dari BarcodeService — generator yang sama yang
 * mencetak kartu fisik di Smart Controlling (admin.smart-habbit.controlling
 * .barcode). Kartu digital dulu memakai /aset-santri/kartu-qr.svg: satu
 * berkas hiasan yang sama untuk SEMUA santri, jadi ia tidak pernah bisa
 * dipindai dan tidak mewakili siapa pun. Satu generator, dua permukaan —
 * kalau kelak formatnya berubah, keduanya berubah bersama.
 *
 * Nilai yang di-encode = santri.nip, yaitu nilai yang dibaca kiosk dan ESP32
 * di POST /controlling/scan. Di payload profil ruas ini bernama `nisn`.
 *
 * TIDAK ada parameter santri: barcode selalu milik pemegang token. Dengan
 * /barcode/{nip} siapa pun yang punya satu token wali bisa menyapu barcode
 * seluruh pesantren, dan barcode itu kunci kehadiran.
 */
class KartuController extends Controller
{
    /** GET /santri/kartu — { nis, barcode } untuk santri pemegang token. */
    public function show(Request $request): JsonResponse
    {
        $nis = trim((string) $request->user()->nip);

        return response()->json(['success' => true, 'data' => [
            'nis' => $nis !== '' ? $nis : null,
            // code128Svg hanya memancarkan <rect> berkoordinat angka; teks
            // yang di-encode tidak pernah masuk ke keluaran, jadi tidak ada
            // jalan suntik dari nilai kolom nip.
            'barcode' => $nis !== ''
                ? app(BarcodeService::class)->code128Svg($nis, 64, 2, 6)
                : null,
        ]]);
    }
}
