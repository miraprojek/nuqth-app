<?php

namespace App\Mcp\Resources;

use App\Models\KalenderEvent;
use App\Models\TahunAjaran;
use App\Support\AksesUnit;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;
use Laravel\Mcp\Support\UriTemplate;

final class KalenderTahunAjaran extends SumberAgent implements HasUriTemplate
{
    protected string $name = 'kalender';

    protected string $title = 'Kalender akademik per tahun ajaran';

    protected string $description = 'Agenda kalender akademik satu tahun ajaran (id), dalam cakupan unit token.';

    public function uriTemplate(): UriTemplate
    {
        return new UriTemplate('pondok://kalender/{tahun_ajaran}');
    }

    public function handle(Request $request): Response
    {
        $ta = TahunAjaran::query()->find((int) $request->get('tahun_ajaran'));

        if ($ta === null) {
            return Response::error('Tahun ajaran tidak ditemukan atau di luar cakupan.');
        }

        $ids = AksesUnit::ids($this->konteks()->actor);
        $agenda = KalenderEvent::query()->whereDate('tanggal_mulai', '<=', $ta->selesai)->whereDate('tanggal_selesai', '>=', $ta->mulai)
            ->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('unit_id')->orWhereIn('unit_id', $ids)))
            ->orderBy('tanggal_mulai')->get();

        $baris = ["# Kalender {$ta->nama}", '', '| Mulai | Selesai | Jenis | Agenda |', '| --- | --- | --- | --- |'];

        foreach ($agenda as $e) {
            $jenis = $e->jenis->value;
            $baris[] = "| {$e->tanggal_mulai->toDateString()} | {$e->tanggal_selesai->toDateString()} | {$jenis} | ".str_replace('|', '/', $e->judul).' |';
        }

        return Response::text(implode("\n", $baris));
    }
}
