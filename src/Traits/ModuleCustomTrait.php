<?php

/**
 * This file is part of the package magicsunday/webtrees-module-base.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Webtrees\ModuleBase\Traits;

use Fisharebest\Webtrees\I18N\Translation;
use MagicSunday\Webtrees\ModuleBase\Module\VersionInformation;

/**
 * Shared ModuleCustomInterface helpers used by the chart modules.
 *
 * Consuming classes must define `CUSTOM_*` constants and `resourcesFolder()`.
 */
trait ModuleCustomTrait
{
    use \Fisharebest\Webtrees\Module\ModuleCustomTrait;

    /**
     * Returns the module author's name.
     */
    public function customModuleAuthorName(): string
    {
        return self::CUSTOM_AUTHOR;
    }

    /**
     * Returns the currently installed module version string.
     */
    public function customModuleVersion(): string
    {
        return self::CUSTOM_VERSION;
    }

    /**
     * Returns the GitHub API URL used to check for newer releases.
     */
    public function customModuleLatestVersionUrl(): string
    {
        return self::CUSTOM_LATEST_VERSION;
    }

    /**
     * Fetches the latest published release version from GitHub, with a 24-hour
     * file cache. Falls back to the installed version when the API is
     * unreachable.
     */
    public function customModuleLatestVersion(): string
    {
        return (new VersionInformation($this))->fetchLatestVersion();
    }

    /**
     * Returns the URL admins follow from the "An upgrade is available" notice
     * on the control panel and module-admin pages — typically the module's
     * `/releases/latest` page so admins land directly on the release notes and
     * install-ready asset zip rather than the issue tracker.
     */
    public function customModuleSupportUrl(): string
    {
        return self::CUSTOM_SUPPORT_URL;
    }

    /**
     * Loads translations from a compiled MO file for the requested language.
     * Returns an empty array when no translation file exists for that language.
     *
     * @return array<string, string>
     */
    public function customTranslations(string $language): array
    {
        $languageFile = $this->resourcesFolder() . 'lang/' . $language . '/messages.mo';
        $translations = [];

        if (file_exists($languageFile)) {
            $stream = fopen($languageFile, 'rb');

            if ($stream !== false) {
                $translations = Translation::fromMoStream($stream)->toArray();

                fclose($stream);
            }
        }

        /** @var array<string, string> $translations */
        return $translations;
    }
}
