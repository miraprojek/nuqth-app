<?php

namespace App\Integrations\Ai;

/** Penyedia model bahasa (D-128). Tidak pernah melempar exception: kegagalan dikembalikan sebagai HasilPenyedia::gagal(). */
interface PenyediaAi
{
    /** Kode penyedia, mis. `openai`. */
    public function kode(): string;

    /** Kode + model, mis. `openai:gpt-4o-mini`. */
    public function nama(): string;

    /**
     * @param  list<array{peran: string, isi: string}>  $pesan  riwayat (peran `pengguna`|`asisten`), pesan terakhir = pertanyaan
     */
    public function kirim(string $sistem, array $pesan, int $maksToken, string $fitur = 'umum'): HasilPenyedia;
}
