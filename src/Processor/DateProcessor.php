<?php

/**
 * This file is part of the package magicsunday/webtrees-module-base.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Webtrees\ModuleBase\Processor;

use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Enums\DateType;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Gedcom;
use Fisharebest\Webtrees\Individual;
use MagicSunday\Webtrees\ModuleBase\Model\LifetimeLabels;
use MagicSunday\Webtrees\ModuleBase\Model\Symbols;
use MagicSunday\Webtrees\ModuleBase\Support\CalendarDateFormatter;
use MagicSunday\Webtrees\ModuleBase\Support\CompactDateFormat;
use MagicSunday\Webtrees\ModuleBase\Support\PlainText;

use function min;
use function preg_replace;
use function str_replace;
use function trim;

use const PHP_INT_MAX;

/**
 * Extracts and formats birth, death, and marriage dates from an Individual.
 *
 * The legacy methods (getBirthDate, getDeathDate, getLifetimeDescription)
 * preserve the locale-aware webtrees display() output.
 *
 * The class translates nothing. A text the label needs, such as "Born: %s",
 * is passed in by the consuming module as a LifetimeLabels object built at its
 * own call site, where the catalogue of that module holds it.
 *
 * Generation-aware "compact" methods (added in 1.1.0 — getFormattedBirthDate,
 * getFormattedDeathDate, getFormattedMarriageDate,
 * getFormattedMarriageDateOfParents, getBirthDateFull, getDeathDateFull,
 * getMarriageDateFull, getCompactLifetimeDescription, formatMarriageDate)
 * format dates in a caller-supplied compact format (default "%d.%m.%Y", but
 * consumers pass a locale-aware pattern) or year-only depending on the
 * individual's generation depth, suitable for arc text where space is
 * constrained. They use the Symbols enum for birth/death markers.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/GPL-3.0 GNU General Public License v3.0
 * @link    https://github.com/magicsunday/webtrees-module-base/
 */
