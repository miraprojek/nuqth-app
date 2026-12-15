<?php

namespace App\Integrations\Ai;

/** Penyedia model bahasa. Mengembalikan null bila gagal (gateway beralih ke cadangan/KB). */
interface PenyediaAi
{
    public function nama(): string;

    public function jawab(string $sistem, string $pertanyaan): ?string;
}
