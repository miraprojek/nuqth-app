<?php

namespace App\Integrations\WhatsApp;

/**
 * Driver pengirim WhatsApp yang dapat dipasang-ganti (SPEC §10.1, D-094): log (lokal/test), gateway self-hosted, Fonnte.
 * Nomor tujuan selalu E.164 tanpa "+" (6281…). Driver tidak pernah mencatat isi pesan/nomor utuh ke log aplikasi.
 */
interface WhatsAppDriver
{
    public function kirim(string $tujuan, string $pesan, ?string $media = null): HasilKirim;

    public function status(): StatusPerangkat;
}
