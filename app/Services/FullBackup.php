<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * One password-locked (AES-256) zip with the whole shop: database, design photos, logo and settings.
 * It opens with 7-Zip or WinRAR and the password; `backup:restore` puts it back into a database.
 */
class FullBackup
{
    public const PREFIX = 'JewelERP-backup-';
    private const PATTERN = '/^JewelERP-backup-(\d{4}-\d{2}-\d{2})-\d{6}\.zip$/';

    /**
     * Writes the zip and reads every file back before giving it its final name.
     *
     * @param array<string,string> $files name in the zip => path on disk
     */
    public static function create(string $dir, array $files, array $info, string $password, ?\DateTimeInterface $at = null): string
    {
        if (strlen($password) < 8) {
            throw new RuntimeException('The backup password must have at least 8 characters.');
        }
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException("Cannot create the folder {$dir}.");
        }
        $path = $dir . DIRECTORY_SEPARATOR . self::PREFIX . ($at ?? now())->format('Y-m-d-His') . '.zip';
        $part = $path . '.part';

        $info['files'] = array_map(fn ($p) => hash_file('sha256', $p), $files);
        $zip = new ZipArchive();
        if ($zip->open($part, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot write to {$dir}.");
        }
        $zip->setPassword($password);
        $ok = $zip->addFromString('info.json', json_encode($info, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))
            && $zip->setEncryptionName('info.json', ZipArchive::EM_AES_256);
        foreach ($files as $name => $file) {
            $ok = $ok && $zip->addFile($file, $name) && $zip->setEncryptionName($name, ZipArchive::EM_AES_256);
        }
        if (!$zip->close() || !$ok) {
            @unlink($part);
            throw new RuntimeException('The backup file could not be written. Is the disk full?');
        }

        try {
            self::check($part, $password);
        } catch (\Throwable $e) {
            @unlink($part);
            throw $e;
        }
        if (!rename($part, $path)) {
            throw new RuntimeException('The backup file could not be saved.');
        }

        return $path;
    }

    /** Opens the backup with the password and compares every file with its fingerprint. Returns info.json. */
    public static function check(string $path, string $password): array
    {
        $zip = self::open($path, $password);
        try {
            $info = json_decode((string) $zip->getFromName('info.json'), true);
            if (!is_array($info) || empty($info['files']['database.sql'])) {
                throw new RuntimeException('Wrong password, or this is not a JewelERP backup.');
            }
            foreach ($info['files'] as $name => $sha) {
                $in = $zip->getStream($name);
                if (!$in) {
                    throw new RuntimeException("{$name} cannot be read from the backup.");
                }
                $hash = hash_init('sha256');
                hash_update_stream($hash, $in);
                fclose($in);
                if (!hash_equals($sha, hash_final($hash))) {
                    throw new RuntimeException("{$name} is damaged in the backup.");
                }
            }

            return $info;
        } finally {
            $zip->close();
        }
    }

    /** Copies a finished backup to another folder (pen drive) and makes sure the copy is identical. */
    public static function copyTo(string $path, string $dir): string
    {
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException("Cannot create the folder {$dir}.");
        }
        $to = $dir . DIRECTORY_SEPARATOR . basename($path);
        $part = $to . '.part';
        if (!@copy($path, $part) || hash_file('sha256', $part) !== hash_file('sha256', $path) || !@rename($part, $to)) {
            @unlink($part);
            throw new RuntimeException("The copy to {$dir} failed. Is the drive full or removed?");
        }

        return $to;
    }

    /** Removes only our own backups that are older than $days, and never one of the newest $days backups. */
    public static function prune(string $dir, int $days = 30): int
    {
        $names = array_values(array_filter(scandir($dir) ?: [], fn ($f) => preg_match(self::PATTERN, $f)));
        rsort($names);
        $limit = now()->subDays($days)->toDateString();
        $removed = 0;
        foreach (array_slice($names, $days) as $name) {
            preg_match(self::PATTERN, $name, $m);
            if ($m[1] < $limit && @unlink($dir . DIRECTORY_SEPARATOR . $name)) {
                $removed++;
            }
        }

        return $removed;
    }

    /** Unpacks a checked backup into an empty folder. */
    public static function extract(string $path, string $password, string $dir): void
    {
        $zip = self::open($path, $password);
        try {
            if (!$zip->extractTo($dir)) {
                throw new RuntimeException('The backup could not be unpacked.');
            }
        } finally {
            $zip->close();
        }
    }

    private static function open(string $path, string $password): ZipArchive
    {
        $zip = new ZipArchive();
        if (!is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException("Cannot open {$path}.");
        }
        $zip->setPassword($password);

        return $zip;
    }
}
