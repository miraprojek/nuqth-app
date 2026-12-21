<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Action as ActionBisnis;
use App\Enums\ModaUjian;
use App\Enums\StatusEvent;
use App\Filament\Support\Aksi;
use App\Models\UjianEvent;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Sub-halaman record event ujian (Tahap 12C-2): akses mengikuti moda event, sehingga event lisan tidak menampilkan
 * jadwal per tingkat, kursi, pengawas tulis, dan naskah, dan sebaliknya.
 */
trait HalamanEvent
{
    use InteractsWithRecord;

    /** @return list<ModaUjian> moda event yang memakai halaman ini */
    abstract protected static function modaHalaman(): array;

    protected static function izinHalaman(): string
    {
        return 'ujian_event.view';
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(static::canAccess(['record' => $this->record]), 403);
    }

    public static function canAccess(array $parameters = []): bool
    {
        $event = $parameters['record'] ?? null;

        return Aksi::bisa(static::izinHalaman()) && (! $event instanceof UjianEvent || in_array($event->moda_utama, static::modaHalaman(), true));
    }

    public function getTitle(): string|Htmlable
    {
        return static::getNavigationLabel().' · '.$this->event()->nama;
    }

    protected function event(): UjianEvent
    {
        /** @var UjianEvent $e */
        $e = $this->getRecord();

        return $e;
    }

    protected function bisaSusun(): bool
    {
        return Aksi::bisa('ujian_event.kelola') && $this->event()->status->bisaDisusun();
    }

    protected function terbuka(string $izin = 'ujian_event.kelola'): bool
    {
        return Aksi::bisa($izin) && ! in_array($this->event()->status, [StatusEvent::Selesai, StatusEvent::Arsip], true);
    }

    /** @param  array<string, mixed>  $input */
    protected function kerjakan(ActionBisnis $action, array $input = []): void
    {
        Aksi::modal($action, ['ujian_event_id' => $this->event()->id, ...$input]);
        $this->event()->refresh();
    }
}
