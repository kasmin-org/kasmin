<?php

namespace Tests\Feature\System;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Throwable;

/**
 * A SQLite database is one file that one request writes to at a time (the Docker image without a database server, trial
 * installations). Two requests that write at the same time take turns: a transaction takes its turn when it begins and the
 * other one waits. With SQLite's own way a transaction that had read and then wrote failed at once with "database is locked"
 * while another request was writing – e.g. the page that books documents in the background while its user goes on working.
 */
class SqliteLocksTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed');
        }
        $this->file = (string) tempnam(sys_get_temp_dir(), 'kasmin-locks-');
        // Two connections to one file, as two requests have them – set up as Kasmin sets up every SQLite connection.
        foreach (['first', 'second'] as $name) {
            config(['database.connections.locks_'.$name => ['database' => $this->file] + (array) config('database.connections.sqlite')]);
        }
        $this->first()->statement('create table notes (id integer primary key, text varchar)');
        $this->first()->table('notes')->insert(['text' => 'one']);
    }

    protected function tearDown(): void
    {
        foreach (['first', 'second'] as $name) {
            DB::purge('locks_'.$name);
        }
        @unlink($this->file);
        parent::tearDown();
    }

    private function first(): Connection
    {
        return DB::connection('locks_first');
    }

    private function second(): Connection
    {
        return DB::connection('locks_second');
    }

    public function test_a_transaction_that_reads_and_then_writes_is_not_overtaken_by_another_request(): void
    {
        $this->second()->statement('pragma busy_timeout = 300'); // this test does not wait the ten seconds of a real request
        $error = null;
        $waited = 0.0;
        $this->first()->transaction(function () use (&$error, &$waited): void {
            $this->assertSame(1, $this->first()->table('notes')->count()); // it reads first, as every booking does
            // Another request writes meanwhile: it waits for its turn (here: until its patience ends), it does not get in between.
            $start = microtime(true);
            try {
                $this->second()->transaction(fn () => $this->second()->table('notes')->insert(['text' => 'two']));
            } catch (Throwable $e) {
                $error = $e;
            }
            $waited = microtime(true) - $start;
            $this->first()->table('notes')->where('id', 1)->update(['text' => 'changed']); // failed with "database is locked" before
        });
        $this->assertNotNull($error, 'the second request did not write in between');
        $this->assertStringContainsString('database is locked', $error->getMessage());
        $this->assertGreaterThan(0.25, $waited, 'and it waited for its turn before it gave up');
        $this->assertSame('changed', $this->first()->table('notes')->where('id', 1)->value('text'));
        // Its turn has come once the first one is done.
        $this->second()->transaction(fn () => $this->second()->table('notes')->insert(['text' => 'two']));
        $this->assertSame(2, $this->first()->table('notes')->count());
    }

    public function test_a_request_waits_long_enough_for_a_booking_and_answers_within_the_time_of_a_web_hoster(): void
    {
        $this->assertSame('IMMEDIATE', config('database.connections.sqlite.transaction_mode'));
        $timeout = config('database.connections.sqlite.busy_timeout');
        $this->assertIsInt($timeout);
        $this->assertGreaterThanOrEqual(5000, $timeout, 'a booking, a block of an import or a small backup is over by then');
        $this->assertLessThanOrEqual(10000, $timeout, 'waiting twice still fits into the 30 seconds of a request');
        $this->assertEquals(['timeout' => $timeout], (array) $this->first()->selectOne('pragma busy_timeout'), 'and every connection is set up with it');
    }
}
