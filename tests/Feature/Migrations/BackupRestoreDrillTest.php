<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Process;
use Tests\Support\SchemaDigest;
use Tests\Support\ScratchDatabase;
use Tests\TestCase;

/**
 * The backup drill of architecture document 8.4: a database with real rows is dumped with
 * mysqldump --single-transaction --routines --triggers, restored with the mysql client into a second database, and the
 * restored copy holds exactly the same schema and the same rows. An untested backup is a hope.
 *
 * What this test does not do: run the suite against the restored database. A test cannot start another suite; that
 * half of 8.4 is the manual step ("restore, then run php vendor\bin\phpunit against it"). Everything here is the dump
 * and the restore themselves.
 *
 * The MySQL client has to be on the machine: mysqldump and mysql on PATH, or the folder named by MYSQL_BIN_DIR
 * (XAMPP: C:\xampp\mysql\bin). Without them the test skips and says so, because it cannot invent a dump tool.
 */
final class BackupRestoreDrillTest extends TestCase
{
    private string $source;

    private string $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = ScratchDatabase::connect(ScratchDatabase::BACKUP_SOURCE, 'scratch');
        $this->target = ScratchDatabase::connect(ScratchDatabase::BACKUP_RESTORE, 'scratch_restore');

        ScratchDatabase::create(ScratchDatabase::BACKUP_SOURCE);
        ScratchDatabase::create(ScratchDatabase::BACKUP_RESTORE);

        $migrate = ScratchDatabase::artisan('migrate', ['--database' => $this->source, '--force' => true]);
        $this->assertSame(0, $migrate['code'], "migrating the drill database failed:\n".$migrate['output']);
    }

    protected function tearDown(): void
    {
        ScratchDatabase::drop(ScratchDatabase::BACKUP_RESTORE);
        ScratchDatabase::drop(ScratchDatabase::BACKUP_SOURCE);

        parent::tearDown();
    }

    public function test_a_dump_restores_into_another_database_with_the_same_schema_and_rows(): void
    {
        $clients = $this->clients();

        if ($clients === null) {
            $this->markTestSkipped('mysqldump and mysql were not found: put them on PATH or set MYSQL_BIN_DIR (XAMPP: C:\xampp\mysql\bin). The drill cannot run without them.');
        }

        $this->seedDrillData();
        $this->assertGreaterThan(0, SchemaDigest::table($this->source, 'tickets')['rows'], 'the drill is worthless on an empty database');

        $dump = Process::timeout(300)->env($this->environment())->run([
            $clients['mysqldump'], '--single-transaction', '--routines', '--triggers', '--no-tablespaces',
            ...$this->connectionArguments(), ScratchDatabase::BACKUP_SOURCE,
        ]);

        $this->assertTrue($dump->successful(), "mysqldump failed:\n".$dump->errorOutput());
        $this->assertNotSame('', trim($dump->output()), 'the dump is empty');

        $restore = Process::timeout(300)->env($this->environment())->input($dump->output())->run([
            $clients['mysql'], ...$this->connectionArguments(), ScratchDatabase::BACKUP_RESTORE,
        ]);

        $this->assertTrue($restore->successful(), "the restore failed:\n".$restore->errorOutput());

        $this->assertSame(
            SchemaDigest::schema($this->source),
            SchemaDigest::schema($this->target),
            'the restored database must have the same tables, columns, indexes and foreign keys',
        );

        $this->assertSame(
            SchemaDigest::rows($this->source),
            SchemaDigest::rows($this->target),
            'the restored database must hold the same rows as the dump',
        );
    }

    /** A team, a person and a ticket: enough tables with rows to prove the dump carries data and not only schema. */
    private function seedDrillData(): void
    {
        $default = (string) config('database.default');
        config(['database.default' => $this->source]);

        try {
            Team::factory()->create(['name' => 'Drill team']);
            $author = User::factory()->create();
            Ticket::factory()->create(['created_by' => $author->id, 'title' => 'Drill ticket']);
        } finally {
            config(['database.default' => $default]);
        }
    }

    /**
     * mysqldump and mysql, from PATH or from MYSQL_BIN_DIR. Null when neither tool can be run: the test then skips.
     *
     * @return array{mysqldump: string, mysql: string}|null
     */
    private function clients(): ?array
    {
        $found = [];

        foreach (['mysqldump', 'mysql'] as $tool) {
            $found[$tool] = $this->locate($tool);
        }

        return in_array(null, $found, true) ? null : $found;
    }

    private function locate(string $tool): ?string
    {
        $suffix = DIRECTORY_SEPARATOR === '\\' ? '.exe' : '';
        $folders = array_filter([
            (string) getenv('MYSQL_BIN_DIR'),
            'C:\xampp\mysql\bin',
            '/usr/bin',
            '/usr/local/bin',
            '/usr/local/mysql/bin',
            '/opt/homebrew/bin',
            ...array_map('trim', explode(PATH_SEPARATOR, (string) getenv('PATH'))),
        ]);

        foreach ($folders as $folder) {
            $path = rtrim($folder, '\/').DIRECTORY_SEPARATOR.$tool.$suffix;

            if (is_file($path) && is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function connectionArguments(): array
    {
        $connection = (array) config('database.connections.mysql');

        return [
            '--host='.(string) ($connection['host'] ?? '127.0.0.1'),
            '--port='.(string) ($connection['port'] ?? '3306'),
            '--user='.(string) ($connection['username'] ?? 'root'),
        ];
    }

    /** The password travels in MYSQL_PWD, never on the command line where another process could read it. */
    private function environment(): array
    {
        $password = (string) (config('database.connections.mysql.password') ?? '');

        return $password === '' ? [] : ['MYSQL_PWD' => $password];
    }
}
