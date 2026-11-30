<?php

namespace App\Services;

use App\Models\DetailPenggajian;
use App\Models\PotonganGuru;

/**
 * Potongan gaji per guru — satu pintu untuk "berapa yang dipotong bulan ini".
 *
 * Ada dua bentuk potongan dan keduanya lewat sini:
 *
 *  • BERULANG — `total_tagihan` kosong. Nominalnya dipotong setiap bulan tanpa
 *    akhir sampai barisnya dinonaktifkan. Voucher, simpanan wajib, LAZISMU.
 *
 *  • BERBATAS — `total_tagihan` terisi. Pinjaman. Dipotong sampai lunas lalu
 *    BERHENTI SENDIRI, dan cicilan terakhir dipangkas agar tidak melewati
 *    tagihannya: sisa Rp 150.000 dengan cicilan Rp 300.000 memotong Rp 150.000,
 *    bukan Rp 300.000.
 *
 * Yang sudah terbayar TIDAK disimpan sebagai penghitung. Penghitung akan
 * menggelembung setiap kali slip digenerate ulang — persis cacat yang pernah
 * membuat ayat hafalan terhitung ganda. Angkanya DITURUNKAN dari baris slip
 * yang benar-benar terbit: tiap baris potongan menyimpan id barisnya sendiri
 * di `referensi_ids`, jadi menjumlahkannya selalu memberi jawaban yang sama
 * berapa kali pun perhitungan diulang.
 */
class PotonganGuruService
{
    public const TIPE_DETAIL = 'potongan_guru';

    /**
     * Sudah terbayar lewat slip yang terbit.
     *
     * @param  int|null $kecualiPenggajianId  slip yang sedang dihitung ulang —
     *         barisnya akan ditulis ulang, jadi tidak boleh ikut dijumlah.
     */
    public function terbayar(PotonganGuru $p, ?int $kecualiPenggajianId = null): float
    {
        // Disaring di PHP, bukan dengan JSON_CONTAINS: barisnya sedikit
        // (beberapa per bulan per guru) dan SQL JSON berbeda perilaku antara
        // MariaDB lokal dan MySQL produksi.
        $rows = DetailPenggajian::where('tipe', self::TIPE_DETAIL)
            ->whereHas('penggajian', fn ($q) => $q->where('tenaga_pendidik_id', $p->tenaga_pendidik_id))
            ->when($kecualiPenggajianId, fn ($q) => $q->where('penggajian_id', '!=', $kecualiPenggajianId))
            ->get(['id', 'subtotal', 'referensi_ids']);

        $total = 0.0;
        foreach ($rows as $r) {
            $ref = $r->referensi_ids;
            if (is_string($ref)) $ref = json_decode($ref, true);
            if (! is_array($ref) || ! in_array($p->id, array_map('intval', $ref), true)) continue;

            // Potongan disimpan sebagai subtotal NEGATIF di slip.
            $total += abs((float) $r->subtotal);
        }

        return round($total, 2);
    }

    /** Sisa tagihan; null bila potongan ini memang berulang tanpa akhir. */
    public function sisa(PotonganGuru $p, ?int $kecualiPenggajianId = null): ?float
    {
        if ($p->total_tagihan === null) return null;

        return max(0, round((float) $p->total_tagihan - $this->terbayar($p, $kecualiPenggajianId), 2));
    }

    /**
     * Berapa yang dipotong bulan ini. 0 berarti tidak usah dipotong sama
     * sekali — lunas, atau nominalnya memang nol.
     */
    public function cicilanBulanIni(PotonganGuru $p, ?int $kecualiPenggajianId = null): float
    {
        $nominal = (float) $p->nominal;
        if ($nominal <= 0) return 0.0;

        $sisa = $this->sisa($p, $kecualiPenggajianId);
        if ($sisa === null) return $nominal;

        return round(min($nominal, $sisa), 2);
    }

    /** Label yang dibaca guru di slip: nama sendiri dulu, baru nama jenisnya. */
    public function label(PotonganGuru $p): string
    {
        return $p->nama ?: ($p->jenis?->nama ?? 'Potongan');
    }

    /**
     * Ringkasan untuk layar. Dipakai layar potongan DAN slip supaya angka
     * yang dilihat admin dan yang dilihat guru tidak pernah berbeda.
     *
     * @return array<string,mixed>
     */
    public function ringkas(PotonganGuru $p): array
    {
        $terbayar = $this->terbayar($p);
        $sisa     = $this->sisa($p);

        return [
            'id'            => $p->id,
            'jenis_id'      => $p->jenis_potongan_id,
            'nama'          => $this->label($p),
            'khusus'        => $p->jenis_potongan_id === null,
            'nominal'       => (float) $p->nominal,
            'total_tagihan' => $p->total_tagihan !== null ? (float) $p->total_tagihan : null,
            'mulai_tanggal' => $p->mulai_tanggal?->toDateString(),
            'terbayar'      => $terbayar,
            'sisa'          => $sisa,
            'lunas'         => $sisa !== null && $sisa <= 0,
            'catatan'       => $p->catatan,
            'is_aktif'      => (bool) $p->is_aktif,
        ];
    }
}
