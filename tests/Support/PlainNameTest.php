<?php

/**
 * This file is part of the package magicsunday/webtrees-module-base.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Webtrees\ModuleBase\Test\Support;

use Fisharebest\Webtrees\Individual;
use MagicSunday\Webtrees\ModuleBase\Support\PlainName;
use MagicSunday\Webtrees\ModuleBase\Support\PlainText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * PlainNameTest.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/GPL-3.0 GNU General Public License v3.0
 * @link    https://github.com/magicsunday/webtrees-module-base/
 */
#[CoversClass(PlainName::class)]
#[UsesClass(PlainText::class)]
final class PlainNameTest extends TestCase
{
    /**
     * Builds an individual that shows its name and has the given name entries. The formatted name
     * of the individual carries the markup of a name badge, as another module can add it.
     *
     * @param list<string> $plainNames The plain names of the name entries
     * @param int          $primary    The index of the primary name entry
     * @param bool         $canShow    Whether the viewer may see the name
     *
     * @return Individual
     */
    private function individualWith(array $plainNames, int $primary = 0, bool $canShow = true): Individual
    {
        $names = [];

        foreach ($plainNames as $plainName) {
            $names[] = [
                'type'    => 'NAME',
                'sort'    => $plainName,
                'full'    => '<span class="badge">Badge</span><span class="NAME">' . $plainName . '</span>',
                'fullNN'  => $plainName,
                'surname' => '',
                'givn'    => '',
                'surn'    => '',
            ];
        }

        $individual = self::createStub(Individual::class);
        $individual->method('canShowName')->willReturn($canShow);
        $individual->method('getAllNames')->willReturn($names);
        $individual->method('getPrimaryName')->willReturn($primary);
        $individual->method('fullName')->willReturn(
            $canShow
                ? '<span class="badge">Badge</span><span class="NAME">' . ($plainNames[$primary] ?? '') . '</span>'
                : '<span class="private">Private</span>'
        );

        return $individual;
    }

    /**
     * Names in several scripts and with characters that are significant in markup, all of which
     * must come through unchanged.
     *
     * @return array<string, array{string}>
     */
    public static function namesProvider(): array
    {
        return [
            'Latin name'                   => ['Jane Doe'],
            'name with an umlaut'          => ['Gustav Müller'],
            'Japanese name'                => ['山田 太郎'],
            'Chinese name without a space' => ['王小明'],
            'Arabic name'                  => ['محمد الأحمد'],
            'Hebrew name'                  => ['דוד כהן'],
            'name with an ampersand'       => ['William Smith & Sons'],
            'name with angle brackets'     => ['Jane <Doe>'],
            'name with quotation marks'    => ['John "Jack" Smith'],
        ];
    }

    /**
     * The plain name is returned as it is, although the formatted name carries the text of a badge.
     *
     * @param string $name The plain name of the individual
     *
     * @return void
     */
    #[Test]
    #[DataProvider('namesProvider')]
    public function readsTheNameWithoutTheTextOfAFormattedNameBadge(string $name): void
    {
        self::assertSame($name, PlainName::fromIndividual($this->individualWith([$name])));
    }

    /**
     * The entry of the primary name is read, not the first one.
     *
     * @return void
     */
    #[Test]
    public function readsTheEntryOfThePrimaryName(): void
    {
        $individual = $this->individualWith(['Jane Doe', 'Jane Roe'], 1);

        self::assertSame('Jane Roe', PlainName::fromIndividual($individual));
    }

    /**
     * The placeholders of an unknown given name and an unknown surname become an ellipsis.
     *
     * @return void
     */
    #[Test]
    public function replacesThePlaceholdersOfAnUnknownName(): void
    {
        $individual = $this->individualWith([Individual::PRAENOMEN_NESCIO . ' ' . Individual::NOMEN_NESCIO]);

        self::assertSame('… …', PlainName::fromIndividual($individual));
    }

    /**
     * A name that the viewer may not see is reduced from the markup webtrees shows in its place.
     *
     * @return void
     */
    #[Test]
    public function returnsTheTextWebtreesShowsInPlaceOfAHiddenName(): void
    {
        $individual = $this->individualWith(['Jane Doe'], 0, false);

        self::assertSame('Private', PlainName::fromIndividual($individual));
    }
}
