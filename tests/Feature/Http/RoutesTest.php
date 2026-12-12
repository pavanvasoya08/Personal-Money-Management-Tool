<?php

namespace Tests\Feature\Http;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RoutesTest extends TestCase
{
    public function test_there_is_no_public_registration(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('/regist|sign-?up/i', $route->uri(), $route->uri());
            $this->assertDoesNotMatchRegularExpression('/regist/i', (string) $route->getName());
        }
    }

    public function test_the_component_gallery_is_not_registered_outside_local(): void
    {
        $this->assertFalse(Route::has('dev.components'));
        $this->get('/_dev/components')->assertNotFound();
    }

    public function test_workspace_groups_require_authentication(): void
    {
        // The guards the route groups rely on are registered (the groups themselves are filled module by module).
        // Framework aliases such as 'auth' live on the HTTP kernel; PMM's own aliases are added to the router.
        $aliases = app(Kernel::class)->getMiddlewareAliases() + app('router')->getMiddleware();
        $this->assertArrayHasKey('auth', $aliases);
        $this->assertArrayHasKey('permission', $aliases);
        $this->assertArrayHasKey('workspace.admin', $aliases);

        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^(my|admin|account|help)(/|$)#', $route->uri())) {
                $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
            }
            if (str_starts_with($route->uri(), 'admin')) {
                $this->assertContains('workspace.admin', $route->gatherMiddleware(), $route->uri());
            }
        }
    }

    public function test_start_page_is_the_common_sign_in_page(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/login')->assertOk()->assertSee('Welcome back')->assertDontSee('Sign up')->assertDontSee('Register');
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['email' => 'x@example.test'])->assertNotFound();
    }

    public function test_unknown_pages_use_the_branded_error_page(): void
    {
        $this->get('/definitely-not-a-page')->assertNotFound()->assertSee('Page not found');
    }
}
