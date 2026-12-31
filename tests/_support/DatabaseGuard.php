<?php

final class DatabaseGuard
{
    public static function assertIsolated(\CodeIgniter\Database\BaseConnection $db): void
    {
        if (ENVIRONMENT !== 'testing'
            || ! $db instanceof \CodeIgniter\Database\SQLite3\Connection
            || $db->getDatabase() !== ':memory:') {
            throw new RuntimeException('Las pruebas de escritura requieren SQLite en memoria.');
        }
    }
}
