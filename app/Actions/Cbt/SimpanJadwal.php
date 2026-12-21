<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Actions\Akademik\Ujian\AturanUjian;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisUjian;
use App\Enums\ModaUjian;
use App\Enums\ModeUjian;
use App\Enums\StatusEvent;
use App\Enums\StatusUjian;
use App\Models\BankSoal;
use App\Models\MapelKelas;
use App\Models\Ujian;
use App\Models\UjianEvent;
use App\Support\Akademik\KonteksRombel;
use App\Support\AksesKelas;
use App\Support\Cbt\JendelaSesi;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Membuat atau mengubah draf jadwal CBT: bank soal, rombel peserta (murni per rumpun, 12B), sesi bergiliran,
 * dan aturan pengerjaan. Boleh terhubung ke event `cbt`/`campuran` atau mandiri untuk latihan harian. R1.
 */
final class SimpanJadwal extends Action
{
    use AturanUjian, KelolaBank, KelolaJadwal, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan jadwal CBT';
    }

    public function permission(): string
    {
        return 'ujian.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehJadwal($actor, $input) && $this->bolehBank($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'ujian_id' => ['sometimes', 'nullable', 'integer', self::jadwalAda()],
            'ujian_event_id' => ['sometimes', 'nullable', 'integer', Rule::exists('ujian_event', 'id')->whereNull('deleted_at')],
            'bank_soal_id' => ['required', 'integer', self::bankAda()],
            'judul' => ['required', 'string', 'max:150'],
            'jenis' => ['required_without:ujian_event_id', 'nullable', Rule::enum(JenisUjian::class)],
            'kelas_ids' => ['required', 'array', 'min:1', 'max:40'],
            'kelas_ids.*' => ['integer', 'distinct'],
            'sesi' => ['required', 'array', 'min:1', 'max:'.JendelaSesi::MAKS],
            'sesi.*' => ['required', 'date', 'distinct'],
            'durasi_menit' => ['required', 'integer', 'min:5', 'max:300'],
            'batas_telat_menit' => ['sometimes', 'integer', 'min:0', 'max:120'],
            'jumlah_soal_tampil' => ['sometimes', 'integer', 'min:0', 'max:500'],
            'acak_soal' => ['sometimes', 'boolean'],
            'acak_opsi' => ['sometimes', 'boolean'],
            'pakai_token' => ['sometimes', 'boolean'],
            'token_interval_menit' => ['sometimes', 'integer', 'min:5', 'max:120'],
            'tampilkan_nilai' => ['sometimes', 'boolean'],
            'izinkan_cetak' => ['sometimes', 'boolean'],
            'max_pelanggaran' => ['sometimes', 'integer', 'min:0', 'max:50'],
            'komponen_nilai_id' => ['sometimes', 'nullable', 'integer', Rule::exists('komponen_nilai', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = isset($input['ujian_id']) ? self::jadwalTerkunci((int) $input['ujian_id']) : new Ujian;
        $baru = ! $ujian->exists;
        $baru ?: self::pastikanDraf($ujian);

        /** @var BankSoal $bank */
        $bank = self::bank($input['bank_soal_id']);
        $event = isset($input['ujian_event_id']) ? UjianEvent::query()->withoutGlobalScopes()->findOrFail($input['ujian_event_id']) : null;
        $durasi = (int) $input['durasi_menit'];
        $telat = (int) ($input['batas_telat_menit'] ?? $ujian->batas_telat_menit ?? 15);
        $sesi = array_map(fn (mixed $s): string => Carbon::parse((string) $s)->startOfMinute()->toDateTimeString(), array_values($input['sesi']));
        sort($sesi);

        if (($galat = JendelaSesi::periksa($sesi, $durasi, $telat)) !== null) {
            throw ValidationException::withMessages(['sesi' => $galat]);
        }

        $jendela = JendelaSesi::susun($sesi, $durasi, $telat);
        [, $daftar, $kolom] = $this->siapkanUjian($actor, [
            ...$input,
            'mapel_id' => $bank->mapel_id,
            'mode' => ModeUjian::Cbt->value,
            'jenis' => $event !== null ? $event->jenis->setara->value : $input['jenis'],
            'mulai' => $jendela[0]['mulai'],
            'selesai' => $jendela[count($jendela) - 1]['selesai'],
            'acak_soal' => $input['acak_soal'] ?? $ujian->acak_soal ?? true,
            'acak_opsi' => $input['acak_opsi'] ?? $ujian->acak_opsi ?? true,
            'tampilkan_nilai' => $input['tampilkan_nilai'] ?? $ujian->tampilkan_nilai ?? false,
        ]);

        foreach ($daftar as $mk) {
            KonteksRombel::pastikanMurni($mk->kelas, $bank->mapel, 'kelas_ids');
        }

        if ($event !== null) {
            self::pastikanCocokEvent($event, $daftar, $jendela);
        }

        $kelasLama = $baru ? [] : $ujian->kelas()->pluck('kelas_id')->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();
        $kelasBaru = array_map(fn (MapelKelas $mk): int => $mk->kelas_id, $daftar);
        sort($kelasBaru);

        [$before, $after] = $this->ubahModel($ujian, [
            ...$kolom,
            ...array_intersect_key($input, array_flip(['jumlah_soal_tampil', 'pakai_token', 'token_interval_menit', 'izinkan_cetak', 'max_pelanggaran'])),
            'ujian_event_id' => $event?->id,
            'bank_soal_id' => $bank->id,
            'batas_telat_menit' => $telat,
            'sesi_json' => $sesi,
            ...($baru ? ['status' => StatusUjian::Draft, 'pegawai_id' => $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId)] : []),
        ]);

        if ($kelasLama !== $kelasBaru) {
            $this->simpanRincian($ujian, $daftar, []);
            [$before['kelas_ids'], $after['kelas_ids']] = [$kelasLama, $kelasBaru];
        }

        return ActionResult::ok(
            data: ['id' => $ujian->id],
            subject: $ujian,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
            message: "Jadwal {$ujian->judul} tersimpan sebagai draf.",
        );
    }

    /**
     * @param  list<MapelKelas>  $daftar
     * @param  non-empty-list<array{ke: int, mulai: Carbon, batas_masuk: Carbon, selesai: Carbon}>  $jendela
     */
    private static function pastikanCocokEvent(UjianEvent $event, array $daftar, array $jendela): void
    {
        if (! in_array($event->moda_utama, [ModaUjian::Cbt, ModaUjian::Campuran], true)) {
            throw ValidationException::withMessages(['ujian_event_id' => "Event {$event->nama} bermoda {$event->moda_utama->getLabel()}, jadi tidak memuat jadwal CBT."]);
        }

        if (in_array($event->status, [StatusEvent::Selesai, StatusEvent::Arsip], true)) {
            throw ValidationException::withMessages(['ujian_event_id' => "Event {$event->nama} sudah {$event->status->getLabel()}."]);
        }

        $rombel = $event->kelas()->pluck('kelas.id')->all();

        foreach ($daftar as $mk) {
            if (! in_array($mk->kelas_id, $rombel, false)) {
                throw ValidationException::withMessages(['kelas_ids' => "{$mk->kelas->nama} bukan rombel peserta event {$event->nama}."]);
            }
        }

        foreach ($jendela as $j) {
            $tanggal = $j['mulai']->translatedFormat('l, d M Y');

            if ($j['mulai']->lt($event->tanggal_mulai->startOfDay()) || $j['selesai']->gt($event->tanggal_selesai->endOfDay())) {
                throw ValidationException::withMessages(['sesi' => "Sesi {$j['ke']} ({$tanggal}) di luar tanggal event {$event->nama}."]);
            }

            if (! $event->termasuk_minggu && $j['mulai']->isSunday()) {
                throw ValidationException::withMessages(['sesi' => "Sesi {$j['ke']} jatuh hari Minggu, sedangkan event ini tidak memakai hari Minggu."]);
            }
        }
    }
}
