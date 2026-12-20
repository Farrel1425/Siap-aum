<?php

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$tables = ['roles', 'users', 'kategori_izins', 'sektor_izins', 'jenis_izins', 'form_jenis_izins', 'berkas_jenis_izins', 'alur_jenis_izins', 'kelengkapan_jenis_izins', 'group_layanan_skms', 'layanan_skms', 'kuesioner_pertanyaans', 'kuesioner_opsis'];
$zip = new ZipArchive();
if ($zip->open($argv[1] ?? '') !== true) throw new RuntimeException('Cannot open master ZIP');
$manifest = json_decode($zip->getFromName('manifest.json'), true, 512, JSON_THROW_ON_ERROR);
if (array_keys($manifest['counts']) !== $tables || $manifest['missing_files']) throw new RuntimeException('Incomplete or unexpected master manifest');
$sql = $zip->getFromName('master-data.sql');
if (!is_string($sql) || hash('sha256', $sql) !== $manifest['sql_sha256']) throw new RuntimeException('SQL checksum mismatch');
$prefix = "-- Master data only. IDs preserved. Import into a prepared, empty master schema.\nSET NAMES utf8mb4;\nSTART TRANSACTION;\n";
if (!str_starts_with($sql, $prefix) || !str_ends_with($sql, "COMMIT;\n")) throw new RuntimeException('Unexpected SQL format');
$body = substr($sql, strlen($prefix), -strlen("COMMIT;\n"));
foreach ($tables as $table) {
    if (!Schema::hasTable($table) || substr_count($body, 'INSERT INTO `'.$table.'` ') !== $manifest['counts'][$table]) throw new RuntimeException('Schema or count mismatch: '.$table);
}
$files = [];
foreach ($manifest['files'] as $relative => $hash) {
    if (!str_starts_with($relative, 'public/') || str_contains($relative, '..') || str_contains($relative, '\\') || str_contains($relative, ':')) throw new RuntimeException('Unsafe master file path');
    $content = $zip->getFromName('storage/app/'.$relative);
    if ($content === false || hash('sha256', $content) !== $hash) throw new RuntimeException('Master file checksum mismatch');
    $destination = storage_path('app/'.$relative);
    if (file_exists($destination) && hash_file('sha256', $destination) !== $hash) throw new RuntimeException('Conflicting destination file: '.$relative);
    $files[$destination] = $content;
}

// Never replace user IDs while transactional data exists.
$emptyTables = ['permohonans', 'registrasi_reklames', 'reklames', 'form_reklames', 'form_permohonans', 'berkas_permohonans', 'alur_permohonans', 'kelengkapan_permohonans', 'validasi_forms', 'validasi_berkas', 'pembayaran_reklames', 'kuesioners', 'kuesioner_jawabans', 'log_ttes', 'chat_sessions', 'chat_messages', 'jobs', 'failed_jobs', 'otps', 'otp_faileds', 'otp_successes', 'personal_access_tokens', 'password_reset_tokens', 'activity_log'];
foreach ($emptyTables as $table) {
    if (Schema::hasTable($table) && DB::table($table)->exists()) throw new RuntimeException('STOP: production data found in '.$table.'. No database changes made.');
}
if (in_array('--check', $argv, true)) {
    echo "PASS: ZIP, checksums, master counts and empty transaction tables verified.\n";
    exit(0);
}
if (!app()->isDownForMaintenance()) throw new RuntimeException('Run artisan down before importing');
// Upload only verified master files. Existing different files are never overwritten.
foreach ($files as $destination => $content) {
    if (is_file($destination)) continue;
    if (!is_dir(dirname($destination)) && !mkdir(dirname($destination), 0755, true)) throw new RuntimeException('Cannot create master file directory');
    $handle = fopen($destination, 'x');
    if (!$handle) throw new RuntimeException('Cannot create master file');
    try {
        if (fwrite($handle, $content) !== strlen($content)) throw new RuntimeException('Incomplete master file write');
    } finally { fclose($handle); }
}
DB::beginTransaction();
try {
    foreach (array_reverse($tables) as $table) DB::table($table)->delete();
    DB::unprepared($body);
    foreach ($tables as $table) {
        if (DB::table($table)->count() !== $manifest['counts'][$table]) throw new RuntimeException('Imported row count mismatch: '.$table);
    }
    foreach (DB::select('SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL') as $fk) {
        if (!in_array($fk->TABLE_NAME, $tables, true)) continue;
        if (DB::table($fk->TABLE_NAME.' as c')->leftJoin($fk->REFERENCED_TABLE_NAME.' as p', 'c.'.$fk->COLUMN_NAME, '=', 'p.'.$fk->REFERENCED_COLUMN_NAME)->whereNotNull('c.'.$fk->COLUMN_NAME)->whereNull('p.'.$fk->REFERENCED_COLUMN_NAME)->exists()) throw new RuntimeException('Broken imported relation');
    }
    DB::commit();
} catch (Throwable $error) {
    DB::rollBack();
    throw $error;
}
// Old sessions must not authenticate as a different user after ID replacement.
foreach (glob(storage_path('framework/sessions/*')) ?: [] as $session) {
    if (is_file($session) && !unlink($session)) throw new RuntimeException('Cannot clear old sessions. Keep maintenance enabled.');
}
echo json_encode(['imported' => $manifest['counts'], 'master_files' => count($files), 'pengajuan' => DB::table('permohonans')->count()], JSON_PRETTY_PRINT).PHP_EOL;
