<?php

namespace App\Actions\Potensi\Hasil;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\RespondenPotensi;
use App\Enums\StatusLembarPotensi;
use App\Enums\StatusSesiPotensi;
use App\Models\DokumenVerifikasi;
use App\Models\PotensiLembar;
use App\Models\PotensiSesi;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\HitungPotensi;
use App\Support\Potensi\PengolahHasil;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Impor jawaban KM dari aplikasi lama ke satu sesi. Butir kosong dihitung Tidak (`kosongTidak`), dan kode verifikasi lama bisa dipertahankan. "Periksa dulu" = dry_run. R2. */
final class ImporHasilKmLama extends Action
{
    use CakupanUnit;

    public const MAKS_BARIS = 500;

    public function __construct(private readonly PengolahHasil $pengolah) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Impor hasil KM lama';
    }

    public function permission(): string
    {
        return 'potensi.sesi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, PotensiSesi::class, self::id($input, 'sesi_id'));
    }

    public function rules(array $input): array
    {
        return [
            'sesi_id' => ['required', 'integer', Rule::exists('potensi_sesi', 'id')->whereNull('deleted_at')],
            'baris' => ['required', 'array', 'min:1', 'max:'.self::MAKS_BARIS],
            'baris.*.nis' => ['required', 'string', 'max:30'],
            'baris.*.jawaban' => ['required'],
            'baris.*.tanggal' => ['nullable', 'date', 'before_or_equal:today'],
            'baris.*.kode' => ['nullable', 'string', 'max:20'],
            'pertahankan_kode' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $sesi = PotensiSesi::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['sesi_id']);

        if ($sesi->status === StatusSesiPotensi::Draft || $sesi->responden !== RespondenPotensi::Santri || $sesi->instrumen->jenis_analisis !== 'KM') {
            throw ValidationException::withMessages(['sesi_id' => 'Pilih sesi KM (diisi '.istilah('santri').') yang sudah aktif atau ditutup.']);
        }

        $peserta = $sesi->peserta()->keyBy('nis');
        $urutan = $sesi->instrumen->butirPakai()->pluck('kode_butir')->all();
        $laporan = [];
        $disimpan = 0;

        foreach (array_values($input['baris']) as $i => $b) {
            $galat = fn (string $pesan): array => ['baris' => $i + 2, 'nis' => $b['nis'], 'status' => 'galat', 'pesan' => $pesan];
            $santri = $peserta->get(trim($b['nis']));

            if ($santri === null) {
                $laporan[] = $galat('NIS bukan peserta sesi ini.');

                continue;
            }

            $nilai = is_array($b['jawaban']) ? array_values($b['jawaban']) : mb_str_split((string) $b['jawaban']);

            if (count($nilai) !== count($urutan)) {
                $laporan[] = $galat('Jumlah jawaban '.count($nilai).', seharusnya '.count($urutan).'.');

                continue;
            }

            $kode = ($input['pertahankan_kode'] ?? false) ? strtoupper(trim((string) ($b['kode'] ?? ''))) : '';

            if ($kode !== '' && (! VerifikasiDokumenService::legacy($kode) || DokumenVerifikasi::query()->withoutGlobalScopes()->withTrashed()->where('kode', $kode)->exists())) {
                $laporan[] = $galat("Kode {$kode} salah format atau sudah dipakai.");

                continue;
            }

            $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->firstOrNew(['slot' => PotensiLembar::buatSlot($sesi->id, $santri->id, $sesi->responden, null)]);

            if ($lembar->exists) {
                $laporan[] = ['baris' => $i + 2, 'nis' => $b['nis'], 'status' => 'dilewati', 'pesan' => 'Sudah punya lembar di sesi ini.'];

                continue;
            }

            $jawaban = array_filter(array_combine($urutan, array_map(fn (mixed $v): ?int => ($ya = HitungPotensi::normalisasi($v)) === null ? null : (int) $ya, $nilai)), fn (?int $v): bool => $v !== null);
            $lembar->fill([
                'unit_id' => $sesi->unit_id, 'sesi_id' => $sesi->id, 'santri_id' => $santri->id, 'kelas_id' => AksesPotensi::kelasBeku($sesi, $santri), 'responden' => $sesi->responden,
                'jawaban' => $jawaban, 'urutan' => $urutan, 'progres' => 100, 'selesai_at' => isset($b['tanggal']) ? Carbon::parse($b['tanggal']) : now(),
                'status' => StatusLembarPotensi::Selesai, 'sumber' => 'IMPOR',
            ])->save();
            $hasil = $this->pengolah->simpan($lembar, $actor->userId, $kode === '' ? null : $kode);
            $laporan[] = ['baris' => $i + 2, 'nis' => $b['nis'], 'status' => 'valid', 'pesan' => 'Dominan: '.implode(' ', $hasil->dominan)];
            $disimpan++;
        }

        return ActionResult::ok(data: ['disimpan' => $disimpan, 'laporan' => $laporan], subject: $disimpan > 0 ? $sesi : null, before: [], after: $disimpan > 0 ? ['disimpan' => $disimpan, 'baris' => count($laporan)] : [],
            message: "{$disimpan} dari ".count($laporan).' baris sah.');
    }
}
