<?php

/**
 * This file is part of the package magicsunday/webtrees-module-base.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Webtrees\ModuleBase\Support;

use Fisharebest\Webtrees\Individual;

use function str_replace;

/**
 * Returns the name of an individual as plain text, without reading the formatted name markup.
 *
 * Another module can put text of its own into the formatted name, for example a name badge.
 * Stripping the tags then leaves that text in the name. The plain name of webtrees carries no
 * markup, so it is read from there.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/GPL-3.0 GNU General Public License v3.0
 * @link    https://github.com/magicsunday/webtrees-module-base/
 */
final class PlainName
{
    /**
     * Static-only utility.
     */
    private function __construct()
    {
    }

    /**
     * Returns the plain name of the individual as the viewer may see it.
     *
     * A name that the viewer may not see is the text webtrees shows in its place. The placeholders
     * of an unknown given name and an unknown surname become an ellipsis, as in the name processor.
     *
     * @param Individual $individual The individual whose name is wanted
     *
     * @return string The plain name
     */
    public static function fromIndividual(Individual $individual): string
    {
        if (!$individual->canShowName()) {
            return PlainText::fromMarkup($individual->fullName());
        }

        $name = $individual->getAllNames()[$individual->getPrimaryName()]['fullNN'];

        return str_replace(
            [Individual::NOMEN_NESCIO, Individual::PRAENOMEN_NESCIO],
            '…',
            $name
        );
    }
}
