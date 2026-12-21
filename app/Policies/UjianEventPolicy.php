<?php

namespace App\Policies;

/** Akses layar Event Ujian (Tahap 12C-1). Penulisan lewat Action. */
final class UjianEventPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => 'ujian_event.view', 'create' => 'ujian_event.kelola', 'update' => 'ujian_event.kelola'];
    }
}
