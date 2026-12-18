<?php

declare(strict_types=1);

namespace Tests\Arch;

class NoContainerCallsInServicesTest extends ArchTestCase
{
    private const CONTAINER_FUNCTIONS = ['app', 'resolve'];

    public function test_no_service_resolves_a_dependency_from_the_container(): void
    {
        $violations = [];

        foreach (self::files(['app/Services']) as $file) {
            array_push($violations, ...self::calls($file, self::CONTAINER_FUNCTIONS));

            if (preg_match('/\bApp\s*::\s*make\s*\(|\bContainer\s*::\s*getInstance\s*\(|\$this\s*->\s*app\s*->\s*make\s*\(/', self::code($file), $match) === 1) {
                $violations[] = $file.' resolves a dependency with '.$match[0];
            }
        }

        $this->assertNoViolations($violations, 'Services take their dependencies in the constructor; nothing in app/Services calls app(), resolve(), App::make() or the container:');
    }

    public function test_the_scanner_finds_what_it_is_meant_to_find(): void
    {
        $file = 'tests/Arch/.container-probe.tmp.php';
        $path = self::root().'/'.$file;
        file_put_contents($path, "<?php\n\$a = app(TaskTeamGuard::class);\n\$b = app()->getLocale();\n\$c = resolve(Foo::class);\n\$d->app(1);\nFoo::app(2);\n\$e = App::make(Bar::class);\n\$f = \$this->app->make(Baz::class);\n");

        try {
            $hits = self::calls($file, self::CONTAINER_FUNCTIONS);
            $code = self::code($file);
        } finally {
            unlink($path);
        }

        $this->assertSame([$file.':2 app()', $file.':3 app()', $file.':4 resolve()'], $hits);
        $this->assertSame(1, preg_match('/\bApp\s*::\s*make\s*\(/', $code));
        $this->assertSame(1, preg_match('/\$this\s*->\s*app\s*->\s*make\s*\(/', $code));
    }
}
