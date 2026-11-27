<?php
declare(strict_types=1);

namespace LabPress\Contracts;

/**
 * Translation service contract.
 *
 * The core calls this through `Services::get('i18n')`; a plugin may replace it
 * with a different catalog or an external translation provider.
 */
interface I18nInterface
{
    public function translate(string $key, string $module = 'common', ?string $locale = null): string;

    public function locale(): string;

    /**
     * @return array<int,array<string,mixed>>
     */
    public function available(): array;
}
