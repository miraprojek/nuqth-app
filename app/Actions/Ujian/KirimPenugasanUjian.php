<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianEvent;
use App\Models\UjianKepanitiaan;
use App\Models\UjianLisanPenguji;
use App\Models\UjianNaskah;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTugasPetugas;
use App\Models\User;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;

/**
 * Kirim pemberitahuan penugasan ujian lewat outbox (Tahap 12C-2, D-163): satu pesan per orang berisi seluruh tugasnya
 * pada event (panitia, pengawas, penguji, petugas, penyusun naskah). Kunci idempotensi memuat isi, sehingga kirim ulang
 * hanya menjangkau orang yang tugasnya berubah. Petugas "nama lain" tanpa akun dilewati. R1.
 *
 * Input: ujian_event_id
 */
final class KirimPenugasanUjian extends Action
{
    use AksesEvent;

    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim pemberitahuan tugas ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = UjianEvent::query()->withoutGlobalScopes()->findOrFail($input['ujian_event_id']);
        $tugas = self::tugasPerAkun($event);
        $antre = 0;

        foreach (User::query()->whereIn('id', array_keys($tugas))->where('status', User::STATUS_AKTIF)->get() as $u) {
            $daftar = $tugas[$u->id];
            $rincian = implode('; ', array_slice($daftar, 0, 6)).(count($daftar) > 6 ? '; dan '.(count($daftar) - 6).' tugas lain' : '');
            $antre += $this->notifikasi->kirim('tugas_ujian', [Penerima::user($u)], ['event' => $event->nama, 'rincian' => $rincian, 'tautan' => route('tugas-ujian.daftar')],
                ['kunci' => "ujian-tugas:{$event->id}:{$u->id}:".md5($rincian), 'subjek' => 'Tugas '.$event->nama, 'sumber' => $event]);
        }

        return ActionResult::ok(data: ['orang' => count($tugas), 'antre' => $antre], subject: $event, before: [], after: ['orang' => count($tugas), 'antre' => $antre],
            message: $antre === 0 ? 'Tidak ada pemberitahuan baru: semua tugas sudah pernah dikirim.' : "Pemberitahuan tugas diantrekan untuk {$antre} kanal penerima.");
    }

    /** @return array<int, list<string>> user_id => uraian tugas */
    public static function tugasPerAkun(UjianEvent $event): array
    {
        $hasil = [];
        $tambah = function (?int $user, string $teks) use (&$hasil): void {
            if ($user !== null) {
                $hasil[$user][] = $teks;
            }
        };
        $hari = fn ($t): string => $t->translatedFormat('D d/m');

        foreach (UjianKepanitiaan::query()->where('ujian_event_id', $event->id)->with('pegawai:id,user_id')->get() as $p) {
            $tambah($p->pegawai->user_id, "Panitia ({$p->jabatan})");
        }

        foreach (UjianSesiPengawas::query()->where('ujian_event_id', $event->id)->where('status', 'bertugas')->with(['pegawai:id,user_id', 'ruangSesi.ruang:id,nama'])->orderBy('tanggal')->orderBy('sesi_ke')->get() as $p) {
            $tambah($p->pegawai->user_id, 'Pengawas '.($p->ruangSesi?->ruang->nama ?? 'cadangan').", {$hari($p->tanggal)} sesi {$p->sesi_ke}");
        }

        foreach (UjianLisanPenguji::query()->whereHas('pos', fn ($q) => $q->where('ujian_event_id', $event->id))->with(['pegawai:id,user_id', 'santri:id,user_id', 'pos:id,kode'])->orderBy('tanggal')->get() as $u) {
            $tambah($u->pegawai->user_id ?? $u->santri->user_id, "{$u->peran->getLabel()} penguji pos {$u->pos->kode}, {$hari($u->tanggal)}");
        }

        foreach (UjianTugasPetugas::query()->whereHas('tugas', fn ($q) => $q->where('ujian_event_id', $event->id))->with(['tugas:id,nama', 'pegawai:id,user_id', 'santri:id,user_id'])->orderBy('tanggal')->get() as $p) {
            $tambah($p->pegawai->user_id ?? $p->santri->user_id, "{$p->tugas->nama}, {$hari($p->tanggal)}");
        }

        foreach (UjianNaskah::query()->whereHas('jadwal', fn ($q) => $q->where('ujian_event_id', $event->id))->whereNotNull('pembuat_id')->with(['pembuat:id,user_id', 'jadwal.mapel:id,nama'])->get() as $n) {
            $tambah($n->pembuat?->user_id, "Naskah {$n->jadwal->mapel->nama} tk {$n->jadwal->tingkat}".($n->tenggat ? ', tenggat '.$n->tenggat->format('d/m') : ''));
        }

        return $hasil;
    }
}
