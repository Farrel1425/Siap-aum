<?php

namespace Database\Seeders;

use App\Models\ReklameLt10Config;
use App\Models\Role;
use App\Models\User;
use App\Services\ReklameLt10Definition;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ReklameLt10VerifikatorSeeder extends Seeder
{
    public function run(): void
    {
        $credentials = DB::transaction(function () {
            $role = Role::where('nama', 'Verifikator')->firstOrFail();
            $config = ReklameLt10Config::whereHas('jenisIzin', fn ($q) => $q
                ->where('nama', 'Izin Reklame Permanen Ukuran < 10 m²'))->lockForUpdate()->firstOrFail();
            $assignments = $config->assignments ?? [];
            $credentials = [];
            foreach (ReklameLt10Definition::SLOTS as $slot => $label) {
                $email = 'reklame.'.$slot.'@example.test';
                $user = User::where('email', $email)->first();
                if ($user && $user->role_id !== $role->id) {
                    throw new RuntimeException('Email '.$email.' sudah dipakai oleh role lain.');
                }
                if (! $user) {
                    $password = Str::password(20);
                    $user = User::create([
                        'name' => $label.' Reklame < 10 m²', 'email' => $email,
                        'role_id' => $role->id, 'password' => $password,
                        'is_filled_data_register' => true,
                    ]);
                    $credentials[] = [$label, $email, $password];
                }
                // Preserve officers already assigned to running or configured workflows.
                if (empty($assignments[$slot])) {
                    $assignments[$slot] = $user->id;
                }
            }
            $config->update(['assignments' => $assignments]);

            return $credentials;
        });
        if ($credentials) {
            $this->command?->table(['Petugas', 'Email', 'Password awal'], $credentials);
        } else {
            $this->command?->info('Seluruh akun sudah ada. Password dan penugasan tetap.');
        }
        $this->command?->info('Akun pengujian dibuat. Status aktif alur tetap; isi sektor dan NIK asli penandatangan melalui admin sebelum digunakan.');
    }
}
