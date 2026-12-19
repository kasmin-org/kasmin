<?php

namespace Tests\Feature\System;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * N11: a read under a lock gives the row as it is now, also when the transaction has read it before and somebody else has changed
 * it since – numbers, places and bookings count on it. MariaDB from 11.6.2 refuses it with error 1020 unless the connection says
 * otherwise (config/database.php). With two connections of its own: the one of the tests never ends its transaction.
 */
class LockedReadsTest extends TestCase
{
    private const string TABLE = 'locked_reads_test';

    /** @var list<string> */
    private array $opened = [];

    protected function tearDown(): void
    {
        foreach ($this->opened as $name) {
            DB::connection($name)->statement('drop table if exists '.self::TABLE);
            DB::purge($name);
        }
        parent::tearDown();
    }

    private function connect(string $name): Connection
    {
        config(['database.connections.'.$name => ['prefix' => ''] + (array) config('database.connections.'.DB::getDefaultConnection())]);
        $this->opened[] = $name;

        return DB::connection($name);
    }

    public function test_every_connection_reads_the_current_row_under_a_lock(): void
    {
        foreach (['mariadb', 'mysql'] as $connection) {
            $options = (string) json_encode(config('database.connections.'.$connection.'.options'), JSON_UNESCAPED_SLASHES);
            $this->assertStringContainsString('/*M!110602 , innodb_snapshot_isolation = OFF */', $options, $connection);
        }
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MariaDB and MySQL only: SQLite locks the whole file');
        }
        [$ann, $ben] = [$this->connect('ann'), $this->connect('ben')];
        $ann->statement('create table '.self::TABLE.' (id int primary key, next_number int) engine=InnoDB');
        $ann->table(self::TABLE)->insert(['id' => 1, 'next_number' => 7]);

        $ann->beginTransaction();
        $this->assertSame(7, $ann->table(self::TABLE)->value('next_number'));
        $ben->table(self::TABLE)->update(['next_number' => 8]);
        $this->assertSame(8, $ann->table(self::TABLE)->lockForUpdate()->value('next_number'));
        $ann->table(self::TABLE)->update(['next_number' => 9]);
        $ann->commit();
        $this->assertSame(9, $ben->table(self::TABLE)->value('next_number'));
    }
}
