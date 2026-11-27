<?php
declare(strict_types=1);

namespace LabPress\Service;

use LabPress\Contracts\I18nInterface;
use LabPress\Hooks;
use LabPress\I18n\Translator;

/**
 * Default translation service backed by the v1.3.0 Translator and Repository.
 */
final class CoreI18n implements I18nInterface
{
    public function translate(string $key, string $module = 'common', ?string $locale = null): string
    {
        $locale = $locale ?? $this->locale();
        $value = Translator::get($key, $module, $locale);
        return (string)Hooks::applyFilters('translate', $value, $key, $locale, $module);
    }

    public function locale(): string
    {
        return function_exists('getLocale') ? (string)getLocale() : 'zh_CN';
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function available(): array
    {
        return Translator::available();
    }
}
