<?php

namespace App\Support\Database;

use Illuminate\Database\SQLiteConnection as Base;
use Throwable;

/**
 * The SQLite connection of Laravel with points in time in UTC (BindsTimesInUtc), and with the transaction_mode of
 * config/database.php on PHP 8.3 as well.
 */
class SQLiteConnection extends Base
{
    use BindsTimesInUtc;

    /**
     * Laravel applies transaction_mode from PHP 8.4 on only: before, PDO knows no transaction that was begun with a
     * statement, and would refuse to commit it. So PDO begins one here, and the empty one behind it is replaced by one of
     * the chosen mode. Without this, two requests that write at the same time fail on PHP 8.3 with "database is locked".
     */
    protected function executeBeginTransactionStatement(): void
    {
        $mode = $this->getConfig('transaction_mode');
        if (PHP_VERSION_ID >= 80400 || ! in_array($mode, ['IMMEDIATE', 'EXCLUSIVE'], true)) {
            parent::executeBeginTransactionStatement();

            return;
        }
        $pdo = $this->getPdo();
        $pdo->beginTransaction();
        $pdo->exec('COMMIT');
        try {
            $pdo->exec('BEGIN '.$mode.' TRANSACTION');
        } catch (Throwable $e) {
            // Its turn did not come in time: PDO still counts the transaction as begun, so it gets one to end.
            $pdo->exec('BEGIN');
            $pdo->rollBack();

            throw $e;
        }
    }
}
