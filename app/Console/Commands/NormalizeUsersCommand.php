<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NormalizeUsersCommand extends Command
{
    protected $signature = 'sso:normalize-users
        {--fix : Normalisasi NIK (trim spasi, string kosong → NULL)}
        {--clear-duplicates : Kosongkan NIK duplikat (pertahankan id terkecil, sisanya → NULL)}';

    protected $description = 'Audit & normalisasi data user untuk persiapan unique index NIK dan sinkronisasi';

    public function handle(): int
    {
        $fix = (bool) $this->option('fix');
        $clearDuplicates = (bool) $this->option('clear-duplicates');

        $emptyNik = [];
        $duplicateNikGroups = [];
        $missingUsername = [];
        $duplicateUsername = [];
        $duplicateEmail = [];
        $invalidRole = [];
        $danglingUnit = [];

        $roleIds = DB::table('roles')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $unitIds = DB::table('organization_units')->pluck('id')->map(fn ($v) => (int) $v)->all();

        DB::table('users')->orderBy('id')->chunkById(500, function ($rows) use (
            &$emptyNik,
            &$duplicateNikGroups,
            &$missingUsername,
            &$duplicateUsername,
            &$duplicateEmail,
            &$invalidRole,
            &$danglingUnit,
            $roleIds,
            $unitIds,
            $fix
        ) {
            foreach ($rows as $row) {
                $rawNik = $row->nik;
                $trimmedNik = $rawNik === null ? null : trim((string) $rawNik);

                if ($trimmedNik === '') {
                    $emptyNik[] = $row->id;

                    if ($fix && $rawNik !== null) {
                        DB::table('users')->where('id', $row->id)->update(['nik' => null]);
                    }
                } elseif ($trimmedNik !== $rawNik) {
                    if ($fix) {
                        DB::table('users')->where('id', $row->id)->update(['nik' => $trimmedNik]);
                    }
                    $duplicateNikGroups[$trimmedNik][] = $row->id;
                } else {
                    $duplicateNikGroups[$trimmedNik][] = $row->id;
                }

                if (trim((string) $row->username) === '') {
                    $missingUsername[] = $row->id;
                } else {
                    $duplicateUsername[strtolower(trim((string) $row->username))][] = $row->id;
                }

                if (trim((string) $row->email) === '') {
                    $duplicateEmail['(kosong)'][] = $row->id;
                } else {
                    $duplicateEmail[strtolower(trim((string) $row->email))][] = $row->id;
                }

                if ($row->role_id !== null && ! in_array((int) $row->role_id, $roleIds, true)) {
                    $invalidRole[] = $row->id;
                }

                if ($row->organization_unit_id !== null && ! in_array((int) $row->organization_unit_id, $unitIds, true)) {
                    $danglingUnit[] = $row->id;
                }
            }
        });

        // Duplikat NIK: grup dengan >1 user (NIK non-kosong)
        $nikDuplicates = array_filter(
            array_map(fn ($ids) => array_values(array_unique($ids)), $duplicateNikGroups),
            fn ($ids) => count($ids) > 1
        );

        // Bersihkan grup yang hanya berasal dari trim (bila --fix, nilainya sudah disamakan)
        $rawDupNik = DB::table('users')
            ->whereNotNull('nik')
            ->where('nik', '!=', '')
            ->get(['id', 'nik'])
            ->groupBy(fn ($r) => trim((string) $r->nik))
            ->filter(fn ($rows) => $rows->count() > 1);

        $dupUsername = array_filter($duplicateUsername, fn ($ids) => count($ids) > 1);
        $dupEmail = array_filter($duplicateEmail, fn ($ids) => count($ids) > 1);

        $this->components->info('Laporan Audit Data User');
        $this->line('  NIK kosong/spasi      : '.count($emptyNik).($emptyNik ? ' (id: '.implode(', ', array_slice($emptyNik, 0, 20)).(count($emptyNik) > 20 ? ', ...' : '').')' : ''));
        $this->line('  Grup NIK duplikat     : '.$rawDupNik->count());
        foreach ($rawDupNik as $nik => $rows) {
            $this->line("    - NIK {$nik}: id ".$rows->pluck('id')->implode(', '));
        }
        $this->line('  Username kosong       : '.count($missingUsername));
        $this->line('  Grup username duplikat: '.count($dupUsername));
        foreach ($dupUsername as $name => $ids) {
            $this->line("    - {$name}: id ".implode(', ', $ids));
        }
        $this->line('  Grup email duplikat   : '.count($dupEmail));
        foreach ($dupEmail as $email => $ids) {
            $this->line("    - {$email}: id ".implode(', ', $ids));
        }
        $this->line('  role_id tidak valid   : '.count($invalidRole).($invalidRole ? ' (id: '.implode(', ', array_slice($invalidRole, 0, 20)).')' : ''));
        $this->line('  unit_id menggantung   : '.count($danglingUnit).($danglingUnit ? ' (id: '.implode(', ', array_slice($danglingUnit, 0, 20)).')' : ''));

        if ($fix) {
            $this->components->info('Normalisasi NIK kosong → NULL selesai.');
        }

        if ($clearDuplicates) {
            if ($rawDupNik->isEmpty()) {
                $this->components->info('Tidak ada NIK duplikat untuk dibersihkan.');
            } else {
                $cleared = 0;

                foreach ($rawDupNik as $nik => $rows) {
                    $ids = $rows->pluck('id')->sort()->values()->all();
                    array_shift($ids); // pertahankan id terkecil

                    foreach ($ids as $id) {
                        DB::table('users')->where('id', $id)->update(['nik' => null]);
                        $cleared++;
                    }
                }

                $this->components->info("{$cleared} NIK duplikat dikosongkan (diset NULL).");
            }
        } elseif ($rawDupNik->isNotEmpty()) {
            $this->components->warn('NIK duplikat ditemukan. Putuskan manual atau jalankan ulang dengan --clear-duplicates (mempertahankan id terkecil).');
        }

        if (! $fix) {
            $this->components->warn('Mode laporan (read-only). Jalankan dengan --fix untuk normalisasi NIK kosong → NULL.');
        }

        return self::SUCCESS;
    }
}
