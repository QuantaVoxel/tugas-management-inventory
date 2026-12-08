<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Core;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Core\Application;
use Venom\AldoInventoryManagement\Core\AuthUser;
use Venom\AldoInventoryManagement\Core\Container;
use Venom\AldoInventoryManagement\Core\CsrfTokenManager;
use Venom\AldoInventoryManagement\Core\FlashMessage;
use Venom\AldoInventoryManagement\Core\Logger;
use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Core\Router;
use Venom\AldoInventoryManagement\Core\SessionManager;
use Venom\AldoInventoryManagement\Core\View;
use Venom\AldoInventoryManagement\Core\ViewHelpers;
use Venom\AldoInventoryManagement\Exceptions\AuthorizationException;
use Venom\AldoInventoryManagement\Exceptions\CsrfMismatchException;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Middleware\AuthMiddleware;
use Venom\AldoInventoryManagement\Middleware\CsrfMiddleware;
use Venom\AldoInventoryManagement\Middleware\GuestMiddleware;

/**
 * Pengujian unit untuk Router, _method override pasca-CSRF, named routes, dan middleware pipeline.
 */
final class RouterTest extends TestCase
{
    private SessionManager $session;
    private CsrfTokenManager $csrf;

    protected function setUp(): void
    {
        $this->session = new SessionManager(new AuthConfig(), useNativeSession: false);
        $this->session->start();
        $this->csrf = new CsrfTokenManager($this->session);
    }

    public function testMatchesStaticAndDynamicRoutesWithTypedParams(): void
    {
        $router = new Router(csrf: $this->csrf);
        $router->get('/barang', static fn (): Response => Response::html('Daftar Barang'))->name('barang.index');
        $router->get('/barang/{id:[0-9]+}', static fn (Request $req, int $id): Response => Response::json([
            'id' => $id,
            'path' => $req->path(),
        ]))->name('barang.show');

        $listResponse = $router->dispatch(new Request(server: [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/barang',
        ]));

        self::assertSame(200, $listResponse->statusCode());
        self::assertSame('Daftar Barang', $listResponse->body());
        self::assertSame('nosniff', $listResponse->header('X-Content-Type-Options'));
        self::assertSame('SAMEORIGIN', $listResponse->header('X-Frame-Options'));
        self::assertSame('strict-origin-when-cross-origin', $listResponse->header('Referrer-Policy'));
        self::assertStringContainsString("default-src 'self'", (string) $listResponse->header('Content-Security-Policy'));

        $showResponse = $router->dispatch(new Request(server: [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/barang/42?tab=mutasi',
        ]));

        self::assertSame(200, $showResponse->statusCode());
        self::assertSame('{"id":42,"path":"/barang/42"}', $showResponse->body());
    }

    public function testNamedRoutesGenerateUrlWithParamsAndQueryString(): void
    {
        $router = new Router();
        $router->get('/barang', static fn (): Response => Response::html('ok'))->name('barang.index');
        $router->get('/barang/{id}/operasional', static fn (int $id): Response => Response::html((string) $id))
            ->name('barang.operational.edit');

        self::assertSame('/barang?status_stok=menipis&page=2', $router->route('barang.index', [], [
            'status_stok' => 'menipis',
            'page' => 2,
        ]));
        self::assertSame('/barang/15/operasional', $router->route('barang.operational.edit', ['id' => 15]));
    }

    public function testNamedRouteThrowsWhenMissingRequiredParameter(): void
    {
        $router = new Router();
        $router->get('/barang/{id}', static fn (): Response => Response::html('ok'))->name('barang.show');

        $this->expectException(InvalidArgumentException::class);
        $router->route('barang.show');
    }

    public function testThrowsNotFoundExceptionWhenRouteDoesNotMatch(): void
    {
        $router = new Router();
        $router->get('/dashboard', static fn (): Response => Response::html('ok'));

        $this->expectException(NotFoundException::class);
        $router->dispatch(new Request(server: [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/tidak-ada',
        ]));
    }

    public function testMethodOverrideRequiresValidCsrfTokenBeforeRouting(): void
    {
        $container = new Container();
        $container->instance(CsrfTokenManager::class, $this->csrf);
        $container->singleton(CsrfMiddleware::class, fn (): CsrfMiddleware => new CsrfMiddleware($this->csrf));

        $router = new Router(container: $container, csrf: $this->csrf);
        $router->put('/barang/{id}', static fn (int $id): Response => Response::html('updated-' . $id))
            ->middleware('csrf');

        $validToken = $this->csrf->token();
        $validRequest = new Request(
            post: [
                '_token' => $validToken,
                '_method' => 'PUT',
            ],
            server: [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/barang/99',
            ]
        );

        $response = $router->dispatch($validRequest);
        self::assertSame(200, $response->statusCode());
        self::assertSame('updated-99', $response->body());
        self::assertSame('PUT', $validRequest->method());
    }

