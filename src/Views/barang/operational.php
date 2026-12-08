<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\Lokasi;

/**
 * Wrapper View untuk Update Info Operasional Barang (Staff Gudang / Admin).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var Barang $barang
 * @var list<Lokasi> $locations
 * @var array<string, string> $kondisiOptions
 * @var string $formAction
 * @var string $formMethod
 */

echo $view->partial('barang/form', [
    'mode' => 'operational',
    'barang' => $barang,
    'locations' => $locations,
    'kondisiOptions' => $kondisiOptions ?? Barang::KONDISI_LABELS,
    'formAction' => $formAction,
    'formMethod' => $formMethod ?? 'PATCH',
]);
