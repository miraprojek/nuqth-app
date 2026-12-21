<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusEvent;
use App\Models\TahunAjaran;
use App\Models\UjianAgenda;
use App\Models\UjianEvent;
use App\Models\UjianKepanitiaan;
use App\Models\UjianLisanPos;
use App\Models\UjianRuangEvent;
use App\Models\UjianTugas;
use App\Models\UjianTulisJadwal;
use App\Models\UjianTulisJadwalKelas;
use App\Support\Akademik\Periode;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Salin event sebagai Draf baru (Tahap 12C-2, D-149): pengaturan, rombel, ruang, agenda, panitia, jadwal tulis,
 * pos lisan, dan tugas, dengan tanggal digeser. Peserta, kursi, pengawas, naskah, rotasi, dan nilai TIDAK ikut. R1.
 *
 * Input: ujian_event_id, nama, tanggal_mulai, tahun_ajaran_id?, semester?.
 */
final class SalinEvent extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Salin event ujian';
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
        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'nama' => ['required', 'string', 'max:150'],
            'tanggal_mulai' => ['required', 'date'],
            'tahun_ajaran_id' => ['sometimes', 'nullable', 'integer', 'exists:tahun_ajaran,id'],
            'semester' => ['sometimes', 'nullable', 'integer', 'in:1,2'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $asal = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        $taId = self::id($input, 'tahun_ajaran_id') ?? $asal->tahun_ajaran_id;

        if ($taId !== $asal->tahun_ajaran_id && ! TahunAjaran::query()->withoutGlobalScopes()->whereKey($taId)->where('unit_id', $asal->unit_id)->exists()) {
            throw ValidationException::withMessages(['tahun_ajaran_id' => 'Tahun ajaran harus milik unit penyelenggara.']);
        }

        $mulai = Carbon::parse((string) $input['tanggal_mulai'])->startOfDay();
        $geser = (int) $asal->tanggal_mulai->startOfDay()->diffInDays($mulai, false);
        $hari = fn (Carbon $t): Carbon => $t->copy()->addDays($geser);

        $pengaturan = $asal->pengaturan ?? [];
        unset($pengaturan['honor']['disetujui'], $pengaturan['tulis']['benih_acak']);

        $baru = UjianEvent::query()->create([
            ...$asal->only(['unit_id', 'jenis_ujian', 'moda_utama', 'jalur', 'pola_no_peserta', 'pisah_jk', 'termasuk_minggu']),
            'tahun_ajaran_id' => $taId,
            'semester' => $input['semester'] ?? $asal->semester->value,
            'nama' => $input['nama'],
            'tanggal_mulai' => $mulai,
            'tanggal_selesai' => $hari($asal->tanggal_selesai),
            'status' => StatusEvent::Draft,
            'pengaturan' => $pengaturan === [] ? null : $pengaturan,
            'disalin_dari_id' => $asal->id,
        ]);

        // Rombel hanya ikut bila periodenya setara; tahun ajaran baru berarti rombel baru dipilih ulang.
        $rombelIkut = in_array($taId, Periode::setara($asal->tahun_ajaran_id), true);
        $peringatan = [];

        if ($rombelIkut) {
            $baru->kelas()->sync($asal->kelas()->pluck('kelas.id')->all());
        } else {
            $peringatan[] = 'Tahun ajaran berbeda: pilih rombel peserta lagi lewat Ubah event. Jadwal tulis tidak ikut disalin.';
        }

        foreach ($asal->ruang()->get() as $r) {
            UjianRuangEvent::query()->create(['ujian_event_id' => $baru->id, ...$r->only(['ruang_id', 'baris', 'kolom', 'jk_khusus', 'jk_otomatis', 'urutan'])]);
        }

        foreach (UjianAgenda::query()->where('ujian_event_id', $asal->id)->get() as $a) {
            UjianAgenda::query()->create(['ujian_event_id' => $baru->id, 'judul' => $a->judul, 'mulai' => $hari($a->mulai), 'selesai' => $hari($a->selesai),
                'pic_pegawai_id' => $a->pic_pegawai_id, 'progres' => 0, 'urutan' => $a->urutan]);
        }

        foreach (UjianKepanitiaan::query()->where('ujian_event_id', $asal->id)->get() as $p) {
            UjianKepanitiaan::query()->create(['ujian_event_id' => $baru->id, ...$p->only(['pegawai_id', 'jabatan', 'seksi', 'uraian', 'urutan'])]);
        }

        $jadwal = 0;

        if ($rombelIkut) {
            foreach (UjianTulisJadwal::query()->where('ujian_event_id', $asal->id)->with('kelas')->get() as $j) {
                $salinan = UjianTulisJadwal::query()->create(['ujian_event_id' => $baru->id, 'mapel_id' => $j->mapel_id, 'tingkat' => $j->tingkat, 'sesi_ke' => $j->sesi_ke,
                    'tanggal' => $hari($j->tanggal), 'mulai' => $hari($j->mulai), 'selesai' => $hari($j->selesai)]);
                $salinan->kelas()->createMany($j->kelas->map(fn (UjianTulisJadwalKelas $k): array => $k->only(['kelas_id', 'mapel_kelas_id']))->all());
                $jadwal++;
            }
        }

        foreach (UjianLisanPos::query()->where('ujian_event_id', $asal->id)->get() as $pos) {
            UjianLisanPos::query()->create(['ujian_event_id' => $baru->id, ...$pos->only(['mapel_id', 'jk', 'kode', 'ruang_id', 'maks_penguji', 'menit', 'per_giliran', 'ujian_lisan_template_id', 'template_json', 'urutan'])]);
        }

        foreach (UjianTugas::query()->where('ujian_event_id', $asal->id)->get() as $t) {
            $kebutuhan = [];

            foreach ($t->kebutuhan as $tgl => $n) {
                $kebutuhan[$hari(Carbon::parse((string) $tgl))->toDateString()] = $n;
            }

            UjianTugas::query()->create(['ujian_event_id' => $baru->id, 'kebutuhan' => $kebutuhan, ...$t->only(['nama', 'keterangan', 'jk', 'boleh_rangkap', 'urutan'])]);
        }

        return ActionResult::ok(
            data: ['id' => $baru->id],
            subject: $baru,
            before: [],
            after: ['disalin_dari_id' => $asal->id, 'nama' => $baru->nama, 'tanggal_mulai' => $mulai->toDateString(), 'jadwal_tulis' => $jadwal],
            warnings: $peringatan,
            message: "Event {$baru->nama} dibuat sebagai Draf dari {$asal->nama}. Peserta, kursi, pengawas, naskah, dan nilai tidak ikut disalin.",
        );
    }
}
