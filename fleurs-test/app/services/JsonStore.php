<?php

declare(strict_types=1);

final class JsonStore
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function readList(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Impossible de lire un fichier de données.');
        }

        try {
            if (!flock($handle, LOCK_SH)) {
                throw new RuntimeException('Impossible de verrouiller un fichier de données.');
            }
            $contents = stream_get_contents($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }

        if ($contents === false) {
            throw new RuntimeException('Impossible de lire un fichier de données.');
        }

        return self::decodeList($contents);
    }

    /**
     * @param list<array<string, mixed>> $records
     */
    public static function writeList(string $path, array $records): void
    {
        self::assertList($records);
        $handle = self::openForUpdate($path);

        try {
            self::lockExclusive($handle);
            self::writeHandle($handle, $records);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    /**
     * The callback receives the latest list while its file lock is held.
     *
     * @param callable(list<array<string, mixed>>): list<array<string, mixed>> $update
     * @return list<array<string, mixed>>
     */
    public static function updateList(string $path, callable $update): array
    {
        $handle = self::openForUpdate($path);

        try {
            self::lockExclusive($handle);
            rewind($handle);
            $contents = stream_get_contents($handle);
            if ($contents === false) {
                throw new RuntimeException('Impossible de lire un fichier de données.');
            }

            $records = self::decodeList($contents);
            $updatedRecords = $update($records);
            self::assertList($updatedRecords);
            self::writeHandle($handle, $updatedRecords);
            flock($handle, LOCK_UN);

            return $updatedRecords;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array<string, mixed> $record
     */
    public static function appendRecord(string $path, array $record): void
    {
        self::updateList($path, static function (array $records) use ($record): array {
            $records[] = $record;

            return $records;
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function decodeList(string $contents): array
    {
        $records = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($records) || !array_is_list($records)) {
            throw new UnexpectedValueException('Le fichier de données doit contenir une liste JSON.');
        }

        return $records;
    }

    /**
     * @param list<array<string, mixed>> $records
     */
    private static function assertList(array $records): void
    {
        if (!array_is_list($records)) {
            throw new UnexpectedValueException('Les données doivent rester une liste JSON.');
        }
    }

    /**
     * @param resource $handle
     */
    private static function writeHandle($handle, array $records): void
    {
        $json = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        rewind($handle);
        if (!ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
            throw new RuntimeException('Impossible d’enregistrer les données.');
        }
    }

    /**
     * @return resource
     */
    private static function openForUpdate(string $path)
    {
        $handle = fopen($path, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Impossible d’ouvrir un fichier de données.');
        }

        return $handle;
    }

    /**
     * @param resource $handle
     */
    private static function lockExclusive($handle): void
    {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException('Impossible de verrouiller un fichier de données.');
        }
    }
}
