<?php

declare(strict_types=1);

namespace Tests\Arch;

use PHPUnit\Framework\TestCase;

/**
 * Base of the architecture rules. They read the SOURCE (tokens and reflection), never boot the application and never
 * touch a database, so they are fast and run the same everywhere. A rule is a test: it fails with the list of
 * offending files and lines.
 */
abstract class ArchTestCase extends TestCase
{
    protected static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * @param  list<string>  $folders  relative to the project root
     * @return list<string> relative paths of the files whose name ends with $suffix
     */
    protected static function files(array $folders, string $suffix = '.php'): array
    {
        $found = [];

        foreach ($folders as $folder) {
            $base = self::root().'/'.$folder;

            if (! is_dir($base)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->isFile() && str_ends_with($file->getPathname(), $suffix)) {
                    $found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(self::root()) + 1));
                }
            }
        }

        sort($found);

        return $found;
    }

    protected static function read(string $relative): string
    {
        return (string) file_get_contents(self::root().'/'.$relative);
    }

    /**
     * Calls of the named plain functions (dd(), env()...) in a PHP file. Comments, strings, methods ($x->dump()),
     * static calls (Foo::dump()) and declarations are not calls and are ignored.
     *
     * @param  list<string>  $names  lower case
     * @return list<string> "path:line name()"
     */
    protected static function calls(string $relative, array $names): array
    {
        $tokens = token_get_all(self::read($relative));
        $hits = [];
        $ignoredBefore = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW];

        foreach ($tokens as $i => $token) {
            if (! is_array($token) || ! in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true)) {
                continue;
            }

            if (! in_array(strtolower(ltrim($token[1], '\\')), $names, true)) {
                continue;
            }

            if (self::neighbour($tokens, $i, 1) !== '(') {
                continue;
            }

            $before = self::neighbourToken($tokens, $i, -1);

            if (is_array($before) && in_array($before[0], $ignoredBefore, true)) {
                continue;
            }

            $hits[] = $relative.':'.$token[2].' '.ltrim($token[1], '\\').'()';
        }

        return $hits;
    }

    /** The file without its comments (so a rule is not fooled by an example in a docblock). */
    protected static function code(string $relative): string
    {
        $code = '';

        foreach (token_get_all(self::read($relative)) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }

                $code .= $token[1];
            } else {
                $code .= $token;
            }
        }

        return $code;
    }

    /** @param  list<array{0: int, 1: string, 2: int}|string>  $tokens */
    private static function neighbourToken(array $tokens, int $index, int $step): array|string|null
    {
        for ($i = $index + $step; isset($tokens[$i]); $i += $step) {
            if (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $tokens[$i];
        }

        return null;
    }

    /** @param  list<array{0: int, 1: string, 2: int}|string>  $tokens */
    private static function neighbour(array $tokens, int $index, int $step): ?string
    {
        $token = self::neighbourToken($tokens, $index, $step);

        return is_array($token) ? $token[1] : $token;
    }

    /** @param  list<string>  $violations */
    protected function assertNoViolations(array $violations, string $rule): void
    {
        $this->assertSame([], $violations, $rule."\n".implode("\n", $violations));
    }

    /** Aspirational rules stay off until their phase has landed; ARCH_ASPIRATIONAL=1 runs them to see the list. */
    protected function skipUnlessAspirational(string $phase): void
    {
        if (getenv('ARCH_ASPIRATIONAL') !== '1') {
            $this->markTestSkipped("Disabled until {$phase} has landed. Run with ARCH_ASPIRATIONAL=1 to see today's violations.");
        }
    }
}