    public function testMethodOverrideRejectsInvalidCsrfTokenWith419(): void
    {
        $router = new Router(csrf: $this->csrf);
        $called = false;
        $router->delete('/barang/{id}', static function () use (&$called): Response {
            $called = true;

            return Response::html('deleted');
        });

        $this->csrf->token();

        $invalidRequest = new Request(
            post: [
                '_token' => 'token-palsu',
                '_method' => 'DELETE',
            ],
            server: [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/barang/7',
            ]
        );

        try {
            $router->dispatch($invalidRequest);
            self::fail('Seharusnya melempar CsrfMismatchException.');
        } catch (CsrfMismatchException $exception) {
            self::assertSame(419, $exception->getHttpStatus());
            self::assertFalse($called);
        }
    }

    public function testMethodOverrideIgnoresNonMutatingMethodsEvenWithValidCsrf(): void
    {
        $router = new Router(csrf: $this->csrf);
        $router->get('/barang/1', static fn (): Response => Response::html('get'));

        $token = $this->csrf->token();
        $request = new Request(
            post: [
                '_token' => $token,
                '_method' => 'GET',
            ],
            server: [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/barang/1',
            ]
        );

        $this->expectException(NotFoundException::class);
        $router->dispatch($request);
    }

    public function testCsrfMiddlewareBlocksMutationWithoutTokenAndAcceptsHeaderToken(): void
    {
        $container = new Container();
        $container->singleton(CsrfMiddleware::class, fn (): CsrfMiddleware => new CsrfMiddleware($this->csrf));

        $router = new Router(container: $container, csrf: $this->csrf);
        $router->post('/barang-masuk', static fn (): Response => Response::html('created'))
            ->middleware('csrf');

        $this->csrf->token();

        $missingTokenReq = new Request(server: [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/barang-masuk',
        ]);

        try {
            $router->dispatch($missingTokenReq);
            self::fail('Seharusnya menolak POST tanpa CSRF token.');
        } catch (CsrfMismatchException $e) {
            self::assertSame(419, $e->getHttpStatus());
        }

        $headerTokenReq = new Request(
            server: [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/barang-masuk',
                'HTTP_X_CSRF_TOKEN' => $this->csrf->token(),
            ]
        );

        $okResponse = $router->dispatch($headerTokenReq);
        self::assertSame(200, $okResponse->statusCode());
        self::assertSame('created', $okResponse->body());
    }

    public function testRoleMiddlewareEnforcesRbacAndReturns403ForUnauthorizedRole(): void
    {
        $container = new Container();
        $router = new Router(container: $container, csrf: $this->csrf);

        $setStaffUser = static function (Request $req, callable $next): Response {
            $req->setUser(new AuthUser(
                id: 2,
                roleKode: AuthConfig::ROLE_STAFF_GUDANG,
                roleNama: 'Staff Gudang',
                namaLengkap: 'Budi Gudang',
                username: 'budi'
            ));

            return $next($req);
        };

        $router->group(['prefix' => '/users', 'middleware' => [$setStaffUser, 'role:admin']], static function (Router $r): void {
            $r->get('/', static fn (): Response => Response::html('users-list'));
        });

        try {
            $router->dispatch(new Request(server: [
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/users',
            ]));
            self::fail('Seharusnya melempar AuthorizationException untuk staff_gudang di /users.');
        } catch (AuthorizationException $exception) {
            self::assertSame(403, $exception->getHttpStatus());
        }
    }

    public function testAuthMiddlewareReverifiesActiveStatusAndUpdatedRoleFromLoader(): void
    {
        $this->session->setAuth([
            'user_id' => 10,
            'role_kode' => AuthConfig::ROLE_STAFF_GUDANG,
            'role_nama' => 'Staff Gudang',
            'nama_lengkap' => 'Sari',
            'username' => 'sari',
            'last_activity_at' => time(),
            'logged_in_at' => time() - 60,
        ]);

        $flash = new FlashMessage($this->session);
        $router = new Router();
        $router->get('/login', static fn (): Response => Response::html('login'))->name('auth.login');

        $authMiddleware = new AuthMiddleware(
            session: $this->session,
            flash: $flash,
            router: $router,
            userStatusLoader: static fn (int $id): array => [
                'id' => $id,
                'role_kode' => AuthConfig::ROLE_ADMIN,
                'role_nama' => 'Admin',
                'nama_lengkap' => 'Sari Updated',
                'username' => 'sari',
                'email' => 'sari@example.com',
                'is_active' => true,
            ]
        );

        $request = new Request(server: [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/dashboard',
        ]);

        $response = $authMiddleware->handle($request, static fn (Request $req): Response => Response::html(
            $req->user()?->roleKode ?? 'none'
        ));

        self::assertSame('admin', $response->body());
        self::assertSame('admin', $this->session->getAuth()['role_kode'] ?? null);

        // Sekarang simulasi akun dinonaktifkan oleh Admin di DB
        $deactivatingAuthMiddleware = new AuthMiddleware(
            session: $this->session,
            flash: $flash,
            router: $router,
            userStatusLoader: static fn (int $id): array => [
                'id' => $id,
                'role_kode' => AuthConfig::ROLE_ADMIN,
                'role_nama' => 'Admin',
                'nama_lengkap' => 'Sari Updated',
                'username' => 'sari',
                'is_active' => false,
            ]
        );

        $blockedResponse = $deactivatingAuthMiddleware->handle($request, static fn (): Response => Response::html('ok'));
        self::assertSame(302, $blockedResponse->statusCode());
        self::assertSame('/login', $blockedResponse->header('Location'));
        self::assertFalse($this->session->isAuthenticated());
    }

