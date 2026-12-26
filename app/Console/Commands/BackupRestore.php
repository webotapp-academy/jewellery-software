<?php

namespace App\Console\Commands;

use App\Services\FullBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/** Restores into an empty or new database only, so it can never overwrite live data. */
class BackupRestore extends Command
{
    protected $signature = 'backup:restore {file} {database : New or empty database} {--files= : Also unpack photos and logo into this new folder}
                            {--mysql=C:\xampp\mysql\bin\mysql.exe : mysql program}';
    protected $description = 'Restore a locked backup into a new or empty database and compare it with the backup';

    public function handle(): int
    {
        $name = $this->argument('database');
        if (!preg_match('/^[A-Za-z0-9_]{1,60}$/', $name)) {
            $this->error('Use only letters, numbers and _ in the database name.');

            return self::FAILURE;
        }
        $out = $this->option('files');
        if ($out && File::exists($out)) {
            $this->error("{$out} already exists. Give a new folder.");

            return self::FAILURE;
        }
        if (DB::selectOne('select count(*) as n from information_schema.tables where table_schema = ?', [$name])->n > 0) {
            $this->error("Database {$name} already has data. Nothing was changed.");

            return self::FAILURE;
        }

        $password = getenv('JEWEL_BACKUP_PASSWORD') ?: (string) $this->secret('Backup password');
        $tmp = storage_path('framework/restore-' . bin2hex(random_bytes(6)));
        File::makeDirectory($tmp, 0700, true);
        try {
            $info = FullBackup::check($this->argument('file'), $password);
            FullBackup::extract($this->argument('file'), $password, $tmp);

            $c = DB::connection()->getConfig();
            DB::statement("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $in = fopen($tmp . '/database.sql', 'rb');
            $res = Process::timeout(1200)->env(['MYSQL_PWD' => (string) $c['password']])->input($in)->run([
                $this->option('mysql'), '--host=' . $c['host'], '--port=' . $c['port'], '--user=' . $c['username'],
                '--default-character-set=utf8mb4', $name,
            ]);
            fclose($in);
            if (!$res->successful()) {
                throw new \RuntimeException(trim($res->errorOutput()));
            }

            config(['database.connections.restored' => ['database' => $name] + $c]);
            $rows = BackupFull::rowCounts(DB::connection('restored'));
            // Sign-in sessions and cache change every second; they are not shop data
            $skip = array_flip(['sessions', 'cache', 'cache_locks']);
            $want = array_diff_key($info['rows'], $skip);
            $rows = array_diff_key($rows, $skip);
            if ($diff = array_keys(array_diff_assoc($want, $rows) + array_diff_assoc($rows, $want))) {
                throw new \RuntimeException('Restored, but these tables have a different number of records than at backup time: ' . implode(', ', $diff));
            }
            if ($out) {
                File::isDirectory($tmp . '/files') ? File::copyDirectory($tmp . '/files', $out) : File::makeDirectory($out, 0755, true);
            }
            $this->info("Backup of {$info['made_at']} restored into {$name}: " . count($rows) . ' tables, ' . array_sum($rows) . ' records, all matching.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Restore failed: ' . $e->getMessage());

            return self::FAILURE;
        } finally {
            File::deleteDirectory($tmp);
        }
    }
}
