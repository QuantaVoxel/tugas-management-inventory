<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

use PDO;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Config\DatabaseConfig;
use Venom\AldoInventoryManagement\Middleware\AuthMiddleware;
use Venom\AldoInventoryManagement\Middleware\CsrfMiddleware;
use Venom\AldoInventoryManagement\Middleware\GuestMiddleware;

/**
 * Service Container / DI factory sederhana dengan dukungan singleton dan auto-wiring kelas.
 */
final class Container
{
    /** @var array<string, callable> */
    private array $bindings = [];

    /** @var array<string, bool> */
    private array $singletons = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @var array<string, bool> */
    private array $resolving = [];

    public static function createDefault(string $basePath): self
    {
        $container = new self();
        $root = rtrim($basePath, '/');

        $container->instance(self::class, $container);

        $container->singleton(AppConfig::class, static fn (): AppConfig => AppConfig::fromEnv());
        $container->singleton(DatabaseConfig::class, static fn (): DatabaseConfig => DatabaseConfig::fromEnv());
        $container->singleton(AuthConfig::class, static fn (): AuthConfig => AuthConfig::fromEnv());

        $container->singleton(Logger::class, static fn (): Logger => Logger::default($root));
        $container->singleton(SessionManager::class, static fn (self $c): SessionManager => new SessionManager(
            $c->get(AuthConfig::class)
        ));
        $container->singleton(FlashMessage::class, static fn (self $c): FlashMessage => new FlashMessage(
            $c->get(SessionManager::class)
        ));
        $container->singleton(CsrfTokenManager::class, static fn (self $c): CsrfTokenManager => new CsrfTokenManager(
            $c->get(SessionManager::class)
        ));

        $dbConnectionClass = 'Venom\\AldoInventoryManagement\\Core\\Database\\DatabaseConnection';
        if (class_exists($dbConnectionClass)) {
            $container->singleton($dbConnectionClass, static function (self $c) use ($dbConnectionClass): object {
                /** @var DatabaseConfig $dbConfig */
                $dbConfig = $c->get(DatabaseConfig::class);
                /** @var AppConfig $appConfig */
                $appConfig = $c->get(AppConfig::class);

                return $dbConnectionClass::instance($dbConfig, $appConfig->timezone);
            });
        }

        $container->singleton(PDO::class, static function (self $c) use ($dbConnectionClass): PDO {
            if (class_exists($dbConnectionClass)) {
                /** @var object $connection */
                $connection = $c->get($dbConnectionClass);

                return $connection->pdo();
            }

            /** @var DatabaseConfig $dbConfig */
            $dbConfig = $c->get(DatabaseConfig::class);
            /** @var AppConfig $appConfig */
            $appConfig = $c->get(AppConfig::class);

            return self::createPdo($dbConfig, $appConfig);
        });

        $dialectInterface = 'Venom\\AldoInventoryManagement\\Core\\Database\\DatabaseDialectInterface';
        if (interface_exists($dialectInterface)) {
            $container->singleton($dialectInterface, static function (self $c) use ($dbConnectionClass): object {
                if (class_exists($dbConnectionClass)) {
                    /** @var object $connection */
                    $connection = $c->get($dbConnectionClass);

                    return $connection->dialect();
                }

                /** @var DatabaseConfig $dbConfig */
                $dbConfig = $c->get(DatabaseConfig::class);
                $pgsqlClass = 'Venom\\AldoInventoryManagement\\Core\\Database\\PgsqlDialect';
                $mysqlClass = 'Venom\\AldoInventoryManagement\\Core\\Database\\MysqlDialect';

                if ($dbConfig->isPgsql() && class_exists($pgsqlClass)) {
                    return new $pgsqlClass();
                }

                if ($dbConfig->isMysql() && class_exists($mysqlClass)) {
                    return new $mysqlClass();
                }

                throw new RuntimeException('Implementasi DatabaseDialectInterface tidak ditemukan.');
            });
        }

        $txClass = 'Venom\\AldoInventoryManagement\\Core\\Database\\TransactionManager';
        if (class_exists($txClass)) {
            $container->singleton($txClass, static fn (self $c): object => new $txClass(
                $c->get(PDO::class)
            ));
        }

        $container->singleton(Router::class, static fn (self $c): Router => new Router(
            container: $c,
            csrf: $c->get(CsrfTokenManager::class),
        ));

        $container->singleton(View::class, static fn (self $c): View => new View(
            viewsPath: $root . '/src/Views',
            csrf: $c->get(CsrfTokenManager::class),
            flash: $c->get(FlashMessage::class),
            router: $c->get(Router::class),
            appConfig: $c->get(AppConfig::class),
            databaseConfig: $c->get(DatabaseConfig::class),
        ));

        $container->singleton(GuestMiddleware::class, static fn (self $c): GuestMiddleware => new GuestMiddleware(
            session: $c->get(SessionManager::class),
            router: $c->get(Router::class),
        ));

        $container->singleton(CsrfMiddleware::class, static fn (self $c): CsrfMiddleware => new CsrfMiddleware(
            csrf: $c->get(CsrfTokenManager::class),
        ));

        $container->singleton(AuthMiddleware::class, static fn (self $c): AuthMiddleware => new AuthMiddleware(
            session: $c->get(SessionManager::class),
            flash: $c->get(FlashMessage::class),
            router: $c->get(Router::class),
            userStatusLoader: static fn (int $userId): ?array => self::loadActiveUserStatus($c, $userId),
        ));

        self::registerModuleBindings($container);

        return $container;
    }

