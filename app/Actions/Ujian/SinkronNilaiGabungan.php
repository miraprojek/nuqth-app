<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KomponenNilai;
use App\Models\MapelKelas;
use App\Models\Ujian;
use App\Models\UjianEventPeserta;
use App\Models\UjianKelas;
use App\Models\UjianLisanGiliran;
use App\Models\UjianNilaiGabungan;
use App\Models\UjianPeserta;
use App\Models\UjianTulisHasil;
use App\Queries\Ujian\GabunganNilai;
use App\Support\Akademik\PenulisNilai;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Kirim nilai gabungan Tulis + Lisan + CBT ke lembar nilai rombel (Tahap 12C-2, D-161). Bobot & komponen nilai
 * disimpan di `pengaturan.gabung`; nilai ditulis lewat PenulisNilai sehingga lembar/rapor final tetap ditolak (mapel
 * itu dilewati dengan peringatan). Peserta "belum lengkap" tidak dikirim. Salinan disimpan di ujian_nilai_gabungan. R2.
 *
 * Input: ujian_event_id, bobot {tulis, lisan, cbt}, komponen_nilai_id? (kosong = menurut jenis event, D-167), mapel_kelas_id[]? (kosong = semua).
 */
final class SinkronNilaiGabungan extends Action
{
    use AksesEvent;

    public function __construct(private readonly PenulisNilai $penulis) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Sinkron nilai gabungan ujian';
    }

    public function permission(): string
    {
        return 'nilai.sinkron_ujian';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'bobot' => ['required', 'array'],
            'bobot.tulis' => ['required', 'integer', 'min:0', 'max:100'],
            'bobot.lisan' => ['required', 'integer', 'min:0', 'max:100'],
            'bobot.cbt' => ['required', 'integer', 'min:0', 'max:100'],
            'komponen_nilai_id' => ['nullable', 'integer', Rule::exists('komponen_nilai', 'id')],
            'mapel_kelas_id' => ['sometimes', 'array'],
            'mapel_kelas_id.*' => ['integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        $komponenId = $input['komponen_nilai_id'] ?? GabunganNilai::komponenTujuan($event);
        $komponen = $komponenId === null ? null : KomponenNilai::query()->withoutGlobalScopes()->find($komponenId);

        if ($komponen === null || $komponen->unit_id !== $event->unit_id) {
            throw ValidationException::withMessages(['komponen_nilai_id' => 'Komponen nilai bukan milik unit event.']);
        }

        $bobot = array_map('intval', array_intersect_key($input['bobot'], GabunganNilai::MODA));
        $lama = GabunganNilai::atur($event);
        $event->forceFill(['pengaturan' => array_replace($event->pengaturan ?? [], ['gabung' => [...$bobot, 'komponen_nilai_id' => $komponen->id]])])->save();

        $pilih = array_map('intval', $input['mapel_kelas_id'] ?? []);
        $kini = Carbon::now();
        $terkirim = 0;
        $peringatan = [];
        $peserta = UjianEventPeserta::query()->where('ujian_event_id', $event->id)->pluck('id', 'santri_id');
        $ujianEvent = Ujian::query()->withoutGlobalScopes()->where('ujian_event_id', $event->id)->pluck('id');

        foreach (GabunganNilai::hitung($event) as $m) {
            if ($pilih !== [] && ! in_array($m['mapel_kelas_id'], $pilih, true)) {
                continue;
            }

            $siap = array_values(array_filter($m['baris'], fn (array $b): bool => $b['gabungan'] !== null));

            if ($siap === []) {
                continue;
            }

            $mk = MapelKelas::query()->withoutGlobalScopes()->findOrFail($m['mapel_kelas_id']);

            try {
                $this->penulis->pastikanTerbuka($mk, $event->semester, 'ujian_event_id');
                $this->penulis->tulis($mk, $event->semester, array_map(fn (array $b): array => ['santri_id' => $b['santri_id'], 'komponen_nilai_id' => $komponen->id, 'angka' => $b['gabungan']], $siap));
            } catch (ValidationException $e) {
                $peringatan[] = "{$m['mapel']} {$m['kelas']}: ".collect($e->errors())->flatten()->first();

                continue;
            }

            $santri = array_column($siap, 'santri_id');
            // Peta santri → peserta (Collection biasa: only() pada Eloquent Collection menyaring id model, bukan kunci).
            $idPeserta = $peserta->only($santri)->values();

            foreach ($siap as $b) {
                UjianNilaiGabungan::query()->updateOrCreate(['ujian_event_id' => $event->id, 'santri_id' => $b['santri_id'], 'mapel_kelas_id' => $mk->id], [
                    'komponen_nilai_id' => $komponen->id, 'tulis' => $b['tulis'], 'lisan' => $b['lisan'], 'cbt' => $b['cbt'], 'gabungan' => $b['gabungan'],
                    'bobot' => array_intersect_key($bobot, array_flip($m['moda'])), 'disinkron_pada' => $kini,
                ]);
            }

            UjianTulisHasil::query()->whereIn('ujian_event_peserta_id', $idPeserta)
                ->whereHas('jadwal.kelas', fn ($q) => $q->where('mapel_kelas_id', $mk->id))->update(['dikirim_ke_nilai_pada' => $kini]);
            UjianLisanGiliran::query()->whereIn('ujian_event_peserta_id', $idPeserta)
                ->whereHas('majelis', fn ($q) => $q->where('ujian_event_id', $event->id)->whereHas('pos', fn ($p) => $p->where('mapel_id', $mk->mapel_id)))->update(['dikirim_ke_nilai_pada' => $kini]);
            UjianPeserta::query()->whereIn('santri_id', $santri)
                ->whereIn('ujian_id', UjianKelas::query()->where('mapel_kelas_id', $mk->id)->whereIn('ujian_id', $ujianEvent)->pluck('ujian_id'))
                ->update(['dikirim_ke_nilai_pada' => $kini]);
            $terkirim += count($siap);
        }

        if ($terkirim === 0 && $peringatan === []) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Belum ada nilai gabungan yang lengkap untuk dikirim.']);
        }

        return ActionResult::ok(data: ['terkirim' => $terkirim, 'ditolak' => $peringatan], subject: $event, before: ['gabung' => $lama],
            after: ['gabung' => [...$bobot, 'komponen_nilai_id' => $komponen->id], 'terkirim' => $terkirim], warnings: $peringatan,
            message: "{$terkirim} nilai gabungan dikirim ke lembar nilai.");
    }
}
