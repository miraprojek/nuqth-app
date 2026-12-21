<?php

namespace App\Notifications\Akun;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email tautan atur ulang sandi (Tahap 12A). Dikirim langsung agar token tidak tersimpan di basis data. */
final class TautanSetelUlangSandi extends Notification
{
    public function __construct(#[\SensitiveParameter] private readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $pondok = (string) pengaturan('pondok.nama', config('app.name'));

        return (new MailMessage)
            ->subject("Atur ulang kata sandi {$pondok}")
            ->greeting('Assalamu’alaikum,')
            ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda. Tautan berlaku 60 menit dan hanya bisa dipakai sekali.')
            ->action('Atur kata sandi baru', $this->url)
            ->line('Abaikan email ini bila Anda tidak memintanya; kata sandi lama tetap berlaku.')
            ->salutation("Salam, {$pondok}");
    }
}
