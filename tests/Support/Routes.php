<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Routing\Route;

/**
 * The one place that reads the route table for the Qa tests: which routes are the application's own, which
 * middleware they carry, and a URL that satisfies a route's parameter rules. PermissionMatrixTest (exports, the
 * GET coverage check) and RouteProtectionTest both go through here, so a rule about routes is written once.
 */
final class Routes
{
    /**
     * The routes that belong to the application (framework routes such as /up are left out).
     *
     * @return list<Route>
     */
    public static function app(): array
    {
        $routes = [];

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->getActionName(), 'App\\')) {
                $routes[] = $route;
            }
        }

        if ($routes === []) {
            throw new \RuntimeException('No application routes were found: the route table was not loaded.');
        }

        return $routes;
    }

    /** @return list<Route> application routes behind the "auth" middleware */
    public static function behindAuth(): array
    {
        return array_values(array_filter(self::app(), fn (Route $route): bool => self::isBehindAuth($route)));
    }

    /** @return list<Route> routes behind "auth" that change data (anything but GET) */
    public static function writingBehindAuth(): array
    {
        return array_values(array_filter(self::behindAuth(), fn (Route $route): bool => self::writes($route) !== []));
    }

    /** @return list<Route> routes behind "auth" that answer GET */
    public static function readingBehindAuth(): array
    {
        return array_values(array_filter(self::behindAuth(), fn (Route $route): bool => in_array('GET', self::methods($route), true)));
    }

    /** @return list<string> names of the report export routes: any reports.* route with "export" in its name */
    public static function exportNames(): array
    {
        $names = [];

        foreach (self::app() as $route) {
            $name = (string) $route->getName();

            if (str_starts_with($name, 'reports.') && str_contains($name, 'export')) {
                $names[] = $name;
            }
        }

        return $names;
    }

    public static function named(string $name): Route
    {
        return app('router')->getRoutes()->getByName($name)
            ?? throw new \RuntimeException("There is no route called [{$name}].");
    }

    /** @return list<string> */
    public static function middleware(Route $route): array
    {
        return array_values(array_filter($route->gatherMiddleware(), 'is_string')); // closures are not named middleware
    }

    public static function isBehindAuth(Route $route): bool
    {
        return in_array('auth', self::middleware($route), true);
    }

    public static function isGuestOnly(Route $route): bool
    {
        return in_array('guest', self::middleware($route), true);
    }

    /** @return list<string> the HTTP methods of the route, HEAD left out */
    public static function methods(Route $route): array
    {
        return array_values(array_diff($route->methods(), ['HEAD']));
    }

    /** @return list<string> the methods that change data */
    public static function writes(Route $route): array
    {
        return array_values(array_diff(self::methods($route), ['GET']));
    }

    public static function label(Route $route, string $method): string
    {
        return $method.' /'.ltrim($route->uri(), '/').' ('.($route->getName() ?? 'unnamed').')';
    }

    /**
     * A URL that satisfies the route's own parameter rules (e.g. {format} limited to pdf|xlsx), so the request
     * reaches the middleware instead of dying as a 404 in the router. With a world, {ticket}, {task}, {user}...
     * become the ids of its real records; without one every parameter gets an example value. Null when some
     * parameter has no value.
     */
    public static function urlFor(Route $route, ?QaWorld $world = null): ?string
    {
        $uri = (string) preg_replace_callback('/\{([^}?]+)\??\}/', function (array $m) use ($route, $world): string {
            return self::parameterValue($m[1], $route->wheres[$m[1]] ?? null, $world) ?? "\0";
        }, $route->uri());

        return str_contains($uri, "\0") ? null : '/'.ltrim($uri, '/');
    }

    private static function parameterValue(string $name, ?string $rule, ?QaWorld $world): ?string
    {
        $record = $world === null ? null : match ($name) {
            'ticket' => $world->ticket,
            'company' => $world->company,
            'task' => $world->task,
            'sprint' => $world->sprint,
            'comment' => $world->comment,
            'attachment' => $world->attachment,
            'link' => $world->link,
            'item' => $world->item,
            'notification' => $world->notification,
            'user' => $world->assignee,
            default => null,
        };

        return $record !== null ? (string) $record->getKey() : self::exampleValue($rule);
    }

    private static function exampleValue(?string $rule): ?string
    {
        if ($rule === null) {
            return '1';
        }

        // Plain alternatives such as "pdf|xlsx": take the first one.
        if (preg_match('/^[A-Za-z0-9_-]+(\|[A-Za-z0-9_-]+)*$/', $rule) === 1) {
            return explode('|', $rule)[0];
        }

        foreach (['1', 'pdf', 'xlsx', 'a', 'en', 'ar', '2026-01-01'] as $candidate) {
            if (preg_match('/^(?:'.$rule.')$/', $candidate) === 1) {
                return $candidate;
            }
        }

        return null;
    }
}
