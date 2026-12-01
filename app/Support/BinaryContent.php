<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Files kept in the database (Vercel has no disk): one row per file in a
 * table of (key, content). Postgres needs the bytes bound as a LOB, or PDO
 * sends them as UTF-8 text and real images fail ("invalid byte sequence").
 */
final class BinaryContent
{
    public static function put(string $table, string $key, int $id, string $bytes): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'pgsql') {
            DB::table($table)->updateOrInsert([$key => $id], ['content' => $bytes]);

            return;
        }

        $statement = $connection->getPdo()->prepare(
            "INSERT INTO {$table} ({$key}, content) VALUES (?, ?) ON CONFLICT ({$key}) DO UPDATE SET content = EXCLUDED.content"
        );
        $statement->bindValue(1, $id, PDO::PARAM_INT);
        $statement->bindValue(2, $bytes, PDO::PARAM_LOB);
        $statement->execute();
    }

    /** The bytes (Postgres hands binary columns back as a stream) */
    public static function get(string $table, string $key, int $id): ?string
    {
        $raw = DB::table($table)->where($key, $id)->value('content');

        return is_resource($raw) ? stream_get_contents($raw) : $raw;
    }
}
