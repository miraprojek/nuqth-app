<?php

namespace App\Actions\Kinerja;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Kinerja\PegawaiAktor;
use App\Models\PortofolioPegawai;
use Illuminate\Validation\Rule;

/**
 * Portofolio pegawai (pelatihan, karya, prestasi, sertifikat, publikasi). Pegawai mengisi miliknya sendiri
 * (kinerja.mandiri); pemegang kinerja.verifikasi boleh mengisi untuk pegawai lain (SPEC §6.8). R1.
 */
final class SimpanPortofolio extends Action
{
    use MengubahModel;

    public const JENIS = ['pelatihan' => 'Pelatihan', 'karya' => 'Karya', 'prestasi' => 'Prestasi', 'sertifikat' => 'Sertifikat', 'publikasi' => 'Publikasi', 'lainnya' => 'Lainnya'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan portofolio';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->can('kinerja.verifikasi')) {
            return true;
        }
        if (! $actor->can('kinerja.mandiri')) {
            return false;
        }
        $milik = PegawaiAktor::id($actor);
        $target = isset($input['portofolio_pegawai_id'])
            ? PortofolioPegawai::query()->withoutGlobalScopes()->whereKey((int) $input['portofolio_pegawai_id'])->value('pegawai_id')
            : ($input['pegawai_id'] ?? $milik);

        return $milik !== null && (int) $target === $milik;
    }

    public function rules(array $input): array
    {
        return [
            'portofolio_pegawai_id' => ['nullable', 'integer', 'exists:portofolio_pegawai,id'],
            'pegawai_id' => ['nullable', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'jenis' => ['required', 'in:'.implode(',', array_keys(self::JENIS))],
            'judul' => ['required', 'string', 'max:191'],
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'penyelenggara' => ['nullable', 'string', 'max:150'],
            'berkas' => ['nullable', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['jenis', 'judul', 'tanggal', 'penyelenggara', 'berkas', 'keterangan']));

        if (isset($input['portofolio_pegawai_id'])) {
            $p = PortofolioPegawai::query()->findOrFail((int) $input['portofolio_pegawai_id']);
            [$before, $after] = $this->ubahModel($p, $data);

            return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: $before, after: $after, message: 'Portofolio diperbarui.');
        }

        $pegawaiId = $input['pegawai_id'] ?? PegawaiAktor::id($actor);
        if ($pegawaiId === null) {
            return ActionResult::rejected('Akun Anda belum terhubung dengan data pegawai.');
        }
        $p = PortofolioPegawai::query()->create([...$data, 'pegawai_id' => (int) $pegawaiId]);

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: [], after: ['judul' => $p->judul, 'jenis' => $p->jenis], message: 'Portofolio ditambahkan.');
    }
}
