<?php

namespace App\Livewire\Potensi;

use App\Agent\Actor;
use App\Models\User;
use App\Queries\Potensi\AngketSaya;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Daftar angket pengamatan guru: santri di kelas yang diampu atau diwalikan, akses lewat penugasan (Tahap 12E-1). */
#[Layout('layouts.tugas')]
#[Title('Angket Pengamatan')]
final class DaftarAngketGuru extends Component
{
    public function render(): View
    {
        return view('livewire.potensi.daftar-guru', ['daftar' => AngketSaya::staf(Actor::fromUser(User::query()->findOrFail(auth()->id()))), 'nama' => auth()->user()?->name]);
    }
}
