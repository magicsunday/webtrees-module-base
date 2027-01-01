<?php

/**
 * This file is part of the package magicsunday/webtrees-module-base.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Webtrees\ModuleBase\Support;

use Fisharebest\Webtrees\Date\AbstractCalendarDate;
use Fisharebest\Webtrees\I18N;

use function preg_replace;
use function str_pad;
use function strtr;
use function trim;

use const STR_PAD_LEFT;

/**
 * Formats a calendar date with the numeric tokens of a compact date format
 * (see CompactDateFormat): %Y year, %m/%n month with/without a leading zero,
 * %d/%j day with/without a leading zero.
 *
 * webtrees 2.2 did this with AbstractCalendarDate::format(), which webtrees 2.3
 * removed. A missing day or month drops its token, as webtrees 2.2 did.
 */
final class CalendarDateFormatter
{
    private function __construct()
    {
    }

    public static function format(AbstractCalendarDate $date, string $format): string
    {
        $day   = $date->day();
        $month = $date->month();

        $text = strtr($format, [
            '%Y' => I18N::digits($date->year()),
            '%m' => $month > 0 ? I18N::digits(str_pad((string) $month, 2, '0', STR_PAD_LEFT)) : '',
            '%n' => $month > 0 ? I18N::digits($month) : '',
            '%d' => $day > 0 ? I18N::digits(str_pad((string) $day, 2, '0', STR_PAD_LEFT)) : '',
            '%j' => $day > 0 ? I18N::digits($day) : '',
        ]);

        // A dropped day or month leaves its separator behind, e.g. "1832-05-" or "/05/1832".
        $text = preg_replace('/([\-.\/ ])[\-.\/ ]+/', '$1', $text) ?? $text;

        return trim($text, '-./ ');
    }
}
