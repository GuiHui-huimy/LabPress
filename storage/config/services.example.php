<?php
declare(strict_types=1);

/**
 * Optional service overrides for v1.4.0+.
 *
 * Copy this file to `storage/config/services.php` and point each entry at a
 * class implementing the matching contract. This layer is explicit: it wins
 * over plugin providers and locks the service name.
 *
 * return [
 *     'i18n' => [
 *         'class' => \App\I18n\CachedTranslator::class,
 *         'priority' => 100,
 *         'params' => [],
 *     ],
 *     'search' => [
 *         'class' => \App\Search\MeilisearchAdapter::class,
 *     ],
 * ];
 */
return [];
