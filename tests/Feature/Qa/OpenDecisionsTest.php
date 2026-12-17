<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * The suite has to be able to fail. A decided rule is a test; a rule that is not decided or not built yet is a named
 * skip (ConcurrencyTest) or a comment in docs/, never markTestIncomplete(): phpunit.xml runs with failOnIncomplete, so
 * an incomplete test is a red build and a green suite would mean nothing (architecture document 10.3, TEST-01).
 */
class OpenDecisionsTest extends TestCase
{
    /** TEST-01: the last markTestIncomplete() is gone, and no new one may come back. */
    public function test_no_test_is_marked_incomplete(): void
    {
        $offenders = [];

        foreach ($this->phpFilesUnderTests() as $file) {
            if (preg_match('/->\s*markTestIncomplete\s*\(/', (string) file_get_contents($file)) === 1) {
                $offenders[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file);
            }
        }

        $this->assertSame([], $offenders, 'markTestIncomplete() turns the build red; a decided rule gets a test and an undecided one gets a named skip:');
    }

    /** The runner setting that gives the rule above its teeth. */
    public function test_the_runner_fails_on_incomplete_and_warning_results(): void
    {
        $config = simplexml_load_file(base_path('phpunit.xml'));
        $this->assertNotFalse($config, 'phpunit.xml must be readable');

        $attributes = $config->attributes();

        $this->assertSame('true', (string) $attributes['failOnIncomplete'], 'phpunit.xml must fail on incomplete tests');
        $this->assertSame('true', (string) $attributes['failOnWarning'], 'phpunit.xml must fail on warnings');
    }

    /**
     * Decision D-2: registration is invite-only and a client account is created by an admin. /register answers 404 and
     * creates nobody; the admin screen is covered by tests/Feature/Auth/InviteOnlyRegistrationTest.php.
     */
    public function test_self_registration_is_refused_and_creates_no_account(): void
    {
        $this->get('/register')->assertNotFound();

        $this->post('/register', [
            'name' => 'Mallory', 'username' => 'mallory', 'email' => 'mallory@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertNotFound();

        $this->assertGuest();
    }

    /** @return list<string> every PHP file under tests/, in path order */
    private function phpFilesUnderTests(): array
    {
        $files = [];

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('tests'), \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
