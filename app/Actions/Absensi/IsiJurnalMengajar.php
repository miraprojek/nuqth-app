<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiran;
use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Ketercapaian;
use App\Enums\Semester;
use App\Enums\StatusRencanaAjar;
use App\Models\Jadwal;
use App\Models\JurnalMengajar;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\RencanaAjar;
use App\Models\SilabusButir;
use App\Models\TahunAjaran;
use App\Queries\Kurikulum\PetaSilabus;
use App\Queries\SesiMengajar;
use App\Support\Akademik\StempelFoto;
use App\Support\Wajah\FotoBukti;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Jurnal mengajar per sesi: materi & catatan (SPEC §6.4). R1. Jurnal yang sudah diverifikasi terkunci.
 *
 * Input: jadwal_id, tanggal (hari ini; sistem boleh lampau), materi, catatan?, pegawai_id? (hanya staf/sistem).
 * Tahap 12B (D-142): butir_ids? + ketercapaian? (butir silabus rombel ini), rencana_ajar_id? (sudah disetujui),
 * foto? (data URI) + latitude?/longitude?/akurasi?. Rombel, guru, jam, dan teks stempel ditentukan server.
 * Kunci opsional yang tidak dikirim tidak mengubah isi jurnal yang sudah ada.
 */
final class IsiJurnalMengajar extends Action
{
    use MencatatKehadiran, MengubahModel;