final readonly class DateProcessor
{
    /**
     * The birthdate of the individual.
     */
    private Date $birthDate;

    /**
     * The death date of the individual.
     */
    private Date $deathDate;

    /**
     * @param Individual $individual              The individual to process
     * @param int        $generation              1-based generation depth of this individual in the tree (0 = unset)
     * @param int        $detailedDateGenerations Generations at or below this depth show the full compact date in the
     *                                            generation-aware methods; defaults to PHP_INT_MAX so that
     *                                            calls without explicit values always behave as "detailed"
     * @param string     $compactDateFormat       The webtrees calendar format string for the compact full-date
     *                                            branch (e.g. "%d.%m.%Y"). Callers pass a locale-aware pattern so
     *                                            each locale gets its own field order; defaults to
     *                                            CompactDateFormat::FALLBACK (locale-neutral ISO 8601)
     */
    public function __construct(
        private Individual $individual,
        private int $generation = 0,
        private int $detailedDateGenerations = PHP_INT_MAX,
        private string $compactDateFormat = CompactDateFormat::FALLBACK,
    ) {
        $this->birthDate = $this->individual->getBirthDate();
        $this->deathDate = $this->individual->getDeathDate();
    }

    // -----------------------------------------------------------------------
    // Legacy API (preserved from 1.0.x — locale-aware webtrees display())
    // -----------------------------------------------------------------------

    /**
     * Returns the year of birth (0 when no parseable date is recorded).
     *
     * @return int
     */
    public function getBirthYear(): int
    {
        return $this->birthDate->minimumDate()->year();
    }

    /**
     * Returns the year of death (0 when no parseable date is recorded).
     *
     * @return int
     */
    public function getDeathYear(): int
    {
        return $this->deathDate->minimumDate()->year();
    }

    /**
     * Returns the formatted birth date from webtrees' locale-aware display.
     *
     * The value is plain text: {@see PlainText::fromMarkup()} strips the markup
     * webtrees wraps the date in and decodes its HTML entities. It is meant for
     * a text sink (an SVG `<text>` node, a JavaScript string) — a consumer that
     * renders it into HTML MUST escape it at that sink, because the decoding
     * turns an entity like `&amp;` back into a literal `&`.
     *
     * @return string The formatted birth date as plain text the caller must escape at an HTML sink
     */
    public function getBirthDate(): string
    {
        return PlainText::fromMarkup($this->birthDate->display());
    }

    /**
     * Returns the formatted death date from webtrees' locale-aware display.
     *
     * The value is plain text: {@see PlainText::fromMarkup()} strips the markup
     * webtrees wraps the date in and decodes its HTML entities. It is meant for
     * a text sink (an SVG `<text>` node, a JavaScript string) — a consumer that
     * renders it into HTML MUST escape it at that sink, because the decoding
     * turns an entity like `&amp;` back into a literal `&`.
     *
     * @return string The formatted death date as plain text the caller must escape at an HTML sink
     */
    public function getDeathDate(): string
    {
        return PlainText::fromMarkup($this->deathDate->display());
    }

    /**
     * Returns the lifetime label: the range of both years ("1853-1933"), or the text the caller
     * supplies for a birth year only, a death year only or a deceased person without dates. Empty
     * when nothing is known. The library carries no translated text, so the caller passes the texts
     * in from its own call site.
     *
     * @param LifetimeLabels $labels The texts for a person without a complete range
     *
     * @return string
     */
    public function getLifetimeDescription(LifetimeLabels $labels): string
    {
        if ($this->birthDate->isOK() && $this->deathDate->isOK()) {
            return $this->getBirthYear() . '-' . $this->getDeathYear();
        }

        if ($this->birthDate->isOK()) {
            return str_replace('%s', (string) $this->getBirthYear(), $labels->bornFormat);
        }

        if ($this->deathDate->isOK()) {
            return str_replace('%s', (string) $this->getDeathYear(), $labels->diedFormat);
        }

        if ($this->isDead()) {
            return $labels->deceased;
        }

        return '';
    }

    // -----------------------------------------------------------------------
    // Generation-aware compact API (added in 1.1.0)
    // -----------------------------------------------------------------------

    /**
     * Returns true when the individual has a parseable birth date.
     *
     * @return bool
     */
    public function hasBirthDate(): bool
    {
        return $this->birthDate->isOK();
    }

    /**
     * Returns true when the individual has a parseable death date.
     *
     * @return bool
     */
    public function hasDeathDate(): bool
    {
        return $this->deathDate->isOK();
    }

    /**
     * Returns true when webtrees considers the individual to be deceased, even
     * if no explicit death date is recorded. An individual that the viewer may
     * not see is never reported as deceased, because webtrees derives that state
     * from the raw record, for example while a keep-alive period hides a recent
     * death, and the dates of such an individual are hidden as well. The same holds for a visible
     * individual whose only death events are hidden from the viewer, for example by a restriction
     * on the fact.
     *
     * @return bool
     */
    public function isDead(): bool
    {
        return $this->individual->canShow()
            && $this->individual->isDead()
            && !$this->hidesItsDeathEvents();
    }

    /**
     * Returns true when the record holds a death event, but the viewer may see none of them.
     *
     * @return bool
     */
    private function hidesItsDeathEvents(): bool
    {
        if ($this->individual->facts(Gedcom::DEATH_EVENTS)->isNotEmpty()) {
            return false;
        }

        return $this->individual->facts(Gedcom::DEATH_EVENTS, false, AccessLevel::Hidden)->isNotEmpty();
    }

    /**
     * Returns the generation-appropriate birth date string (no symbol prefix).
     * Empty string when no valid birth date exists.
     *
     * @return string
     */
    public function getFormattedBirthDate(): string
    {
        return $this->birthDate->isOK() ? $this->getLifeEventDate($this->birthDate) : '';
    }

    /**
     * Returns the generation-appropriate death date string (no symbol prefix).
     * Empty string when no valid death date exists.
     *
     * @return string
     */
    public function getFormattedDeathDate(): string
    {
        return $this->deathDate->isOK() ? $this->getLifeEventDate($this->deathDate) : '';
    }

    /**
     * Returns the full compact birth date (DD.MM.YYYY), regardless of the
     * generation detail setting. Suitable for tooltip display.
     *
     * @return string
     */
    public function getBirthDateFull(): string
    {
        return $this->birthDate->isOK() ? $this->formatCompactDate($this->birthDate) : '';
    }

    /**
     * Returns the full compact death date (DD.MM.YYYY), regardless of the
     * generation detail setting. Suitable for tooltip display.
     *
     * @return string
     */
    public function getDeathDateFull(): string
    {
        return $this->deathDate->isOK() ? $this->formatCompactDate($this->deathDate) : '';
    }

    /**
     * Returns the full compact marriage date (DD.MM.YYYY), regardless of the
     * generation detail setting. Suitable for tooltip display.
     *
     * @return string
     */
    public function getMarriageDateFull(): string
    {
        $family = $this->individual->spouseFamilies()->first();

        if (($family !== null) && $family->getMarriageDate()->isOK()) {
            return $this->formatCompactDate($family->getMarriageDate());
        }

        return '';
    }

    /**
     * Returns the marriage date of the individual's own spouse family,
     * formatted with the generation-aware compact format. Empty string when
     * there is no spouse family or the marriage date is unknown.
     *
     * @return string
     */
    public function getFormattedMarriageDate(): string
    {
        /** @var Family|null $family */
        $family = $this->individual->spouseFamilies()->first();

        if (($family !== null) && $family->getMarriageDate()->isOK()) {
            return self::formatMarriageDate(
                $family->getMarriageDate(),
                $this->generation,
                $this->detailedDateGenerations,
                $this->compactDateFormat,
            );
        }

        return '';
    }

    /**
     * Returns the marriage date of the parents formatted with the
     * generation-aware compact format. Returns Symbols::MarriageDateUnknown
     * ("?") when a MARR fact exists but carries no date, so consumers can
     * distinguish "married, date unknown" from "no marriage fact at all". Empty
     * string when no parent family exists.
     *
     * @return string
     */
    public function getFormattedMarriageDateOfParents(): string
    {
        /** @var Family|null $family */
        $family = $this->individual->childFamilies()->first();

        if (($family !== null) && $family->getMarriageDate()->isOK()) {
            return self::formatMarriageDate(
                $family->getMarriageDate(),
                $this->generation,
                $this->detailedDateGenerations,
                $this->compactDateFormat,
            );
        }

        if (($family !== null) && $family->facts(['MARR'])->isNotEmpty()) {
            return Symbols::MarriageDateUnknown->value;
        }

        return '';
    }

    /**
     * Returns a compact single-line lifetime description (e.g. "1853–1933").
     * Falls back to the birth or death symbol with a single year, or to the
     * lone death symbol for deceased individuals without dates.
     *
     * @return string
     */
    public function getCompactLifetimeDescription(): string
    {
        $birthYear = $this->birthDate->isOK() ? $this->getYear($this->birthDate) : 0;
        $deathYear = $this->deathDate->isOK() ? $this->getYear($this->deathDate) : 0;

        if (($birthYear > 0) && ($deathYear > 0)) {
            return $birthYear . Symbols::DateRangeSeparator->value . $deathYear;
        }

        if ($birthYear > 0) {
            return Symbols::Birth->value . ' ' . $birthYear;
        }

        if ($deathYear > 0) {
            return Symbols::Death->value . ' ' . $deathYear;
        }

        if ($this->isDead()) {
            return Symbols::Death->value;
        }

        return '';
    }

    /**
     * Formats a marriage date for chart display based on generation depth and
     * the configured detail threshold. Static so callers can format marriage
     * dates from arbitrary family records without instantiating a
     * DateProcessor.
     *
     * Marriage arcs sit one level deeper than the individual itself; the
     * effective depth therefore equals generation + 1. Returns empty when the
     * effective depth exceeds 8 (no space available). Uses the compact full-date
     * format up to generation 6, year-only beyond.
     *
     * @param Date   $date                    The marriage date to format
     * @param int    $generation              1-based generation depth of the individual
     * @param int    $detailedDateGenerations Generations at or below this depth show the compact full date
     * @param string $compactDateFormat       The webtrees calendar format string for the full-date branch; defaults
     *                                        to CompactDateFormat::FALLBACK (locale-neutral ISO 8601)
     *
     * @return string
     */
    public static function formatMarriageDate(
        Date $date,
        int $generation,
        int $detailedDateGenerations,
        string $compactDateFormat = CompactDateFormat::FALLBACK,
    ): string {
        $effectiveDepth = $generation + 1;

        if ($effectiveDepth > 8) {
            return '';
        }

        $calendarDate = $date->minimumDate();

        if ($effectiveDepth <= min($detailedDateGenerations, 6)) {
            return CalendarDateFormatter::format($calendarDate, $compactDateFormat);
        }

        return (string) $calendarDate->year();
    }

    /**
     * Returns the text of the date of a fact. A complete date, with day, month and year and
     * no qualifier, is formatted in the given compact format. A partial, qualified or ranged
     * date keeps the webtrees wording as plain text, so "ABT 12 MAY 1832" stays "about 12
     * May 1832" instead of collapsing to a date that drops the qualifier. Static so callers
     * can format the dates of arbitrary facts without instantiating a DateProcessor.
     *
     * @param Date   $date          The date of the fact
     * @param string $compactFormat The webtrees calendar format string for a complete date, defaults to
     *                              CompactDateFormat::FALLBACK (locale-neutral ISO 8601)
     *
     * @return string Plain text with single spaces, empty when the date is not a valid date, which
     *                includes a date without a year because webtrees cannot place it on a calendar
     */
    public static function formatFactDate(Date $date, string $compactFormat = CompactDateFormat::FALLBACK): string
    {
        if (!$date->isOK()) {
            return '';
        }

        $calendarDate = $date->minimumDate();

        // A known day implies a known month and year, so the day decides whether the date is complete.
        if (
            ($calendarDate->day() > 0)
            && ($date->type === DateType::Exact)
        ) {
            $markup = CalendarDateFormatter::format($calendarDate, $compactFormat);
        } else {
            $markup = $date->display();
        }

        // The calendar formats carry entities such as a non-breaking space, and a partial
        // date can leave a doubled space where the day is missing.
        $text = PlainText::fromMarkup($markup);

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text);
    }

    // -----------------------------------------------------------------------
    // Internal helpers
    // -----------------------------------------------------------------------

    /**
     * Formats a Date in the configured compact format using its minimum date.
     *
     * @param Date $date
     *
     * @return string
     */
    private function formatCompactDate(Date $date): string
    {
        return CalendarDateFormatter::format($date->minimumDate(), $this->compactDateFormat);
    }

    /**
     * Returns the date in full DD.MM.YYYY format for inner generations, or as a
     * bare year for outer generations beyond the detail threshold.
     *
     * @param Date $date
     *
     * @return string
     */
    private function getLifeEventDate(Date $date): string
    {
        if ($this->generation <= $this->detailedDateGenerations) {
            return $this->formatCompactDate($date);
        }

        return (string) $this->getYear($date);
    }

    /**
     * Extracts the calendar year from the minimum date of a Date range.
     *
     * @param Date $date
     *
     * @return int
     */
    private function getYear(Date $date): int
    {
        return $date->minimumDate()->year();
    }
}
