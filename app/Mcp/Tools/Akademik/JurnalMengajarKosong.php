<?php

namespace App\Mcp\Tools\Akademik;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Pegawai;
use App\Queries\HariEfektif;
use App\Queries\SesiMengajar;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;

final class JurnalMengajarKosong extends AgentTool
{
    protected string $name = 'jurnal_mengajar_kosong';

    protected string $scope = 'akademik:read';

    /** @var list<string> */
    protected array $izin = ['jurnal.view', 'jurnal.isi'];

    protected string $description = 'Sesi mengajar yang sudah lewat tanpa jurnal dalam N hari terakhir (bawaan pengaturan kinerja). Bawaan: sesi milik penanggung jawab token; pegawai lain butuh izin jurnal.view.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'pegawai_id' => $schema->integer(),
            'hari' => $schema->integer()->min(1)->max(14),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $milik = Pegawai::query()->withoutGlobalScopes()->where('user_id', $konteks->actor->userId)->value('id');
        $pegawai = $request->get('pegawai_id') !== null ? (int) $request->get('pegawai_id') : $milik;

        if ($pegawai === null) {
            return HasilTool::ok([], warnings: ['Penanggung jawab token bukan pegawai pengajar; isi pegawai_id.']);
        }

        if ($pegawai !== $milik && ! $konteks->actor->can('jurnal.view')) {
            throw new AuthorizationException;
        }

        $hariMundur = (int) ($request->get('hari') ?? max(1, (int) pengaturan('kinerja.hari_jurnal', 7)));
        $sesi = app(SesiMengajar::class);
        $hari = app(HariEfektif::class);
        $kosong = [];

        for ($i = 0; $i < $hariMundur; $i++) {
            $tanggal = Carbon::today()->subDays($i);

            foreach ($sesi->untukPegawai((int) $pegawai, $tanggal) as $s) {
                $j = $s['jadwal'];

                if ($s['digantikan'] === null && ! $s['jurnal'] && ($i > 0 || $j->jamPelajaran->selesai <= now()->format('H:i:s'))
                    && $hari->isEfektif($tanggal, $j->kelas->unit_id)) {
                    $kosong[] = ['jadwal_id' => $j->id, 'tanggal' => $tanggal->toDateString(), 'kelas' => $j->kelas->nama,
                        'mapel' => $j->mapelKelas->mapel->nama ?? null, 'jam' => substr($j->jamPelajaran->mulai, 0, 5)];
                }
            }
        }

        return HasilTool::ok($kosong, nextSteps: $kosong === [] ? [] : ['Isi dengan jurnal_mengajar_isi (jadwal_id + tanggal + materi).']);
    }
}
