<?php

namespace App\Checkers;

use App\Agent\Actor;
use App\Enums\Lampu;

/**
 * Sumber daftar "Yang Perlu Anda Kerjakan" dan penanda menu (SPEC §8.3).
 *
 * Satu checker = satu antrean pekerjaan. Hitungannya dibaca dari cache per pengguna (5 menit) lewat
 * App\Checkers\PenandaKerja dan dilupakan otomatis saat Action yang tercantum di pemicu() berhasil.
 */
interface WorkChecker
{
    /** Kunci stabil, mis. "bukti_transfer". */
    public function key(): string;

    /** Judul untuk daftar pekerjaan, mis. "Bukti transfer menunggu verifikasi". */
    public function title(): string;

    /** Tingkat bila jumlahnya > 0 (Merah = penting, Kuning = perlu diperhatikan). Jumlah 0 selalu Hijau (beres). */
    public function severity(): Lampu;

    /** Jumlah pekerjaan untuk Actor ini (sudah dibatasi cakupan unit/kelas/milik sendiri). */
    public function count(Actor $actor): int;

    /** Halaman kerjanya (null bila Actor tidak bisa membukanya). */
    public function url(): ?string;

    /**
     * Peran bawaan yang biasanya menerima pekerjaan ini (dokumentasi & urutan). Penentu sebenarnya izin di berlakuUntuk(),
     * karena peran dapat diubah pondok.
     *
     * @return list<string>
     */
    public function roles(): array;

    /** Apakah checker ini relevan bagi Actor (izin + modul aktif + tabelnya ada). */
    public function berlakuUntuk(Actor $actor): bool;

    /**
     * Awalan kunci Action (App\Actions\Action::key()) yang mengubah hitungan; Action yang cocok melupakan cache checker ini.
     *
     * @return list<string>
     */
    public function pemicu(): array;
}
