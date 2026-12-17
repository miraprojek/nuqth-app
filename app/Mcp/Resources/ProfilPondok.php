<?php

namespace App\Mcp\Resources;

use App\Models\Unit;
use App\Support\AksesUnit;
use Laravel\Mcp\Response;

final class ProfilPondok extends SumberAgent
{
    protected string $name = 'profil';

    protected string $title = 'Profil pondok';

    protected string $uri = 'pondok://profil';

    protected string $description = 'Identitas pondok, istilah yang dipakai, dan unit dalam cakupan token.';

    public function handle(): Response
    {
        $ids = AksesUnit::ids($this->konteks()->actor);
        $unit = Unit::query()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('id')->get(['id', 'nama'])
            ->map(fn (Unit $u): string => "- {$u->nama} (unit_id {$u->id})")->implode("\n");

        return Response::text(implode("\n", [
            '# '.pengaturan('pondok.nama', 'Pondok Pesantren'),
            (string) pengaturan('pondok.tagline', ''),
            '',
            'Alamat: '.pengaturan('pondok.alamat', '-'),
            'Status: '.pengaturan('pondok.status', 'swasta'),
            '',
            '## Istilah',
            '- Peserta didik: '.istilah('santri'),
            '- Pengajar: '.istilah('ustadz'),
            '- Orang tua: '.istilah('wali'),
            '- Pimpinan: '.istilah('mudir'),
            '',
            '## Unit dalam cakupan token',
            $unit !== '' ? $unit : '- (tidak ada)',
        ]));
    }
}
