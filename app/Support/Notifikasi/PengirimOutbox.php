<?php

namespace App\Support\Notifikasi;

use App\Enums\KanalNotifikasi;
use App\Enums\PrioritasNotifikasi;
use App\Enums\StatusOutbox;
use App\Integrations\WhatsApp\HasilKirim;
use App\Integrations\WhatsApp\WhatsAppManager;
use App\Models\NotifikasiOutbox;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification as NotifikasiPanel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Memproses antrean `notifications_outbox` (D-093): jam tenang ditegakkan ulang saat kirim, retry eksponensial
 * (1, 2, 4, 8 … menit) sampai `notifikasi.maks_percobaan`, perangkat WA kena batas per menit → baris digeser 1 menit
 * tanpa menghitung percobaan. Infrastruktur, bukan Action: tidak menulis audit per pesan (outbox = jejaknya).
 */
final class PengirimOutbox
{
    public function __construct(private readonly WhatsAppManager $wa, private readonly WebPush $push) {}

    /** @return array{terkirim: int, gagal: int, ditunda: int} */
    public function proses(int $batas = 200): array
    {
        $hasil = ['terkirim' => 0, 'gagal' => 0, 'ditunda' => 0];
        $kunci = Cache::lock('notifikasi:proses-outbox', 120);

        if (! $kunci->get()) {
            return $hasil;
        }

        try {
            $antrean = NotifikasiOutbox::query()->where('status', StatusOutbox::Menunggu->value)->where('jadwal_kirim', '<=', now())
                ->where('kanal', '!=', KanalNotifikasi::Api->value) // diambil integrasi lewat polling (D-122)
                ->orderByRaw("CASE WHEN prioritas = 'tinggi' THEN 0 ELSE 1 END")->orderBy('id')->limit($batas)->get();

            foreach ($antrean as $baris) {
                $status = $this->kirimSatu($baris);
                $hasil[$status === StatusOutbox::Terkirim ? 'terkirim' : ($status === StatusOutbox::Gagal ? 'gagal' : 'ditunda')]++;
            }
        } finally {
            $kunci->release();
        }

        return $hasil;
    }

    public function kirimSatu(NotifikasiOutbox $baris): StatusOutbox
    {
        if ($baris->prioritas === PrioritasNotifikasi::Normal && $baris->kanal !== KanalNotifikasi::InApp && JamTenang::berlaku()) {
            $baris->forceFill(['jadwal_kirim' => JamTenang::berakhir(), 'ditunda_jam_tenang' => true])->save();

            return StatusOutbox::Menunggu;
        }

        try {
            [$kirim, $deviceId, $tertahan] = $this->kirimLewatKanal($baris);
        } catch (Throwable $e) {
            [$kirim, $deviceId, $tertahan] = [HasilKirim::gagal(class_basename($e).': '.$e->getMessage()), null, false];
        }

        if ($tertahan) {
            $baris->forceFill(['jadwal_kirim' => now()->addMinute()])->save();

            return StatusOutbox::Menunggu;
        }

        if ($kirim->berhasil) {
            $baris->forceFill(['status' => StatusOutbox::Terkirim, 'terkirim_pada' => now(), 'percobaan' => $baris->percobaan + 1,
                'wa_device_id' => $deviceId, 'ref_penyedia' => $kirim->ref, 'error' => null])->save();

            return StatusOutbox::Terkirim;
        }

        $percobaan = $baris->percobaan + 1;
        $habis = ! $kirim->bisaUlang || $percobaan >= max(1, (int) pengaturan('notifikasi.maks_percobaan', 5));
        $baris->forceFill([
            'percobaan' => $percobaan, 'error' => $kirim->error, 'wa_device_id' => $deviceId,
            'status' => $habis ? StatusOutbox::Gagal : StatusOutbox::Menunggu,
            'jadwal_kirim' => $habis ? $baris->jadwal_kirim : now()->addMinutes(2 ** ($percobaan - 1)),
        ])->save();

        return $habis ? StatusOutbox::Gagal : StatusOutbox::Menunggu;
    }

    /** @return array{0: HasilKirim, 1: int|null, 2: bool} */
    private function kirimLewatKanal(NotifikasiOutbox $baris): array
    {
        return match ($baris->kanal) {
            KanalNotifikasi::WhatsApp => (function () use ($baris): array {
                $r = $this->wa->kirim($baris->jalur, $baris->tujuan, $baris->isi);

                return [$r['hasil'], $r['device']?->id, $r['tertahan']];
            })(),
            KanalNotifikasi::InApp => [$this->inApp($baris), null, false],
            KanalNotifikasi::Push => [$this->push->kirimKe((int) $baris->tujuan_user_id), null, false],
            KanalNotifikasi::Email => [$this->email($baris), null, false],
            KanalNotifikasi::Api => [HasilKirim::gagal('Kanal API diambil integrasi lewat polling.', false), null, true],
        };
    }

    private function inApp(NotifikasiOutbox $baris): HasilKirim
    {
        $user = User::query()->find($baris->tujuan_user_id);

        if ($user === null) {
            return HasilKirim::gagal('Pengguna tujuan tidak ditemukan.', false);
        }

        $n = NotifikasiPanel::make()->title((string) ($baris->subjek ?? 'Notifikasi'))->body($baris->isi)->icon('heroicon-o-bell');

        if ($baris->tautan !== null) {
            $n->actions([Action::make('buka')->label('Buka')->url($baris->tautan)->markAsRead()]);
        }

        $n->sendToDatabase($user);

        return HasilKirim::sukses();
    }

    private function email(NotifikasiOutbox $baris): HasilKirim
    {
        $isi = $baris->isi.($baris->tautan !== null ? "\n\n{$baris->tautan}" : '');
        Mail::raw($isi, fn ($m) => $m->to($baris->tujuan)->subject((string) ($baris->subjek ?? 'Notifikasi').' — '.pengaturan('pondok.nama', config('app.name'))));

        return HasilKirim::sukses();
    }
}
