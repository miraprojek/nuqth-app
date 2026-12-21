<?php

namespace App\Notifications\Akun;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email kode masuk (Tahap 12A). Dikirim langsung (bukan outbox notifikasi) agar kode tidak tersimpan di basis data. */
final class KodeMasukEmail extends Notification
{
    public function __construct(#[\SensitiveParameter] private readonly string $kode) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $pondok = (string) pengaturan('pondok.nama', config('app.name'));

        return (new MailMessage)
            ->subject("Kode masuk {$pondok}: {$this->kode}")
            ->greeting('Assalamu’alaikum,')
            ->line('Gunakan kode berikut untuk masuk. Kode berlaku 10 menit dan hanya bisa dipakai sekali.')
            ->line("**{$this->kode}**")
            ->line('Jangan berikan kode ini kepada siapa pun, termasuk pengurus pondok. Abaikan email ini bila Anda tidak meminta kode.')
            ->salutation("Salam, {$pondok}");
    }
}
