<?php

declare(strict_types=1);

namespace Tests\Arch;

/** Rules about what must never be left in the code. Each one is true of the code today. */
class CodeHygieneTest extends ArchTestCase
{
    public function test_no_debugging_calls_are_left_in_app(): void
    {
        $violations = [];

        foreach (self::files(['app']) as $file) {
            array_push($violations, ...self::calls($file, ['dd', 'ddd', 'dump', 'var_dump']));
        }

        $this->assertNoViolations($violations, 'dd(), ddd(), dump() and var_dump() must not be left in app/:');
    }

    public function test_env_is_only_called_inside_config(): void
    {
        $violations = [];

        foreach (self::files(['app', 'bootstrap', 'routes', 'database']) as $file) {
            array_push($violations, ...self::calls($file, ['env']));
        }

        foreach (self::files(['resources/views'], '.blade.php') as $file) {
            if (preg_match('/(?<![>:\w$])env\s*\(/', self::read($file)) === 1) {
                $violations[] = $file.' env()';
            }
        }

        $this->assertNoViolations($violations, 'env() reads nothing once the configuration is cached: only config/*.php may call it:');
    }

    public function test_the_scanner_finds_what_it_is_meant_to_find(): void
    {
        $file = 'tests/Arch/.scan-probe.tmp.php';
        $path = self::root().'/'.$file;
        file_put_contents($path, "<?php\n// dd(1);\n\$a = 'dump(1)';\n\$b->dump(1);\nFoo::dd(1);\nfunction dump() {}\n\\dd(2);\ndump(3);\n");

        try {
            $hits = self::calls($file, ['dd', 'dump']);
        } finally {
            unlink($path);
        }

        $this->assertSame([$file.':7 dd()', $file.':8 dump()'], $hits);
    }
}
