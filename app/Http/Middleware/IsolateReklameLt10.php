<?php

namespace App\Http\Middleware;

use App\Models\JenisIzin;
use App\Models\Permohonan;
use Closure;
use Illuminate\Http\Request;

class IsolateReklameLt10
{
    public function handle(Request $request, Closure $next)
    {
        $jenis = $request->route('jenis_izin');
        if ($jenis) {
            $jenis = $jenis instanceof JenisIzin ? $jenis : JenisIzin::find($jenis);
            if ($jenis?->lt10Config) {
                abort_unless($request->isMethod('GET'), 409, 'Gunakan formulir alur reklame yang sesuai.');

                return redirect()->route('reklame-lt10.create', $jenis);
            }
        }
        $id = $request->route('permohonan') ?? $request->route('id');
        if ($id) {
            $p = $id instanceof Permohonan ? $id : Permohonan::find($id);
            if ($p?->lt10Workflow) {
                abort_unless($p->lt10Workflow->canView($request->user()), 403);
                abort_unless($request->isMethod('GET'), 409, 'Pengajuan ini memakai alur khusus reklame.');

                return redirect()->route('reklame-lt10.show', $p->lt10Workflow);
            }
        }

        return $next($request);
    }
}