    public function set(string $id, callable $factory): void
    {
        $this->bindings[$id] = $factory;
        $this->singletons[$id] = false;
        unset($this->instances[$id]);
    }

    public function singleton(string $id, callable $factory): void
    {
        $this->bindings[$id] = $factory;
        $this->singletons[$id] = true;
        unset($this->instances[$id]);
    }

    public function instance(string $id, mixed $instance): void
    {
        $this->instances[$id] = $instance;
        $this->singletons[$id] = true;
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->instances) || array_key_exists($id, $this->bindings);
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (isset($this->resolving[$id])) {
            throw new RuntimeException(sprintf("Circular dependency terdeteksi saat me-resolve '%s'.", $id));
        }

        $this->resolving[$id] = true;

        try {
            if (isset($this->bindings[$id])) {
                $resolved = ($this->bindings[$id])($this);
            } elseif (class_exists($id)) {
                $resolved = $this->autowire($id);
            } else {
                throw new RuntimeException(sprintf("Dependensi '%s' tidak terdaftar di Container.", $id));
            }

            if ($this->singletons[$id] ?? false) {
                $this->instances[$id] = $resolved;
            }

            return $resolved;
        } finally {
            unset($this->resolving[$id]);
        }
    }

    /**
     * @param class-string $className
     */
    private function autowire(string $className): object
    {
        $reflection = new ReflectionClass($className);
        if (!$reflection->isInstantiable()) {
            throw new RuntimeException(sprintf("Kelas '%s' tidak dapat diinstansiasi.", $className));
        }

        $constructor = $reflection->getConstructor();
        if ($constructor === null || $constructor->getNumberOfParameters() === 0) {
            return new $className();
        }

        $args = [];
        foreach ($constructor->getParameters() as $param) {
            $type = $param->getType();

            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $dependencyClass = $type->getName();
                try {
                    $args[] = $this->get($dependencyClass);
                    continue;
                } catch (RuntimeException $exception) {
                    if ($param->isDefaultValueAvailable()) {
                        $args[] = $param->getDefaultValue();
                        continue;
                    }
                    if ($type->allowsNull()) {
                        $args[] = null;
                        continue;
                    }
                    throw $exception;
                }
            }

            if ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
                continue;
            }

            if ($type !== null && $type->allowsNull()) {
                $args[] = null;
                continue;
            }

            throw new RuntimeException(
                sprintf(
                    "Parameter '%s' pada '%s::__construct()' tidak dapat di-autowire.",
                    $param->getName(),
                    $className
                )
            );
        }

        return $reflection->newInstanceArgs($args);
    }

    private static function createPdo(DatabaseConfig $dbConfig, AppConfig $appConfig): PDO
    {
        $connectionClass = 'Venom\\AldoInventoryManagement\\Core\\Database\\DatabaseConnection';
        if (class_exists($connectionClass)) {
            return $connectionClass::connect($dbConfig, $appConfig->timezone);
        }

        $pdo = new PDO(
            $dbConfig->dsn(),
            $dbConfig->username,
            $dbConfig->password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]
        );

        $safeTimezone = str_replace("'", '', $appConfig->timezone);
        if ($dbConfig->isPgsql()) {
            $pdo->exec("SET client_encoding = 'UTF8'");
            $pdo->exec(sprintf("SET TIME ZONE '%s'", $safeTimezone));
        } else {
            $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        }

        return $pdo;
    }

    /**
     * Memuat status aktif dan peran terkini pengguna langsung dari DB untuk AuthMiddleware.
     *
     * @return array{
     *     id: int,
     *     role_kode: string,
     *     role_nama: string,
     *     nama_lengkap: string,
     *     username: string,
     *     email: string,
     *     is_active: bool
     * }|null
     */
    private static function loadActiveUserStatus(self $container, int $userId): ?array
    {
        $userRepoClass = 'Venom\\AldoInventoryManagement\\Repositories\\UserRepository';
        if (class_exists($userRepoClass)) {
            $repo = $container->get($userRepoClass);
            if (is_object($repo) && method_exists($repo, 'findAuthStatusById')) {
                /** @var array<string, mixed>|null $row */
                $row = $repo->findAuthStatusById($userId);

                return is_array($row) ? self::normalizeAuthRow($row) : null;
            }
        }

        /** @var PDO $pdo */
        $pdo = $container->get(PDO::class);
        $stmt = $pdo->prepare(
            'SELECT u.id, u.nama_lengkap, u.username, u.email, u.is_active, '
            . 'r.kode_role AS role_kode, r.nama_role AS role_nama '
            . 'FROM users u '
            . 'INNER JOIN roles r ON r.id = u.role_id '
            . 'WHERE u.id = :id '
            . 'LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        return self::normalizeAuthRow($row);
    }

    /**
     * @param array<string, mixed> $row
     * @return array{
     *     id: int,
     *     role_kode: string,
     *     role_nama: string,
     *     nama_lengkap: string,
     *     username: string,
     *     email: string,
     *     is_active: bool
     * }
     */
    private static function normalizeAuthRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'role_kode' => (string) ($row['role_kode'] ?? $row['kode_role'] ?? ''),
            'role_nama' => (string) ($row['role_nama'] ?? $row['nama_role'] ?? ''),
            'nama_lengkap' => (string) ($row['nama_lengkap'] ?? ''),
            'username' => (string) ($row['username'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'is_active' => self::castBool($row['is_active'] ?? false),
        ];
    }

    private static function castBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 't', 'true', 'yes', 'on'], true);
        }

        return false;
    }

    private static function registerModuleBindings(self $container): void
    {
        $singletonClasses = [
            'Venom\\AldoInventoryManagement\\Repositories\\RoleRepository',
            'Venom\\AldoInventoryManagement\\Repositories\\UserRepository',
            'Venom\\AldoInventoryManagement\\Repositories\\KategoriBarangRepository',
            'Venom\\AldoInventoryManagement\\Repositories\\LokasiRepository',
            'Venom\\AldoInventoryManagement\\Repositories\\PemasokRepository',
            'Venom\\AldoInventoryManagement\\Repositories\\BarangRepository',
            'Venom\\AldoInventoryManagement\\Repositories\\BarangMasukRepository',
            'Venom\\AldoInventoryManagement\\Repositories\\BarangKeluarRepository',
            'Venom\\AldoInventoryManagement\\Repositories\\LaporanRepository',
            'Venom\\AldoInventoryManagement\\Services\\AuthService',
            'Venom\\AldoInventoryManagement\\Services\\UserService',
            'Venom\\AldoInventoryManagement\\Services\\KategoriBarangService',
            'Venom\\AldoInventoryManagement\\Services\\LokasiService',
            'Venom\\AldoInventoryManagement\\Services\\PemasokService',
            'Venom\\AldoInventoryManagement\\Services\\BarangService',
            'Venom\\AldoInventoryManagement\\Services\\BarangMasukService',
            'Venom\\AldoInventoryManagement\\Services\\BarangKeluarService',
            'Venom\\AldoInventoryManagement\\Services\\DashboardService',
            'Venom\\AldoInventoryManagement\\Services\\LaporanService',
        ];

        foreach ($singletonClasses as $class) {
            if (class_exists($class)) {
                $container->singleton($class, static fn (self $c): object => $c->autowire($class));
            }
        }
    }
}
