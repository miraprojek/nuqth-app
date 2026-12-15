<?php

namespace App\Integrations\WhatsApp;

use App\Support\Masker;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Driver lokal/test: tidak mengirim apa pun, hanya mencatat ringkasan (nomor dimasking, isi dipotong). */
final class LogDriver implements WhatsAppDriver
{
    public function kirim(string $tujuan, string $pesan, ?string $media = null): HasilKirim
    {
        Log::channel(config('logging.default'))->info('WA[log] '.Masker::phone($tujuan).': '.Str::limit(str_replace("\n", ' ', $pesan), 80));

        return HasilKirim::sukses('log-'.Str::lower(Str::random(10)));
    }

    public function status(): StatusPerangkat
    {
        return new StatusPerangkat(true, 'Driver log (tidak mengirim WhatsApp sungguhan).');
    }
}
