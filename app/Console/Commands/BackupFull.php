<?php

namespace App\Console\Commands;

use App\Services\FullBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/** Used by launcher/backup-jewelerp.ps1. The password comes from JEWEL_BACKUP_PASSWORD, never from the command line. */
class BackupFull extends Command
{
    protected $signature = 'backup:full {dir : Folder on this PC} {--copy=* : More folders, e.g. on a pen drive} {--keep=30 : Days to keep}
                            {--dump=C:\xampp\mysql\bin\mysqldump.exe : mysqldump program}';
    protected $description = 'Locked backup of all shop data: database, photos, logo and settings';

    public function handle(): int
    {
        $password = (string) getenv('JEWEL_BACKUP_PASSWORD');
        // Unlocked copies left behind if the PC lost power during an earlier backup
        foreach (glob(storage_path('framework/backup-*'), GLOB_ONLYDIR) ?: [] as $old) {
            if (filemtime($old) < time() - 3600) {
                File::deleteDirectory($old);
            }
        }
        $tmp = storage_path('framework/backup-' . bin2hex(random_bytes(6)));
        File::makeDirectory($tmp, 0700, true);

        try {
            $sql = $tmp . DIRECTORY_SEPARATOR . 'database.sql';
            $rows = $this->dump($sql);

            $files = ['database.sql' => $sql, 'env.txt' => base_path('.env')];
            foreach (File::allFiles(storage_path('app'), true) as $f) {
                $files['files/' . str_replace('\\', '/', $f->getRelativePathname())] = $f->getPathname();
            }
            $path = FullBackup::create($this->argument('dir'), $files, ['made_at' => now()->toDateTimeString(), 'rows' => $rows], $password);
            $this->line('SAVED ' . $path);
        } catch (\Throwable $e) {
            $this->line('FAILED ' . $e->getMessage());

            return self::FAILURE;
        } finally {
            File::deleteDirectory($tmp); // unlocked copy of the database
        }

        $code = self::SUCCESS;
        foreach ($this->option('copy') as $dir) {
            try {
                $this->line('COPIED ' . FullBackup::copyTo($path, $dir));
                FullBackup::prune($dir, (int) $this->option('keep'));
            } catch (\Throwable $e) {
                $this->line('COPYFAILED ' . $e->getMessage());
                $code = 2;
            }
        }
        FullBackup::prune($this->argument('dir'), (int) $this->option('keep'));

        return $code;
    }

    /** Dumps the database to $file; returns table => number of rows. */
    private function dump(string $file): array
    {
        $c = DB::connection()->getConfig();
        $res = Process::timeout(600)->env(['MYSQL_PWD' => (string) $c['password']])->run([
            $this->option('dump'), '--host=' . $c['host'], '--port=' . $c['port'], '--user=' . $c['username'],
            '--single-transaction', '--routines', '--triggers', '--hex-blob', '--default-character-set=utf8mb4',
            '--result-file=' . $file, $c['database'],
        ]);
        // mysqldump writes this last line only when it got through every table
        $tail = is_file($file) ? (string) file_get_contents($file, false, null, max(0, filesize($file) - 200)) : '';
        if (!$res->successful() || !str_contains($tail, 'Dump completed')) {
            throw new \RuntimeException('The database could not be read. ' . trim($res->errorOutput()));
        }

        return self::rowCounts(DB::connection());
    }

    public static function rowCounts(\Illuminate\Database\Connection $db): array
    {
        $rows = [];
        foreach ($db->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $t) {
            $name = array_values((array) $t)[0];
            $rows[$name] = $db->table($name)->count();
        }

        return $rows;
    }
}
