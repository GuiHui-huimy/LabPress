<?php
declare(strict_types=1);

namespace LabPress\Content;

use LabPress\Guard;
use LabPress\Http\Reply;
use LabPress\Http\Request;
use RuntimeException;

/**
 * Read-only generic content API mounted at /api/v1/content/{type}.
 */
final class ContentApi
{
    public static function index(Request $request, array $params): Reply
    {
        $type = ContentTypes::get((string)($params['type'] ?? ''));
        if ($type === null || !$type->apiEnabled()) {
            return self::notFound();
        }
        if (!$type->apiPublic() && !Guard::hasPermission($type->apiPermission())) {
            return Reply::json(['ok' => false, 'error' => ['code' => 'E_FORBIDDEN']], 403);
        }
        try {
            $page = ContentRepository::paginate($type->key(), [
                'page' => max(1, (int)$request->queryParam('page', 1)),
                'per_page' => max(1, min(100, (int)$request->queryParam('per_page', $type->perPage()))),
                'search' => (string)$request->queryParam('search', ''),
            ]);
        } catch (RuntimeException $e) {
            return Reply::json(['ok' => false, 'error' => ['code' => 'E_CONTENT', 'message' => $e->getMessage()]], 500);
        }
        return Reply::json([
            'ok' => true,
            'data' => $page['items'],
            'meta' => [
                'type' => $type->key(),
                'total' => $page['total'],
                'page' => $page['page'],
                'per_page' => $page['per_page'],
                'pages' => $page['pages'],
            ],
        ]);
    }

    public static function show(Request $request, array $params): Reply
    {
        $type = ContentTypes::get((string)($params['type'] ?? ''));
        if ($type === null || !$type->apiEnabled()) {
            return self::notFound();
        }
        if (!$type->apiPublic() && !Guard::hasPermission($type->apiPermission())) {
            return Reply::json(['ok' => false, 'error' => ['code' => 'E_FORBIDDEN']], 403);
        }
        $item = ContentRepository::find($type->key(), (string)($params['id'] ?? ''));
        if ($item === null) {
            return self::notFound();
        }
        return Reply::json(['ok' => true, 'data' => $item]);
    }

    private static function notFound(): Reply
    {
        return Reply::json(['ok' => false, 'error' => ['code' => 'E_NOT_FOUND', 'message' => 'Content not found']], 404);
    }
}
