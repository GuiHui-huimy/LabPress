<?php
declare(strict_types=1);

namespace LabPress\Contracts;

/**
 * Site search contract.
 *
 * The default implementation is a small SQL-backed search over the built-in
 * content tables. A plugin can replace it with Meilisearch/Elasticsearch/etc.
 */
interface SearchInterface
{
    /**
     * @return array<int,array{type:string,id:int|string,title:string,snippet:string,url:string,score:int}>
     */
    public function search(string $query, int $limit = 20, ?string $locale = null): array;
}
