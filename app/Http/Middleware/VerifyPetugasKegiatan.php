<?php

namespace App\Http\Middleware;

use App\Models\ControllingPetugas;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pintu form absen kegiatan santri: kunci perangkat, bukan akun (K5).
 *
 * Kuncinya diserahkan sekali lewat tautan (`?kunci=...`), lalu DIPINDAHKAN ke
 * cookie dan URL-nya dibersihkan. Alasannya praktis: HP asrama berpindah
 * tangan, dan tautan yang masih memuat kunci akan hidup di riwayat peramban,
 * di tangkapan layar, dan di grup WhatsApp pengurus.
 *
 * Yang juga disengaja: pesan penolakan tidak membedakan "kunci salah" dari
 * "petugas dinonaktifkan". Keduanya sama-sama tidak boleh masuk, dan
 * menjelaskan bedanya hanya menolong orang yang sedang mencoba-coba.
 */
class VerifyPetugasKegiatan
{
    public const COOKIE = 'kunci_kegiatan';

    public function handle(Request $request, Closure $next): Response
    {
        $dariUrl = trim((string) $request->query('kunci'));
        $kunci   = $dariUrl
            ?: (string) ($request->cookie(self::COOKIE) ?? $request->header('X-Kunci-Kegiatan', ''));

        $petugas = ControllingPetugas::dariKunci($kunci);

        if (!$petugas) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Kunci petugas tidak sah.'], 401)
                : response()->view('kegiatan.kunci-salah', [], 401);
        }

        // Kunci baru dari URL → simpan di perangkat, lalu buang dari URL.
        if ($dariUrl !== '' && $request->isMethod('GET') && !$request->expectsJson()) {
            Cookie::queue(Cookie::make(self::COOKIE, $kunci, 60 * 24 * 365, null, null, true, true, false, 'Lax'));

            return redirect()->to($request->url());
        }

        $request->attributes->set('petugas', $petugas);

        return $next($request);
    }
}
