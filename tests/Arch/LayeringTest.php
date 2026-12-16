<?php

declare(strict_types=1);

namespace Tests\Arch;

use App\Http\Controllers\Controller;

/**
 * Rules about the layers (route -> controller -> service -> model -> view, see STRUCTURE.md). The first four hold
 * today. The last two are ASPIRATIONAL: written, correct, and switched off until the phase that fixes them has landed.
 */
class LayeringTest extends ArchTestCase
{
    public function test_every_controller_extends_the_base_controller(): void
    {
        $violations = [];

        foreach (self::files(['app/Http/Controllers']) as $file) {
            $class = 'App\\'.str_replace('/', '\\', substr($file, strlen('app/'), -strlen('.php')));

            if ($class === Controller::class) {
                continue;
            }

            $reflection = new \ReflectionClass($class);

            if ($reflection->isInterface() || $reflection->isTrait() || $reflection->isEnum()) {
                continue;
            }

            if (! $reflection->isSubclassOf(Controller::class)) {
                $violations[] = $file.' does not extend '.Controller::class;
            }
        }

        $this->assertNoViolations($violations, 'Controllers extend App\Http\Controllers\Controller:');
    }

    public function test_no_model_switches_off_mass_assignment_protection(): void
    {
        $violations = [];

        foreach (self::files(['app']) as $file) {
            $code = self::code($file);

            if (preg_match('/\$guarded\s*=\s*(\[\s*\]|array\s*\(\s*\))\s*;/', $code) === 1) {
                $violations[] = $file.' sets $guarded = []';
            }

            if (preg_match('/::\s*unguard\s*\(/', $code) === 1) {
                $violations[] = $file.' calls unguard()';
            }
        }

        $this->assertNoViolations($violations, 'Models list their $fillable; nothing opens them wide:');
    }

    public function test_no_blade_view_uses_the_db_facade(): void
    {
        $violations = [];

        foreach (self::files(['resources/views'], '.blade.php') as $file) {
            if (preg_match('/\bDB\s*::|Facades\\\\DB\b|app\(\s*[\'"]db[\'"]\s*\)/', self::read($file)) === 1) {
                $violations[] = $file;
            }
        }

        $this->assertNoViolations($violations, 'Views show data they are given; queries belong in services:');
    }

    public function test_the_guard_rules_would_notice_a_violation(): void
    {
        $this->assertSame(1, preg_match('/\$guarded\s*=\s*(\[\s*\]|array\s*\(\s*\))\s*;/', 'protected $guarded = [];'));
        $this->assertSame(0, preg_match('/\$guarded\s*=\s*(\[\s*\]|array\s*\(\s*\))\s*;/', "protected \$guarded = ['id'];"));
        $this->assertSame(1, preg_match('/\bDB\s*::/', '@php $n = DB::table("x")->count(); @endphp'));
    }

    // ------------------------------------------------------------------ aspirational (off)

    /** Phase: "controllers go through services" (the service-extraction pass). Fails today in several controllers. */
    public function test_controllers_do_not_build_queries(): void
    {
        $this->skipUnlessAspirational('the service-extraction phase (controllers call services, never ::query() or DB::)');

        $violations = [];

        foreach (self::files(['app/Http/Controllers']) as $file) {
            if (preg_match('/::\s*query\s*\(|\bDB\s*::/', self::code($file)) === 1) {
                $violations[] = $file;
            }
        }

        $this->assertNoViolations($violations, 'Controllers call a service instead of building a query:');
    }

    /** Phase: "strict_types sweep" (one Pint pass with declare_strict_types). Fails today in many files. */
    public function test_every_file_in_app_declares_strict_types(): void
    {
        $this->skipUnlessAspirational('the strict_types sweep (a Pint pass over app/)');

        $violations = [];

        foreach (self::files(['app']) as $file) {
            if (preg_match('/declare\s*\(\s*strict_types\s*=\s*1\s*\)/', self::code($file)) !== 1) {
                $violations[] = $file;
            }
        }

        $this->assertNoViolations($violations, 'Every file in app/ starts with declare(strict_types=1):');
    }
}
