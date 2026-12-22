<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianTulisJadwal;
use App\Support\Ujian\PenyusunJadwalTulis;
use App\Support\Ujian\TataTulis;
use Illuminate\Validation\ValidationException;

/**
 * Susun jadwal ujian tulis otomatis berbobot kesukaran (Tahap 12C-2, D-150). Jadwal terkunci tidak digeser; CBT,
 * ujian event lain, dan majelis lisan rombel terkait dianggap terisi. Jalankan dengan dry_run untuk pratinjau. R1.
 *
 * Input: ujian_event_id, ulang? (true = susun ulang jadwal yang tidak terkunci; false = hanya isi yang belum terjadwal).
 */
final class SusunJadwalOtomatis extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Susun jadwal ujian tulis otomatis';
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
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()], 'ulang' => ['sometimes', 'boolean']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBisaDisusun($event);
        $ulang = (bool) ($input['ulang'] ?? true);

        $butir = TataTulis::butir($event);

        if ($butir === []) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Tidak ada mapel yang perlu diujikan tulis. Periksa rombel event dan pengaturan mapel.']);
        }

        $atur = TataTulis::atur($event);
        $slot = [];

        foreach (TataTulis::hari($event) as $tanggal) {
            foreach (array_keys($atur['slot']) as $i) {
                $slot[] = ['tanggal' => $tanggal, 'sesi' => $i + 1];
            }
        }

        $lama = UjianTulisJadwal::query()->where('ujian_event_id', $event->id)->get()->keyBy(fn (UjianTulisJadwal $j): string => "{$j->mapel_id}-{$j->tingkat}");
        $terkunci = $lama->filter(fn (UjianTulisJadwal $j): bool => $j->dikunci || ! $ulang)
            ->map(fn (UjianTulisJadwal $j): array => ['tanggal' => $j->tanggal->toDateString(), 'sesi' => $j->sesi_ke])->all();

        $kelasIds = array_values(array_unique(array_merge(...array_map(fn (array $b): array => array_keys($b['rombel']), array_values($butir)))));
        $tetangga = TataTulis::tetangga($kelasIds);
        $blokir = [];

        foreach (TataTulis::kegiatanLain($event, array_values(array_unique([...$kelasIds, ...array_merge([], ...array_values($tetangga))]))) as $x) {
            foreach ($slot as $s) {
                [$m, $sl] = TataTulis::waktu($event, $s['tanggal'], $s['sesi']);

                if ($m->lt($x['selesai']) && $x['mulai']->lt($sl)) {
                    $blokir[$x['kelas_id']][] = "{$s['tanggal']}|{$s['sesi']}";
                }
            }
        }

        $hasil = (new PenyusunJadwalTulis)->susun(
            array_values(array_map(fn (array $b): array => ['kunci' => $b['kunci'], 'bobot' => $b['bobot'], 'rombel' => array_keys($b['rombel'])], $butir)),
            $tetangga, $slot, $terkunci, $blokir, $atur['maks_sesi_hari'],
        );

        $rincian = [];

        foreach ($hasil['tempat'] as $kunci => $s) {
            [$mulai, $selesai] = TataTulis::waktu($event, $s['tanggal'], $s['sesi']);
            $jadwal = $lama[$kunci] ?? new UjianTulisJadwal(['ujian_event_id' => $event->id, 'mapel_id' => $butir[$kunci]['mapel_id'], 'tingkat' => $butir[$kunci]['tingkat']]);
            $jadwal->fill(['tanggal' => $s['tanggal'], 'sesi_ke' => $s['sesi'], 'mulai' => $mulai, 'selesai' => $selesai])->save();
            SimpanJadwalTulis::sinkronKelas($jadwal, $butir[$kunci]['rombel']);
            $rincian[] = ['nama' => $butir[$kunci]['nama'], 'tingkat' => $butir[$kunci]['tingkat'], 'bobot' => $butir[$kunci]['bobot'], 'tanggal' => $s['tanggal'], 'sesi' => $s['sesi']];
        }

        $gagal = array_map(fn (string $k): string => "{$butir[$k]['nama']} tingkat {$butir[$k]['tingkat']}", $hasil['gagal']);
        $yatim = $lama->keys()->diff(array_keys($butir))->map(fn (string $k): string => $lama[$k]->mapel()->value('nama').' tingkat '.$lama[$k]->tingkat)->values()->all();
        $peringatan = [
            ...($gagal === [] ? [] : ['Tidak muat (tambah hari/sesi atau longgarkan batas): '.implode(', ', $gagal).'.']),
            ...($yatim === [] ? [] : ['Jadwal ini tidak lagi sesuai rombel/mapel event dan tidak diubah: '.implode(', ', $yatim).'.']),
        ];

        return ActionResult::ok(
            data: ['ditempatkan' => count($rincian), 'terkunci' => count($terkunci), 'gagal' => $gagal, 'rincian' => $rincian],
            subject: $event,
            before: [],
            after: ['ditempatkan' => count($rincian), 'gagal' => count($gagal), 'ulang' => $ulang],
            warnings: $peringatan,
            message: count($rincian).' jadwal disusun'.($terkunci === [] ? '' : ', '.count($terkunci).' jadwal tetap').'.',
        );
    }
}
