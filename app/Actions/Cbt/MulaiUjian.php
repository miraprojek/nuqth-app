<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKelayakan;
use App\Enums\StatusPeserta;
use App\Enums\StatusUjian;
use App\Models\BankSoal;
use App\Models\UjianEventPeserta;
use App\Models\UjianKejadian;
use App\Models\UjianPeserta;
use App\Support\Cbt\JendelaSesi;
use App\Support\Cbt\PenilaiSesi;
use App\Support\Cbt\TokenCbt;
use App\Support\Cbt\UrutanBeku;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Memulai atau melanjutkan ujian CBT (docs/referensi/cbt-an-naba.md §7.4). Perangkat yang sama (`resume_key`) lanjut
 * tanpa token; perangkat lain wajib token terbaru dan membuat perangkat lama berhenti. Baris peserta dikunci
 * sehingga klik ganda tidak membuat dua urutan soal. R1.
 */
final class MulaiUjian extends Action
{
    use SesiPeserta;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Mulai ujian CBT';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $this->bolehPeserta($actor, $input);
    }

    public function rules(array $input): array
    {
        return [...array_intersect_key(self::aturanJawaban(), array_flip(['peserta_id', 'resume_key'])), 'token' => ['sometimes', 'nullable', 'string', 'max:20']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $peserta = self::pesertaTerkunci((int) $input['peserta_id']);
        $ujian = $peserta->ujian;

        self::tolakBila(match (true) {
            in_array($peserta->status, [StatusPeserta::Selesai, StatusPeserta::Dikick], true) => 'Anda sudah menyelesaikan ujian ini.',
            $peserta->status === StatusPeserta::Dikunci => 'Ujian Anda dikunci pengawas. Hubungi pengawas ruang.',
            $ujian->status !== StatusUjian::Terbit => 'Ujian belum dibuka.',
            default => $ujian->ujian_event_id === null ? null : self::kartuDitolak($peserta),
        });

        if ($peserta->status === StatusPeserta::Mengerjakan) {
            return $this->lanjutkan($actor, $peserta, $input);
        }

        $kini = now();
        $sesi = JendelaSesi::ke($ujian, $peserta->sesi_ke) ?? throw ValidationException::withMessages(['peserta_id' => 'Anda belum mendapat sesi. Hubungi panitia.']);

        self::tolakBila(match (true) {
            $kini->lt($sesi['mulai']) => "Sesi {$sesi['ke']} baru dimulai {$sesi['mulai']->translatedFormat('l, d M H.i')}.",
            $kini->gt($sesi['batas_masuk']) => "Batas masuk sesi {$sesi['ke']} sudah lewat pukul {$sesi['batas_masuk']->format('H.i')}.",
            default => null,
        });
        self::pastikanToken($peserta, $input);

        // Kunci bank: sejak ini soal tidak bisa diubah, diimpor, atau dihapus.
        $bank = BankSoal::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail((int) $ujian->bank_soal_id);
        $soal = $bank->soal()->get(['id', 'bank_soal_id', 'nomor', 'jenis', 'opsi_json'])->all();
        self::tolakBila($soal === [] ? 'Soal ujian belum tersedia. Hubungi pengawas.' : null);

        if (! $bank->terkunci()) {
            BankSoal::query()->withoutGlobalScopes()->toBase()->where('id', $bank->id)->update(['dikunci_pada' => $kini]);
        }

        $kunci = Str::random(24);
        $peserta->fill([
            'status' => StatusPeserta::Mengerjakan,
            'mulai_pada' => $kini,
            'batas_pada' => $kini->copy()->addMinutes($ujian->durasi_menit)->min($sesi['selesai']),
            'urutan_soal_json' => UrutanBeku::susun(array_values($soal), $ujian->jumlah_soal_tampil, $ujian->acak_soal, $ujian->acak_opsi),
            'resume_hash' => hash('sha256', $kunci),
            'sinkron_pada' => $kini,
            'ip' => $actor->ip,
            ...($peserta->hadir_status === 'hadir' ? [] : ['hadir_status' => 'hadir', 'hadir_metode' => 'ujian', 'hadir_pada' => $kini, 'hadir_oleh' => null]),
        ])->save();
        UjianKejadian::query()->create(['ujian_peserta_id' => $peserta->id, 'jenis' => 'masuk', 'pada' => $kini]);

        return ActionResult::ok(
            data: ['resume_key' => $kunci, ...self::keadaan($peserta)],
            subject: $peserta,
            before: ['status' => StatusPeserta::Belum->value],
            after: ['status' => $peserta->status->value, 'sesi_ke' => $peserta->sesi_ke, 'batas_pada' => $peserta->batas_pada?->toDateTimeString()],
            message: 'Selamat mengerjakan.',
        );
    }

    /** @param  array<string, mixed>  $input */
    private function lanjutkan(Actor $actor, UjianPeserta $peserta, array $input): ActionResult
    {
        if (self::lewatTenggang($peserta)) {
            PenilaiSesi::tutup($peserta, 'waktu_habis');

            return ActionResult::ok(data: self::keadaan($peserta), subject: $peserta, before: ['status' => StatusPeserta::Mengerjakan->value], after: ['status' => $peserta->status->value], message: 'Waktu ujian sudah habis. Jawaban Anda sudah dikumpulkan.');
        }

        if ($peserta->perangkatDikenal($input['resume_key'] ?? null)) {
            return ActionResult::ok(data: self::keadaan($peserta));
        }

        self::pastikanToken($peserta, $input);
        $kunci = Str::random(24);
        $peserta->fill(['resume_hash' => hash('sha256', $kunci), 'ip' => $actor->ip])->save();
        UjianKejadian::query()->create(['ujian_peserta_id' => $peserta->id, 'jenis' => 'pindah_perangkat', 'pada' => now()]);

        return ActionResult::ok(data: ['resume_key' => $kunci, ...self::keadaan($peserta)], subject: $peserta, before: [], after: ['pindah_perangkat' => true], message: 'Ujian dilanjutkan di perangkat ini.');
    }

    private static function tolakBila(?string $pesan): void
    {
        if ($pesan !== null) {
            throw ValidationException::withMessages(['peserta_id' => $pesan]);
        }
    }

    /** @param  array<string, mixed>  $input */
    private static function pastikanToken(UjianPeserta $peserta, array $input): void
    {
        if ($peserta->ujian->pakai_token && ! TokenCbt::cocok($peserta->ujian, $input['token'] ?? null)) {
            throw ValidationException::withMessages(['token' => ($input['token'] ?? '') === '' ? 'Masukkan token dari pengawas.' : 'Token salah atau sudah berganti. Minta token terbaru ke pengawas.']);
        }
    }

    /** Jadwal event: wajib terdaftar dan tidak ditangguhkan. Alasan penangguhan tidak ditampilkan. */
    private static function kartuDitolak(UjianPeserta $peserta): ?string
    {
        $kartu = $peserta->pesertaEvent ?? UjianEventPeserta::query()->where('ujian_event_id', $peserta->ujian->ujian_event_id)->where('santri_id', $peserta->santri_id)->first();

        if ($kartu !== null && $peserta->ujian_event_peserta_id === null) {
            $peserta->ujian_event_peserta_id = $kartu->id;
        }

        return match (true) {
            $kartu === null => 'Anda belum terdaftar di event ujian ini. Hubungi panitia.',
            $kartu->status_kelayakan === StatusKelayakan::Ditangguhkan => 'Kepesertaan Anda perlu dikonfirmasi. Hubungi panitia ujian.',
            default => null,
        };
    }
}
