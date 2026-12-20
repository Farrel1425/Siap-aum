<?php

// Run from the project root: docker compose exec -T app php scripts/export-master.php
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$tables = [
    'roles', 'users', 'kategori_izins', 'sektor_izins', 'jenis_izins',
    'form_jenis_izins', 'berkas_jenis_izins', 'alur_jenis_izins',
    'kelengkapan_jenis_izins', 'group_layanan_skms', 'layanan_skms',
    'kuesioner_pertanyaans', 'kuesioner_opsis',
];
$directory = base_path('Backup/master-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)));
if (!mkdir($directory, 0700, true)) {
    throw new RuntimeException('Cannot create export directory');
}
$counts = [];
$files = [];
$missing = [];
$sql = "-- Master data only. IDs preserved. Import into a prepared, empty master schema.\nSET NAMES utf8mb4;\nSTART TRANSACTION;\n";
$pdo = DB::connection()->getPdo();
DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
DB::beginTransaction();
try {
    foreach ($tables as $table) {
        $rows = DB::table($table)->orderBy('id')->get();
        $counts[$table] = $rows->count();
        foreach ($rows as $row) {
            $values = (array) $row;
            // Existing browser sessions must not follow users to production.
            if ($table === 'users') {
                $values['remember_token'] = null;
            }
            $columns = implode(',', array_map(fn ($name) => '`'.$name.'`', array_keys($values)));
            $encoded = implode(',', array_map(fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), array_values($values)));
            $sql .= "INSERT INTO `$table` ($columns) VALUES ($encoded);\n";
            $fileColumn = match ($table) {
                'jenis_izins' => 'template_surat',
                'group_layanan_skms' => 'image_filepath',
                default => null,
            };
            if ($fileColumn && !empty($values[$fileColumn])) {
                $relative = str_replace('\\', '/', $values[$fileColumn]);
                $absolute = realpath(storage_path('app/'.$relative));
                $root = realpath(storage_path('app'));
                if (!$absolute || !$root || !str_starts_with($absolute, $root.DIRECTORY_SEPARATOR) || !is_file($absolute)) {
                    $missing[] = ['table' => $table, 'id' => $values['id'], 'path' => $relative];
                } else {
                    $files[$relative] = $absolute;
                }
            }
        }
    }
    // Check actual foreign keys without exporting any request data.
    foreach (DB::select('SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL') as $fk) {
        if (!in_array($fk->TABLE_NAME, $tables, true)) continue;
        if (!in_array($fk->REFERENCED_TABLE_NAME, $tables, true)) {
            throw new RuntimeException('Master references excluded table: '.$fk->REFERENCED_TABLE_NAME);
        }
        $orphan = DB::table($fk->TABLE_NAME.' as child')
            ->leftJoin($fk->REFERENCED_TABLE_NAME.' as parent', 'child.'.$fk->COLUMN_NAME, '=', 'parent.'.$fk->REFERENCED_COLUMN_NAME)
            ->whereNotNull('child.'.$fk->COLUMN_NAME)->whereNull('parent.'.$fk->REFERENCED_COLUMN_NAME)->exists();
        if ($orphan) throw new RuntimeException('Broken master relation: '.$fk->TABLE_NAME.'.'.$fk->COLUMN_NAME);
    }
    DB::commit();
} catch (Throwable $error) {
    DB::rollBack();
    throw $error;
}
$sql .= "COMMIT;\n";
$manifest = [
    'created_at' => gmdate('c'), 'counts' => $counts,
    'excluded' => 'All application/request/history/session/OTP/API credential tables outside the explicit master allowlist.',
    'missing_files' => $missing, 'files' => [],
    'sql_sha256' => hash('sha256', $sql),
];
$zipPath = $directory.'/master-data.zip';
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    throw new RuntimeException('Cannot create ZIP');
}
$zip->addFromString('master-data.sql', $sql);
foreach ($files as $relative => $absolute) {
    $content = file_get_contents($absolute);
    if ($content === false) throw new RuntimeException('Cannot read master file');
    $manifest['files'][$relative] = hash('sha256', $content);
    $zip->addFromString('storage/app/'.$relative, $content);
}
$zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
if (!$zip->close()) throw new RuntimeException('Cannot finish ZIP');
chmod($zipPath, 0600);
file_put_contents($directory.'/checksums.sha256', hash_file('sha256', $zipPath)."  master-data.zip\n");
echo json_encode(['directory' => $directory, 'counts' => $counts, 'file_count' => count($files), 'missing_files' => $missing], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
