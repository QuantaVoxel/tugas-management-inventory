<?php

declare(strict_types=1);

/**
 * Kontrol Paginasi Server-Side yang Mempertahankan Seluruh Query Filter Aktif.
 *
 * @var array{
 *     page?: int,
 *     per_page?: int,
 *     perPage?: int,
 *     total?: int,
 *     total_pages?: int,
 *     totalPages?: int
 * }|null $pagination
 * @var string|null $routeName
 * @var array<string, scalar>|null $routeParams
 * @var string|null $baseUrl
 * @var array<string, mixed>|null $queryParams
 * @var list<int>|null $perPageOptions
 * @var string|null $itemLabel
 */

$meta = is_array($pagination ?? null) ? $pagination : [];
$total = max(0, (int) ($meta['total'] ?? 0));
$perPage = max(1, (int) ($meta['per_page'] ?? $meta['perPage'] ?? 10));
$totalPages = max(1, (int) ($meta['total_pages'] ?? $meta['totalPages'] ?? (int) ceil($total / $perPage)));
$currentPage = min($totalPages, max(1, (int) ($meta['page'] ?? 1)));

if ($total === 0) {
    return;
}

$startRow = (($currentPage - 1) * $perPage) + 1;
$endRow = min($total, $currentPage * $perPage);
$resolvedItemLabel = is_string($itemLabel ?? null) && $itemLabel !== '' ? $itemLabel : 'data';

$activeQuery = is_array($queryParams ?? null) ? $queryParams : [];
$resolvedRouteName = is_string($routeName ?? null) && $routeName !== '' ? $routeName : null;
$resolvedRouteParams = is_array($routeParams ?? null) ? $routeParams : [];
$fallbackPath = is_string($baseUrl ?? null) && $baseUrl !== ''
    ? $baseUrl
    : (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
$allowedPerPage = is_array($perPageOptions ?? null) && $perPageOptions !== [] ? $perPageOptions : [10, 25, 50];

$buildPageUrl = static function (int $targetPage, ?int $targetPerPage = null) use (
    $activeQuery,
    $perPage,
    $resolvedRouteName,
    $resolvedRouteParams,
    $fallbackPath
): string {
    $merged = $activeQuery;
    $merged['page'] = $targetPage;
    $merged['per_page'] = $targetPerPage ?? $perPage;

    if ($resolvedRouteName !== null) {
        return route($resolvedRouteName, $resolvedRouteParams, $merged);
    }

    $qs = http_build_query($merged);

    return $qs !== '' ? $fallbackPath . '?' . $qs : $fallbackPath;
};

$formAction = $resolvedRouteName !== null ? route($resolvedRouteName, $resolvedRouteParams) : $fallbackPath;

// Hitung rentang nomor halaman yang ringkas dengan elipsis
$pagesToShow = [];
if ($totalPages <= 7) {
    $pagesToShow = range(1, $totalPages);
} else {
    $pagesToShow[] = 1;
    $windowStart = max(2, $currentPage - 1);
    $windowEnd = min($totalPages - 1, $currentPage + 1);

    if ($windowStart > 2) {
        $pagesToShow[] = '...';
    }
    for ($p = $windowStart; $p <= $windowEnd; $p++) {
        $pagesToShow[] = $p;
    }
    if ($windowEnd < $totalPages - 1) {
        $pagesToShow[] = '...';
    }
    $pagesToShow[] = $totalPages;
}
?>
<div class="pagination-bar no-print">
    <div class="pagination-info tabular-nums">
        Menampilkan <strong><?= e((string) $startRow) ?>–<?= e((string) $endRow) ?></strong>
        dari <strong><?= e((string) $total) ?></strong> <?= e($resolvedItemLabel) ?>
    </div>

    <div class="pagination-controls">
        <form method="GET" action="<?= e($formAction) ?>" class="per-page-form">
            <?php foreach ($activeQuery as $qKey => $qVal): ?>
                <?php
                $keyStr = (string) $qKey;
                if ($keyStr === 'page' || $keyStr === 'per_page') {
                    continue;
                }
                if (is_array($qVal)) {
                    foreach ($qVal as $subKey => $subVal) {
                        if (is_scalar($subVal)) {
                            echo '<input type="hidden" name="' . e($keyStr . '[' . $subKey . ']') . '" value="' . e((string) $subVal) . '">';
                        }
                    }
                    continue;
                }
                if ($qVal !== null && $qVal !== '' && is_scalar($qVal)) {
                    echo '<input type="hidden" name="' . e($keyStr) . '" value="' . e((string) $qVal) . '">';
                }
                ?>
            <?php endforeach; ?>
            <input type="hidden" name="page" value="1">
            <label for="pagination-per-page">Baris:</label>
            <select
                id="pagination-per-page"
                name="per_page"
                class="per-page-select tabular-nums"
                data-auto-submit
            >
                <?php foreach ($allowedPerPage as $opt): ?>
                    <option value="<?= e((string) $opt) ?>"<?= (int) $opt === $perPage ? ' selected' : '' ?>>
                        <?= e((string) $opt) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>

        <?php if ($totalPages > 1): ?>
            <nav aria-label="Navigasi halaman">
                <ul class="pagination-list">
                    <li>
                        <?php if ($currentPage > 1): ?>
                            <a
                                href="<?= e($buildPageUrl($currentPage - 1)) ?>"
                                class="page-btn"
                                aria-label="Halaman sebelumnya"
                            >
                                <?= icon('chevron-left', 14) ?>
                            </a>
                        <?php else: ?>
                            <span class="page-btn is-disabled" aria-disabled="true" aria-label="Halaman sebelumnya">
                                <?= icon('chevron-left', 14) ?>
                            </span>
                        <?php endif; ?>
                    </li>

                    <?php foreach ($pagesToShow as $entry): ?>
                        <?php if ($entry === '...'): ?>
                            <li><span class="page-ellipsis" aria-hidden="true">…</span></li>
                        <?php else: ?>
                            <?php $pageNum = (int) $entry; ?>
                            <li>
                                <a
                                    href="<?= e($buildPageUrl($pageNum)) ?>"
                                    class="page-btn<?= $pageNum === $currentPage ? ' is-active' : '' ?>"
                                    <?= $pageNum === $currentPage ? 'aria-current="page"' : '' ?>
                                >
                                    <?= e((string) $pageNum) ?>
                                </a>
                            </li>
                        <?php endif; ?>
                    <?php endforeach; ?>

                    <li>
                        <?php if ($currentPage < $totalPages): ?>
                            <a
                                href="<?= e($buildPageUrl($currentPage + 1)) ?>"
                                class="page-btn"
                                aria-label="Halaman berikutnya"
                            >
                                <?= icon('chevron-right', 14) ?>
                            </a>
                        <?php else: ?>
                            <span class="page-btn is-disabled" aria-disabled="true" aria-label="Halaman berikutnya">
                                <?= icon('chevron-right', 14) ?>
                            </span>
                        <?php endif; ?>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    </div>
</div>