    public function __construct(private readonly SesiMengajar $sesi, private readonly PetaSilabus $silabus) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Isi jurnal mengajar';
    }

    public function permission(): string
    {
        return 'jurnal.isi';
    }

    public function prepare(array $input): array
    {
        $input['tanggal'] ??= CarbonImmutable::today()->toDateString();
        $butir = $input['butir_ids'] ?? null;

        // Materi kosong: ringkas dari butir silabus yang dipilih.
        if (trim((string) (is_scalar($input['materi'] ?? null) ? $input['materi'] : '')) === '' && is_array($butir) && $butir !== []) {
            $input['materi'] = Str::limit(SilabusButir::query()->whereKey(array_filter($butir, is_numeric(...)))->orderBy('semester')->orderBy('urutan')->pluck('materi')->implode(' · '), 490);
        }

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehSesi($actor, Jadwal::query()->withoutGlobalScopes()->find(self::id($input, 'jadwal_id')), self::tanggalInput($input));
    }

    public function rules(array $input): array
    {
        return [
            'jadwal_id' => ['required', 'integer', 'exists:jadwal,id'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'materi' => ['required', 'string', 'min:3', 'max:500'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'pegawai_id' => ['nullable', 'integer', 'exists:pegawai,id'],
            'rencana_ajar_id' => ['sometimes', 'nullable', 'integer'],
            'butir_ids' => ['sometimes', 'array', 'max:60'],
            'butir_ids.*' => ['integer', 'distinct'],
            'ketercapaian' => ['sometimes', 'nullable', 'required_with:butir_ids', Rule::enum(Ketercapaian::class)],
            'foto' => ['sometimes', 'nullable', 'string', 'max:'.(int) ceil(FotoBukti::MAKS_BYTE * 1.4)],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'akurasi' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = Jadwal::query()->withoutGlobalScopes()->findOrFail((int) $input['jadwal_id']);
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($jadwal->kelas_id);
        $tanggal = CarbonImmutable::parse((string) $input['tanggal']);

        $this->pastikanHariIni($actor, $tanggal);
        $this->pastikanHariJadwal($jadwal, $tanggal);
        $this->pastikanHariEfektif($tanggal, $kelas->unit_id);

        $penugasan = $this->sesi->penugasan($jadwal, $tanggal);
        $pegawaiId = $this->pengajar($actor, $jadwal, $tanggal, self::id($input, 'pegawai_id'));
        $semester = TahunAjaran::query()->withoutGlobalScopes()->findOrFail($kelas->tahun_ajaran_id)->semester_aktif;

        $jurnal = JurnalMengajar::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('jadwal_id', $jadwal->id)->whereDate('tanggal', $tanggal->toDateString())->first();

        if ($jurnal?->sudahDiverifikasi()) {
            throw ValidationException::withMessages(['materi' => 'Jurnal sudah diverifikasi dan tidak dapat diubah.']);
        }

        $data = [
            'jadwal_id' => $jadwal->id,
            'kelas_id' => $kelas->id,
            'tanggal' => $tanggal->toDateString(),
            'pegawai_id' => $pegawaiId,
            'penugasan_pengganti_id' => $penugasan !== null && $penugasan->pegawai_pengganti_id === $pegawaiId ? $penugasan->id : null,
            'materi' => trim((string) $input['materi']),
            'catatan' => ($input['catatan'] ?? null) ?: null,
            'rombel_label' => self::labelRombel($kelas),
            'semester' => $jurnal->semester ?? $semester,
            ...$this->capaian($input, $jadwal, $semester),
            ...$this->foto($input, $kelas, $pegawaiId, $jurnal?->foto),
        ];
        $butir = array_key_exists('butir_ids', $input) ? $this->butirSah($input['butir_ids'], $kelas, $jadwal, $semester) : null;

        if ($jurnal === null) {
            $jurnal = JurnalMengajar::query()->create([...$data, 'kanal' => $actor->channel->value]);
            $jurnal->butir()->sync($butir ?? []);

            return ActionResult::ok(
                data: ['id' => $jurnal->id],
                subject: $jurnal,
                before: [],
                after: [...$this->nilaiModel($jurnal, JurnalMengajar::KOLOM), ...($butir === null || $butir === [] ? [] : ['butir_ids' => $butir])],
                message: 'Jurnal mengajar tersimpan.',
            );
        }

        [$before, $after] = $this->ubahModel($jurnal, $data);

        if ($butir !== null) {
            $lama = DB::table('jurnal_mengajar_butir')->where('jurnal_mengajar_id', $jurnal->id)->orderBy('silabus_butir_id')->pluck('silabus_butir_id')->map(fn (mixed $id): int => (int) $id)->all();

            if ($lama !== $butir) {
                $jurnal->butir()->sync($butir);
                $before['butir_ids'] = $lama;
                $after['butir_ids'] = $butir;
            }
        }

        return ActionResult::ok(
            data: ['id' => $jurnal->id],
            subject: $after === [] ? null : $jurnal,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
            message: 'Jurnal mengajar tersimpan.',
        );
    }

    /** Label rombel yang dikunci di jurnal & stempel foto. */
    public static function labelRombel(Kelas $kelas): string
    {
        $kelas->loadMissing(['unit' => fn ($q) => $q->withoutGlobalScopes()]);

        return "{$kelas->nama} — {$kelas->unit->kode}";
    }

    /** Yang mengajar: pilihan staf, pegawai pengisi (ustadz), atau pengganti/pengampu slot ini. */
    public function pengajar(Actor $actor, Jadwal $jadwal, CarbonImmutable $tanggal, ?int $pilihan = null): ?int
    {
        if ($pilihan !== null && $this->aksesSeluruhUnit($actor)) {
            return $pilihan;
        }

        $sendiri = $this->pegawaiActor($actor);

        if ($sendiri !== null && $this->sesi->boleh($sendiri, $jadwal, $tanggal)) {
            return $sendiri;
        }

        $pengampu = $jadwal->mapelKelas()->withoutGlobalScopes()->value('pegawai_id');

        return $this->sesi->penugasan($jadwal, $tanggal)->pegawai_pengganti_id ?? (is_numeric($pengampu) ? (int) $pengampu : null);
    }

    /**
     * Rencana ajar & ketercapaian; hanya kunci yang dikirim yang diubah.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function capaian(array $input, Jadwal $jadwal, Semester $semester): array
    {
        $data = [];

        if (array_key_exists('rencana_ajar_id', $input)) {
            $id = self::id($input, 'rencana_ajar_id');

            if ($id !== null && ! RencanaAjar::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereKey($id)->where('mapel_kelas_id', $jadwal->mapel_kelas_id)
                ->where('semester', $semester->value)->where('status', StatusRencanaAjar::Disetujui->value)->exists()) {
                throw ValidationException::withMessages(['rencana_ajar_id' => 'Rencana ajar harus milik mapel dan rombel ini, semester berjalan, dan sudah disetujui.']);
            }

            $data['rencana_ajar_id'] = $id;
        }

        if (array_key_exists('ketercapaian', $input)) {
            $data['ketercapaian'] = $input['ketercapaian'] ?: null;
        }

        return $data;
    }

    /**
     * Butir harus termasuk silabus yang berlaku untuk rombel, mapel, dan semester ini.
     *
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function butirSah(array $ids, Kelas $kelas, Jadwal $jadwal, Semester $semester): array
    {
        $ids = array_values(array_map(intval(...), $ids));
        sort($ids);

        if ($ids === []) {
            return [];
        }

        $mapelId = (int) $jadwal->mapelKelas()->withoutGlobalScopes()->value('mapel_id');

        if (array_diff($ids, $this->silabus->untukKelas($kelas, $mapelId, $semester)['butir']->modelKeys()) !== []) {
            throw ValidationException::withMessages(['butir_ids' => "Ada butir silabus yang bukan materi {$kelas->nama} semester {$semester->getLabel()}."]);
        }

        return $ids;
    }

    /**
     * Foto kelas berstempel. Tanpa foto baru, foto & lokasi lama dibiarkan.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function foto(array $input, Kelas $kelas, ?int $pegawaiId, ?string $lama): array
    {
        if (($input['foto'] ?? null) === null) {
            return [];
        }

        $waktu = CarbonImmutable::now();
        $lat = isset($input['latitude']) ? round((float) $input['latitude'], 7) : null;
        $lng = isset($input['longitude']) ? round((float) $input['longitude'], 7) : null;
        $akurasi = $lat !== null && isset($input['akurasi']) ? (int) round((float) $input['akurasi']) : null;
        $guru = $pegawaiId === null ? null : Pegawai::query()->withoutGlobalScopes()->with('user')->find($pegawaiId);
        $isi = FotoBukti::dekode($input['foto']);
        $berstempel = $isi === null ? null : StempelFoto::terapkan($isi, StempelFoto::baris($waktu, $lat, $lng, $akurasi, $guru?->nama() ?? '—', self::labelRombel($kelas)));

        if ($berstempel === null) {
            throw ValidationException::withMessages(['foto' => 'Foto tidak dapat dibaca. Kirim gambar JPG, PNG, atau WebP maksimal 600 KB.']);
        }

        if ($lama !== null) {
            DB::afterCommit(fn () => Storage::disk(FotoBukti::DISK)->delete($lama));
        }

        return [
            'foto' => FotoBukti::simpanSetelahCommit($berstempel, FotoBukti::FOLDER_JURNAL),
            'foto_waktu' => $waktu->toDateTimeString(),
            'latitude' => $lat,
            'longitude' => $lng,
            'akurasi_m' => $akurasi,
            'jarak_m' => StempelFoto::jarak($lat, $lng)['jarak_m'] ?? null,
        ];
    }
}
