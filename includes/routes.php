<?php
declare(strict_types=1);

/**
 * Core route declarations.
 *
 * This file is loaded after active plugins, so a plugin route with the same
 * path wins. Core page aliases will be registered here as templates move to
 * root-relative assets; until then, `/index.php`, `/news.php` etc. keep serving
 * directly and routing is used for plugin front/API paths.
 */

use LabPress\Content\ContentApi;
use LabPress\Routing\Router;

Router::get('/api/v1/content/{type}', [ContentApi::class, 'index'], [
    'name' => 'content.api.index',
    'api' => true,
]);

Router::get('/api/v1/content/{type}/{id}', [ContentApi::class, 'show'], [
    'name' => 'content.api.show',
    'api' => true,
]);

