<?php

namespace App\Mcp\Tools\Sistem;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\KbArtikel;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Support\AksesKelas;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class CariGlobal extends AgentTool
{
    protected string $name = 'cari_global';

    protected string $scope = 'dashboard:read';

    protected string $description = 'Pencarian lintas data (santri, kelas, pegawai, artikel bantuan) — hanya entitas yang boleh dilihat penanggung jawab token dan skopnya. Hasil berupa rujukan id + nama untuk dipakai tool lain.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()->min(2)->max(80)->required()->description('Kata kunci (nama, NIS, judul).'),
            'limit' => $schema->integer()->min(1)->max(10)->description('Per jenis (bawaan 5).'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $request->validate(['q' => ['required', 'string', 'min:2', 'max:80']]);
        $q = trim((string) $request->get('q'));
        $n = $this->batas($request, 5, 10);
        $a = $konteks->actor;
        $hasil = [];

        if ($konteks->punyaSkop('santri:read') && ($a->can('santri.view') || $a->can('santri.view_kelas'))) {
            $kelas = AksesKelas::ids($a);
            $hasil['santri'] = Santri::query()->when($kelas !== null, fn ($w) => $w->whereIn('kelas_id', $kelas))
                ->where(fn ($w) => $w->where('nama', 'like', "%{$q}%")->orWhere('nis', $q))->limit($n)->get(['id', 'nama', 'nis', 'kelas_id', 'status'])
                ->map(fn (Santri $s): array => ['id' => $s->id, 'nama' => $s->nama, 'nis' => $s->nis, 'status' => $s->status->value])->all();
        }

        if (($konteks->punyaSkop('akademik:read') || $konteks->punyaSkop('santri:read')) && $a->can('kelas.view')) {
            $hasil['kelas'] = Kelas::query()->where('nama', 'like', "%{$q}%")->limit($n)->get(['id', 'nama'])->map(fn (Kelas $k): array => ['id' => $k->id, 'nama' => $k->nama])->all();
        }

        if ($konteks->punyaSkop('kepegawaian:read') && $a->can('pegawai.view')) {
            $hasil['pegawai'] = Pegawai::query()->whereHas('user', fn ($w) => $w->where('name', 'like', "%{$q}%"))->with('user')->limit($n)->get()
                ->map(fn (Pegawai $p): array => ['id' => $p->id, 'nama' => (string) $p->user->name])->all();
        }

        $hasil['artikel_bantuan'] = KbArtikel::query()->where('terbit', true)->where(fn ($w) => $w->where('judul', 'like', "%{$q}%")->orWhere('isi', 'like', "%{$q}%"))
            ->limit($n)->get(['id', 'judul', 'slug'])->map(fn (KbArtikel $k): array => ['id' => $k->id, 'judul' => $k->judul, 'slug' => $k->slug])->all();

        return HasilTool::ok($hasil);
    }
}