    public function testGuestMiddlewareRedirectsAuthenticatedUserToDashboard(): void
    {
        $this->session->setAuth([
            'user_id' => 1,
            'role_kode' => AuthConfig::ROLE_ADMIN,
            'nama_lengkap' => 'Admin',
            'last_activity_at' => time(),
        ]);

        $router = new Router();
        $router->get('/dashboard', static fn (): Response => Response::html('dash'))->name('dashboard.index');

        $guest = new GuestMiddleware($this->session, $router);
        $response = $guest->handle(
            new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/login']),
            static fn (): Response => Response::html('login-form')
        );

        self::assertSame(302, $response->statusCode());
        self::assertSame('/dashboard', $response->header('Location'));
    }

    public function testRequestValidatedPaginationEnforcesSafeBounds(): void
    {
        $request = new Request(query: ['page' => '-3', 'per_page' => '9999']);
        self::assertSame([
            'page' => 1,
            'per_page' => 10,
            'offset' => 0,
        ], $request->validatedPagination());

        $valid = new Request(query: ['page' => '3', 'per_page' => '25']);
        self::assertSame([
            'page' => 3,
            'per_page' => 25,
            'offset' => 50,
        ], $valid->validatedPagination());
    }

    public function testRoutesConfigRegistersNamedRoutesAndApplicationHandlesErrors(): void
    {
        $rootDir = dirname(__DIR__, 3);
        $container = Container::createDefault($rootDir);
        $container->instance(AppConfig::class, new AppConfig(env: 'production', debug: false));
        $container->instance(SessionManager::class, $this->session);
        $container->instance(Logger::class, new Logger(sys_get_temp_dir() . '/aldo_inv_test.log'));

        $app = Application::boot($rootDir, $container, registerErrorHandlers: false);
        $router = $app->router();

        self::assertTrue($router->hasNamedRoute('auth.login'));
        self::assertTrue($router->hasNamedRoute('dashboard.index'));
        self::assertTrue($router->hasNamedRoute('barang.operational.update'));
        self::assertTrue($router->hasNamedRoute('barang_keluar.void'));
        self::assertTrue($router->hasNamedRoute('laporan.export'));

        // Rute tak dikenal memicu respons 404 dengan security headers lengkap
        $notFoundResponse = $app->run(new Request(server: [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/rute-tidak-terdaftar',
        ]));

        self::assertSame(404, $notFoundResponse->statusCode());
        self::assertSame('nosniff', $notFoundResponse->header('X-Content-Type-Options'));
        self::assertSame('SAMEORIGIN', $notFoundResponse->header('X-Frame-Options'));

        // Exception 500 di mode production tidak membocorkan detail stack trace
        $errorResponse = $app->handleException(
            new \RuntimeException('Secret DB failure password=abc'),
            new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/dashboard'])
        );

        self::assertSame(500, $errorResponse->statusCode());
        self::assertStringNotContainsString('Secret DB failure', $errorResponse->body());
        self::assertStringContainsString('Kode Referensi', $errorResponse->body());
    }

    public function testViewHelpersEscapeCanAndIcon(): void
    {
        ViewHelpers::bind(
            csrf: $this->csrf,
            flash: new FlashMessage($this->session),
            router: null,
            user: new AuthUser(1, AuthConfig::ROLE_STAFF_GUDANG, 'Staff Gudang', 'Budi')
        );

        self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', e('<script>alert(1)</script>'));
        self::assertTrue(can('staff_gudang'));
        self::assertTrue(can('barang_keluar.create'));
        self::assertFalse(can('admin'));
        self::assertFalse(can('barang_keluar.void'));
        self::assertStringContainsString('<svg ', icon('box', 18, 'nav-icon'));
        self::assertStringContainsString('name="_method" value="PUT"', method_field('put'));

        ViewHelpers::reset();
    }
}
