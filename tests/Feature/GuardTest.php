<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\TestCase;

/** Keeps every route wired to its checks, so a new screen can't skip them. */
class GuardTest extends TestCase
{
    private const PUBLIC = ['login', 'privacy', 'up'];

    public function test_every_app_route_requires_auth_and_crm_checks(): void
    {
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (str_starts_with($uri, '_') || str_starts_with($uri, 'storage') || in_array($uri, self::PUBLIC, true) || str_starts_with($uri, 'login')) {
                continue;
            }
            $mw = $route->gatherMiddleware();
            $this->assertContains('auth', $mw, "Route /$uri is missing auth");
            if ($uri !== 'logout') {
                $this->assertContains('crm', $mw, "Route /$uri is missing the crm middleware");
            }
        }
    }

    public function test_every_action_with_a_record_parameter_authorizes(): void
    {
        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if (! str_contains($action, '@') || ! $route->parameterNames()) {
                continue;
            }
            [$class, $method] = explode('@', $action);
            if (str_contains($class, '\\Admin\\')) {
                $this->assertContains('perm:super', $route->gatherMiddleware(), "$action must be admin-only");
                continue;
            }
            $src = $this->source($class, $method);
            $this->assertMatchesRegularExpression('/\$this->authorize\(/', $src, "$action does not call \$this->authorize()");
        }
    }

    public function test_admin_routes_are_super_only(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin')) {
                $this->assertContains('perm:super', $route->gatherMiddleware(), $route->uri());
            }
        }
    }

    public function test_no_raw_html_output_in_views(): void
    {
        foreach (glob(resource_path('views/**/*.blade.php')) + glob(resource_path('views/*.blade.php')) as $file) {
            $this->assertStringNotContainsString('{!!', file_get_contents($file), "$file prints unescaped HTML");
        }
        $all = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($all as $f) {
            if ($f->isFile()) {
                $this->assertStringNotContainsString('{!!', file_get_contents($f->getPathname()), $f->getPathname().' prints unescaped HTML');
            }
        }
    }

    private function source(string $class, string $method): string
    {
        $m = new ReflectionMethod($class, $method);
        $lines = file($m->getFileName());

        return implode('', array_slice($lines, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
    }
}
