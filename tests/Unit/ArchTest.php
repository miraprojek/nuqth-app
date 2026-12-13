<?php

use App\Actions\Action;

arch('semua class di app/Actions adalah turunan Action')
    ->expect('App\Actions')
    ->classes()
    ->toExtend(Action::class)
    ->ignoring(Action::class);

arch('Action konkret bersifat final')
    ->expect('App\Actions\Sistem')
    ->toBeFinal();

arch('tidak ada fungsi debug yang tertinggal')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('model audit hanya ditulis oleh AuditLogger')
    ->expect('App\Models\AuditLog')
    ->toOnlyBeUsedIn([
        'App\Agent\AuditLogger',
        'App\Filament\Resources\AuditLogs',
    ]);
