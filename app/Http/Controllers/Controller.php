<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    /**
     * Restringe al personal de sede (recepción / housekeeping) a operar solo registros de su propia sede.
     * El Administrador General mantiene acceso global a las tres sedes.
     */
    protected function authorizeBranchAccess(?int $branchId): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user === null || $user->hasRole('admin')) {
            return;
        }

        abort_unless(
            $branchId !== null && (int) $user->branch_id === $branchId,
            403,
            'No tienes permiso para operar registros de otra sede.'
        );
    }
}
