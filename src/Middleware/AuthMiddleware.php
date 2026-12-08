<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Middleware;

use Closure;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Core\AuthUser;
use Venom\AldoInventoryManagement\Core\FlashMessage;
use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Core\Router;
use Venom\AldoInventoryManagement\Core\SessionManager;

/**
 * Memvalidasi sesi aktif, idle timeout, serta re-verifikasi status is_active dan role_kode dari database.
 */
final class AuthMiddleware implements MiddlewareInterface
{
    private ?Closure $userStatusLoader;

    /**
     * @param (callable(int): (?array<string, mixed>))|null $userStatusLoader
     */
    public function __construct(
        private readonly SessionManager $session,
        private readonly ?FlashMessage $flash = null,
        private readonly ?Router $router = null,
        ?callable $userStatusLoader = null,
    ) {
        $this->userStatusLoader = $userStatusLoader !== null
            ? Closure::fromCallable($userStatusLoader)
            : null;
    }

    public function handle(Request $request, callable $next): Response
    {
        $auth = $this->session->getAuth();
        if ($auth === null || $auth['user_id'] <= 0) {
            return $this->unauthenticatedResponse($request, null);
        }

        if ($this->session->isIdleExpired()) {
            $this->session->clearAuth();
            $this->session->regenerate();

            return $this->unauthenticatedResponse(
                $request,
                'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan masuk kembali.'
            );
        }

        $authUser = $this->resolveAndVerifyUser($auth);
        if ($authUser === null) {
            $this->session->clearAuth();
            $this->session->regenerate();

            return $this->unauthenticatedResponse(
                $request,
                'Sesi dihentikan karena akun Anda tidak ditemukan atau telah dinonaktifkan.'
            );
        }

        $this->session->touchActivity();
        $request->setUser($authUser);

        return $next($request);
    }

    /**
     * @param array{
     *     user_id: int,
     *     role_kode: string,
     *     role_nama: string,
     *     nama_lengkap: string,
     *     username: string,
     *     last_activity_at: int,
     *     logged_in_at: int
     * } $auth
     */
    private function resolveAndVerifyUser(array $auth): ?AuthUser
    {
        if ($this->userStatusLoader === null) {
            return new AuthUser(
                id: $auth['user_id'],
                roleKode: $auth['role_kode'],
                roleNama: $auth['role_nama'],
                namaLengkap: $auth['nama_lengkap'],
                username: $auth['username'],
            );
        }

        $fresh = ($this->userStatusLoader)($auth['user_id']);
        if (!is_array($fresh) || !((bool) ($fresh['is_active'] ?? false))) {
            return null;
        }

        $roleKode = (string) ($fresh['role_kode'] ?? $fresh['kode_role'] ?? '');
        $roleNama = (string) ($fresh['role_nama'] ?? $fresh['nama_role'] ?? AuthConfig::roleLabel($roleKode));
        $namaLengkap = (string) ($fresh['nama_lengkap'] ?? $auth['nama_lengkap']);
        $username = (string) ($fresh['username'] ?? $auth['username']);
        $email = (string) ($fresh['email'] ?? '');

        if ($roleKode === '' || !AuthConfig::isValidRole($roleKode)) {
            return null;
        }

        // Sinkronkan sesi jika Admin mengubah peran atau nama pengguna saat pengguna masih login
        if (
            $roleKode !== $auth['role_kode']
            || $roleNama !== $auth['role_nama']
            || $namaLengkap !== $auth['nama_lengkap']
            || $username !== $auth['username']
        ) {
            $this->session->setAuth([
                'user_id' => $auth['user_id'],
                'role_kode' => $roleKode,
                'role_nama' => $roleNama,
                'nama_lengkap' => $namaLengkap,
                'username' => $username,
                'last_activity_at' => $auth['last_activity_at'],
                'logged_in_at' => $auth['logged_in_at'],
            ]);
        }

        return new AuthUser(
            id: (int) ($fresh['id'] ?? $auth['user_id']),
            roleKode: $roleKode,
            roleNama: $roleNama,
            namaLengkap: $namaLengkap,
            username: $username,
            email: $email,
            isActive: true,
        );
    }

    private function unauthenticatedResponse(Request $request, ?string $message): Response
    {
        if ($request->isAjax()) {
            return Response::json([
                'error' => true,
                'status' => 401,
                'message' => $message ?? 'Silakan masuk terlebih dahulu.',
            ], 401);
        }

        if ($message !== null && $this->flash !== null) {
            $this->flash->warning($message);
        }

        $loginUrl = ($this->router !== null && $this->router->hasNamedRoute('auth.login'))
            ? $this->router->route('auth.login')
            : '/login';

        return Response::redirect($loginUrl);
    }
}
