<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusLayanan;
use App\Filament\Resources\SuratResmi\SuratResmiResource;
use App\Models\SuratKeluar;
use App\Models\Unit;
use App\Support\Surat\AksesSurat;
use Illuminate\Database\Eloquent\Builder;

/** Surat resmi yang bisa disahkan pengguna ini; ajuan dan buatannya sendiri tidak dihitung (D-226). */
final class SuratMenungguPengesahan extends CheckerKueri
{
    public function key(): string
    {
        return 'surat_pengesahan';
    }

    public function title(): string
    {
        return 'Surat menunggu pengesahan';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['surat_resmi.sahkan'];
    }

    public function berlakuUntuk(Actor $actor): bool
    {
        return parent::berlakuUntuk($actor) || ($actor->userId !== null && Unit::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('kepala_user_id', $actor->userId)->exists());
    }

    public function roles(): array
    {
        return ['mudir'];
    }

    public function pemicu(): array
    {
        return ['surat.'];
    }

    public function url(): string
    {
        return SuratResmiResource::getUrl();
    }

    /** @return Builder<SuratKeluar> */
    protected function kueri(Actor $actor): Builder
    {
        $q = AksesSurat::resmi($actor)->where('status', StatusLayanan::Diajukan->value);

        // Tanpa izin sahkan, hanya surat unit yang ia pimpin.
        if (! $actor->can('surat_resmi.sahkan')) {
            $q->whereIn('unit_id', Unit::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('kepala_user_id', $actor->userId)->select('id'));
        }

        return $q->where(fn (Builder $q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $actor->userId))->where('diajukan_oleh', '!=', $actor->userId);
    }
}
