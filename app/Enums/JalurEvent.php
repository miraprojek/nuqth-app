<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jalur rombel peserta event ujian (Tahap 12C-1). */
enum JalurEvent: string implements HasLabel
{
    case PondokTmi = 'pondok_tmi';
    case Formal = 'formal';
    case Keduanya = 'keduanya';

    public function getLabel(): string
    {
        return $this->tipe()?->getLabel() ?? 'Pondok & formal';
    }

    public function tipe(): ?TipeRombel
    {
        return TipeRombel::tryFrom($this->value);
    }
}
