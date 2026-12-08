<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Models\Role;
use Venom\AldoInventoryManagement\Models\User;

/**
 * Halaman Manajemen Pengguna & Peran (Khusus Admin).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var list<User> $users
 * @var list<Role> $roles
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array{search: string, role_id: string, status: string, sort: string, dir: string} $filters
 * @var int $currentUserId
 */

$search = (string) ($filters['search'] ?? '');
$roleIdFilter = (string) ($filters['role_id'] ?? '');
$statusFilter = (string) ($filters['status'] ?? '');
$currentSort = (string) ($filters['sort'] ?? 'nama_lengkap');
$currentDir = strtoupper((string) ($filters['dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

$hasActiveFilters = $search !== '' || $roleIdFilter !== '' || $statusFilter !== '';

$activeQuery = array_filter([
    'search' => $search,
    'role_id' => $roleIdFilter,
    'status' => $statusFilter,
    'sort' => $currentSort,
    'dir' => $currentDir,
], static fn (string $value): bool => $value !== '');

$buildSortUrl = static function (string $column) use ($search, $roleIdFilter, $statusFilter, $currentSort, $currentDir, $pagination): string {
    $nextDir = ($currentSort === $column && $currentDir === 'ASC') ? 'DESC' : 'ASC';

    return route('users.index', [], array_filter([
        'search' => $search,
        'role_id' => $roleIdFilter,
        'status' => $statusFilter,
        'sort' => $column,
        'dir' => $nextDir,
        'per_page' => (string) ($pagination['per_page'] ?? 10),
    ], static fn (string $value): bool => $value !== ''));
};

$roleMeta = static function (string $kodeRole, string $namaRole): array {
    return match ($kodeRole) {
        AuthConfig::ROLE_ADMIN => [
            'badgeClass' => 'badge--dark',
            'scopeLabel' => 'Akses Penuh',
            'fallbackDesc' => 'Mengelola master data, transaksi, pembatalan (void), laporan, serta pengguna & peran.',
            'label' => $namaRole !== '' ? $namaRole : 'Admin',
        ],
        AuthConfig::ROLE_STAFF_GUDANG => [
            'badgeClass' => 'badge--positive',
            'scopeLabel' => 'Operasional',
            'fallbackDesc' => 'Mencatat transaksi barang masuk/keluar, update info operasional barang, dan laporan operasional.',
            'label' => $namaRole !== '' ? $namaRole : 'Staff Gudang',
        ],
        AuthConfig::ROLE_PIMPINAN => [
            'badgeClass' => 'badge--info',
            'scopeLabel' => 'Baca-Saja',
            'fallbackDesc' => 'Memantau dashboard ringkasan, daftar barang/transaksi, laporan lengkap, dan ekspor CSV.',
            'label' => $namaRole !== '' ? $namaRole : 'Pimpinan',
        ],
        default => [
            'badgeClass' => 'badge--neutral',
            'scopeLabel' => 'Peran',
            'fallbackDesc' => 'Peran pengguna internal sistem inventaris.',
            'label' => $namaRole !== '' ? $namaRole : $kodeRole,
        ],
    };
};

$formatLastLogin = static function (?string $timestamp): string {
    if ($timestamp === null || trim($timestamp) === '') {
        return 'Belum pernah';
    }

    try {
        return (new DateTimeImmutable($timestamp))->format('d M Y, H:i');
    } catch (Throwable) {
        return $timestamp;
    }
};
?>
<section aria-label="Ringkasan Peran Sistem">
    <div class="grid-3">
        <?php foreach ($roles as $role): ?>
            <?php
            $meta = $roleMeta($role->kodeRole, $role->namaRole);
            $description = ($role->deskripsi !== null && trim($role->deskripsi) !== '')
                ? $role->deskripsi
                : $meta['fallbackDesc'];
            $isRoleFiltered = $roleIdFilter === (string) $role->id;
            ?>
            <article class="card card--compact role-summary-card">
                <div class="role-summary-header">
                    <h2 class="card-title"><?= e($meta['label']) ?></h2>
                    <span class="badge <?= e($meta['badgeClass']) ?>">
                        <?= icon('shield', 12) ?>
                        <span><?= e($meta['scopeLabel']) ?></span>
                    </span>
                </div>

                <p class="role-summary-desc"><?= e($description) ?></p>

                <div class="role-summary-footer">
                    <div>
                        <span class="role-summary-count tabular-nums"><?= e((string) $role->activeUsers) ?></span>
                        <span class="role-summary-total">
                            aktif · <span class="tabular-nums"><?= e((string) $role->totalUsers) ?></span> total
                        </span>
                    </div>

                    <?php if ($isRoleFiltered): ?>
                        <a href="<?= e(route('users.index')) ?>" class="chip is-active">
                            <span>Sedang difilter</span>
                        </a>
                    <?php else: ?>
                        <a
                            href="<?= e(route('users.index', [], ['role_id' => (string) $role->id])) ?>"
                            class="chip"
                            aria-label="Filter pengguna dengan peran <?= e($meta['label']) ?>"
                        >
                            <span>Filter peran</span>
                        </a>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="card" aria-labelledby="users-list-heading">
    <div class="card-header">
        <div>
            <h2 id="users-list-heading" class="card-title">Daftar Akun Pengguna</h2>
            <p class="card-subtitle tabular-nums">
                Total <?= e((string) ($pagination['total'] ?? 0)) ?> pengguna sesuai filter aktif.
            </p>
        </div>

        <a href="<?= e(route('users.create')) ?>" class="btn btn--dark">
            <?= icon('plus', 16) ?>
            <span>Tambah Pengguna</span>
        </a>
    </div>

    <form method="GET" action="<?= e(route('users.index')) ?>" class="filter-toolbar" role="search">
        <input type="hidden" name="per_page" value="<?= e((string) ($pagination['per_page'] ?? 10)) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="users-filter-search" class="form-label">Pencarian</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="users-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari nama lengkap, username, atau email..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="users-filter-role" class="form-label">Peran</label>
                <select id="users-filter-role" name="role_id" class="form-control">
                    <option value="">Semua Peran</option>
                    <?php foreach ($roles as $role): ?>
                        <option
                            value="<?= e((string) $role->id) ?>"
                            <?= $roleIdFilter === (string) $role->id ? 'selected' : '' ?>
                        >
                            <?= e($role->namaRole) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-field">
                <label for="users-filter-status" class="form-label">Status Akun</label>
                <select id="users-filter-status" name="status" class="form-control">
                    <option value="">Semua Status</option>
                    <option value="aktif"<?= in_array(strtolower($statusFilter), ['aktif', 'active', '1', 'true'], true) ? ' selected' : '' ?>>
                        Aktif
                    </option>
                    <option value="nonaktif"<?= in_array(strtolower($statusFilter), ['nonaktif', 'inactive', '0', 'false'], true) ? ' selected' : '' ?>>
                        Nonaktif
                    </option>
                </select>
            </div>

            <div class="filter-field">
                <span class="form-label sr-only">Aksi filter</span>
                <div class="topbar-actions">
                    <button type="submit" class="btn btn--dark">Terapkan</button>
                    <?php if ($hasActiveFilters): ?>
                        <a href="<?= e(route('users.index')) ?>" class="btn btn--outline">Reset Filter</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <?php if ($users === []): ?>
        <?php if ($hasActiveFilters): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('search', 24) ?>
                </div>
                <h3 class="empty-state-title">Tidak ada pengguna yang cocok</h3>
                <p class="empty-state-desc">
                    Tidak ditemukan akun pengguna yang sesuai dengan kata kunci atau filter peran/status yang dipilih.
                </p>
                <a href="<?= e(route('users.index')) ?>" class="btn btn--outline">Reset Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('users', 24) ?>
                </div>
                <h3 class="empty-state-title">Belum ada data pengguna</h3>
                <p class="empty-state-desc">
                    Tambahkan akun Admin, Staff Gudang, atau Pimpinan agar tim operasional dapat masuk ke sistem.
                </p>
                <a href="<?= e(route('users.create')) ?>" class="btn btn--dark">
                    <?= icon('plus', 16) ?>
                    <span>Tambah Pengguna Pertama</span>
                </a>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('nama_lengkap')) ?>" class="sort-link<?= $currentSort === 'nama_lengkap' ? ' is-sorted' : '' ?>">
                                <span>Nama Lengkap</span>
                                <?php if ($currentSort === 'nama_lengkap'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('username')) ?>" class="sort-link<?= $currentSort === 'username' ? ' is-sorted' : '' ?>">
                                <span>Username</span>
                                <?php if ($currentSort === 'username'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('email')) ?>" class="sort-link<?= $currentSort === 'email' ? ' is-sorted' : '' ?>">
                                <span>Email</span>
                                <?php if ($currentSort === 'email'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('role_nama')) ?>" class="sort-link<?= $currentSort === 'role_nama' ? ' is-sorted' : '' ?>">
                                <span>Peran</span>
                                <?php if ($currentSort === 'role_nama'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('is_active')) ?>" class="sort-link<?= $currentSort === 'is_active' ? ' is-sorted' : '' ?>">
                                <span>Status</span>
                                <?php if ($currentSort === 'is_active'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('last_login_at')) ?>" class="sort-link<?= $currentSort === 'last_login_at' ? ' is-sorted' : '' ?>">
                                <span>Login Terakhir</span>
                                <?php if ($currentSort === 'last_login_at'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col" class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $item): ?>
                        <?php
                        $isSelf = $item->id === $currentUserId;
                        $uRoleMeta = $roleMeta($item->roleKode, $item->roleNama);
                        ?>
                        <tr>
                            <td>
                                <span class="cell-primary"><?= e($item->namaLengkap) ?></span>
                                <?php if ($isSelf): ?>
                                    <span class="cell-sub">Akun Anda saat ini</span>
                                <?php endif; ?>
                            </td>
                            <td class="font-mono">@<?= e($item->username) ?></td>
                            <td><?= e($item->email) ?></td>
                            <td>
                                <span class="badge <?= e($uRoleMeta['badgeClass']) ?>">
                                    <?= icon('shield', 12) ?>
                                    <span><?= e($uRoleMeta['label']) ?></span>
                                </span>
                            </td>
                            <td>
                                <?php if ($item->isActive): ?>
                                    <span class="badge badge--positive">
                                        <span aria-hidden="true">●</span>
                                        <span>Aktif</span>
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge--neutral">
                                        <span aria-hidden="true">✕</span>
                                        <span>Nonaktif</span>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="tabular-nums text-muted"><?= e($formatLastLogin($item->lastLoginAt)) ?></td>
                            <td class="text-right">
                                <div class="table-action-cell">
                                    <div class="table-actions">
                                        <a
                                            href="<?= e(route('users.edit', ['id' => $item->id])) ?>"
                                            class="btn btn--outline btn--sm"
                                        >
                                            <?= icon('edit', 14) ?>
                                            <span>Edit</span>
                                        </a>

                                        <?php if ($isSelf): ?>
                                            <button
                                                type="button"
                                                class="btn btn--danger-outline btn--sm"
                                                disabled
                                                aria-disabled="true"
                                                title="Anda tidak dapat menonaktifkan akun sendiri"
                                            >
                                                <span>Nonaktifkan</span>
                                            </button>
                                        <?php else: ?>
                                            <button
                                                type="button"
                                                class="btn <?= $item->isActive ? 'btn--danger-outline' : 'btn--outline' ?> btn--sm"
                                                data-dialog-open="user-toggle-dialog"
                                                data-dialog-title="<?= e($item->isActive ? 'Nonaktifkan Akun Pengguna' : 'Aktifkan Akun Pengguna') ?>"
                                                data-dialog-message="<?= e($item->isActive
                                                    ? sprintf('Akun %s (@%s) akan dinonaktifkan dan tidak dapat masuk ke sistem hingga diaktifkan kembali.', $item->namaLengkap, $item->username)
                                                    : sprintf('Akun %s (@%s) akan diaktifkan kembali sehingga dapat masuk ke sistem.', $item->namaLengkap, $item->username)) ?>"
                                                data-dialog-action="<?= e(route('users.toggle', ['id' => $item->id])) ?>"
                                                data-dialog-method="PATCH"
                                                data-dialog-confirm-label="<?= e($item->isActive ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan') ?>"
                                                data-dialog-confirm-variant="<?= e($item->isActive ? 'danger' : 'dark') ?>"
                                            >
                                                <span><?= e($item->isActive ? 'Nonaktifkan' : 'Aktifkan') ?></span>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($isSelf): ?>
                                        <span class="self-lockout-hint">Anda tidak dapat menonaktifkan akun sendiri</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= $view->partial('partials/pagination', [
            'pagination' => $pagination,
            'routeName' => 'users.index',
            'queryParams' => $activeQuery,
            'itemLabel' => 'pengguna',
        ]) ?>
    <?php endif; ?>
</section>

<dialog
    id="user-toggle-dialog"
    class="modal-dialog"
    aria-labelledby="user-toggle-dialog-title"
    aria-describedby="user-toggle-dialog-message"
>
    <div class="modal-header">
        <h3 id="user-toggle-dialog-title" class="modal-title" data-dialog-title-target>
            Konfirmasi Status Pengguna
        </h3>
        <button type="button" class="modal-close" data-dialog-close aria-label="Tutup dialog">
            <?= icon('x', 18) ?>
        </button>
    </div>

    <form method="POST" action="">
        <?= csrf_field() ?>
        <?= method_field('PATCH') ?>

        <div class="modal-body">
            <div class="modal-warning-box">
                <?= icon('alert-triangle', 18) ?>
                <p id="user-toggle-dialog-message" class="modal-message" data-dialog-message-target>
                    Apakah Anda yakin ingin mengubah status aktif akun pengguna ini?
                </p>
            </div>
        </div>

        <div class="modal-footer">
            <button type="button" class="btn btn--outline" data-dialog-close>Batal</button>
            <button type="submit" class="btn btn--danger" data-dialog-confirm-btn data-loading-text="Memproses...">
                Ya, Lanjutkan
            </button>
        </div>
    </form>
</dialog>
