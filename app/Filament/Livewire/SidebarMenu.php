<?php

namespace App\Filament\Livewire;

use Filament\Livewire\Sidebar;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\View\View;

/** Sidebar Filament dengan tampilan rel + panel menu berkelompok (D-230). Hanya view-nya yang diganti. */
class SidebarMenu extends Sidebar
{
    #[Unexposed]
    public function render(): View
    {
        return view('filament.shell.sidebar');
    }
}
