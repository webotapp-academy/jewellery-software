<?php

namespace Tests\Feature;

use App\Services\FullBackup;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class FullBackupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jewel-backup-test-' . bin2hex(random_bytes(5));
        File::makeDirectory($this->dir);
        file_put_contents($this->dir . '/db.sql', 'INSERT INTO customers VALUES ("Test Customer");');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function make(string $password = 'secret-pass-1'): string
    {
        return FullBackup::create($this->dir . '/pc', ['database.sql' => $this->dir . '/db.sql'], ['rows' => ['customers' => 1]], $password);
    }

    public function test_backup_is_locked_and_opens_only_with_the_password(): void
    {
        $path = $this->make();
        $this->assertStringNotContainsString('Test Customer', file_get_contents($path));
        $this->assertSame(['customers' => 1], FullBackup::check($path, 'secret-pass-1')['rows']);
        FullBackup::extract($path, 'secret-pass-1', $this->dir . '/out');
        $this->assertFileEquals($this->dir . '/db.sql', $this->dir . '/out/database.sql');

        $this->expectExceptionMessage('Wrong password');
        FullBackup::check($path, 'another-pass');
    }

    public function test_damaged_backup_and_short_password_are_refused(): void
    {
        $path = $this->make();
        $bytes = file_get_contents($path);
        $at = strpos($bytes, 'database.sql') + 40;
        $bytes[$at] = chr(ord($bytes[$at]) ^ 0xFF);
        file_put_contents($path, $bytes);
        try {
            FullBackup::check($path, 'secret-pass-1');
            $this->fail('A damaged backup was accepted.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('database.sql', $e->getMessage());
        }

        $this->expectExceptionMessage('at least 8 characters');
        $this->make('short');
    }

    public function test_copy_is_identical_and_old_backups_are_pruned_safely(): void
    {
        $path = $this->make();
        $copy = FullBackup::copyTo($path, $this->dir . '/pen/JewelERP Backup');
        $this->assertFileEquals($path, $copy);

        $d = $this->dir . '/old';
        File::makeDirectory($d);
        file_put_contents($d . '/my-photo.zip', 'x'); // never ours to delete
        for ($i = 0; $i < 5; $i++) {
            file_put_contents($d . '/JewelERP-backup-' . now()->subDays(100 + $i)->format('Y-m-d') . '-210000.zip', 'x');
        }
        // Few backups: kept however old they are
        $this->assertSame(0, FullBackup::prune($d, 30));
        for ($i = 0; $i < 30; $i++) {
            file_put_contents($d . '/JewelERP-backup-' . now()->subDays($i)->format('Y-m-d') . '-210000.zip', 'x');
        }
        $this->assertSame(5, FullBackup::prune($d, 30));
        $this->assertCount(31, File::files($d));
        $this->assertFileExists($d . '/my-photo.zip');
    }
}
