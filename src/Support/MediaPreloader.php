<?php

/**
 * This file is part of the package magicsunday/webtrees-module-base.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Webtrees\ModuleBase\Support;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Factories\FamilyFactory;
use Fisharebest\Webtrees\Factories\MediaFactory;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Gedcom;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Media;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;

use function array_chunk;
use function array_map;
use function array_unique;
use function array_values;
use function in_array;
use function is_string;
use function mb_strtolower;
use function preg_match;
use function preg_match_all;

/**
 * Loads the media objects of a group of people with a few chunked statements, before the walk of the
 * chart asks for the highlight image of every person. Without it the walk reads one media object per
 * person, and for a visitor it also runs the privacy check of the media object per person, which reads
 * the links of the media object and every record it is linked to. The statements of a request then
 * grow with the number of people instead of the number of generations.
 *
 * The records go into the record cache of webtrees under the keys that its own record factories read,
 * so the later reads find them and nothing about what a viewer sees changes. A media object with a
 * pending change is left to the factory, which decides what an editor sees of it. For a visitor the
 * visibility of the media objects is decided in bulk by the rule of the core and stored under the key
 * of the visibility cache of the core. A media object that has a restriction notice of its own is left
 * to the core, and so is the decision for a viewer who is an editor or a manager.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/GPL-3.0 GNU General Public License v3.0
 * @link    https://github.com/magicsunday/webtrees-module-base/
 */
final class MediaPreloader
{
    /**
     * The most values that one preload statement binds. A generation of the ancestor tree doubles with
     * each step, so a lookup of a whole generation in one statement would reach the placeholder ceiling
     * of the database on a deep and complete pedigree.
     */
    public const int CHUNK_SIZE = 250;

    /**
     * The xrefs of the media objects that were already requested in this request, as keys. The keys are
     * only looked up, never read back, because a numeric xref as an array key turns into an integer.
     *
     * @var array<array-key, true>
     */
    private array $requested = [];

    /**
     * Loads the media objects of the given people that the walk reads for the highlight image.
     *
     * @param Tree             $tree   The tree of the people
     * @param list<Individual> $people The people of one generation
     */
    public function preload(Tree $tree, array $people): void
    {
        // The chart walk of a module reads no highlight image without this setting, so nothing is preloaded.
        // The preferences form writes an empty text for off, and the core reads the text zero as off as well.
        if (in_array($tree->getPreference('SHOW_HIGHLIGHT_IMAGES'), ['', '0'], true)) {
            return;
        }

        $xrefs = $this->newMediaXrefs($people);

        if ($xrefs === []) {
            return;
        }

        $media = $this->loadMedia($tree, $xrefs);

        $this->decideVisibility($tree, $media);
    }

    /**
     * Returns the xrefs of the media objects of the people that are not requested yet. A person that the
     * viewer may not see shows no image, so its media objects are not needed.
     *
     * @param list<Individual> $people The people of one generation
     *
     * @return list<string> The xrefs of the media objects that were not requested before
     */
    private function newMediaXrefs(array $people): array
    {
        $xrefs = [];

        foreach ($people as $person) {
            preg_match_all('/\n1 OBJE @(' . Gedcom::REGEX_XREF . ')@/', $person->gedcom(), $match);

            // A person without a media object needs no visibility check, which can read the families
            // of the parents before the preload of the families has loaded them.
            if ($match[1] === []) {
                continue;
            }

            if (!$person->canShow()) {
                continue;
            }

            foreach ($match[1] as $xref) {
                if (isset($this->requested[$xref])) {
                    continue;
                }

                $this->requested[$xref] = true;
                $xrefs[]                = $xref;
            }
        }

        return $xrefs;
    }

    /**
     * Loads the media objects into the record cache under the key that the media factory reads, and
     * returns them. A media object with a pending change is left out.
     *
     * @param Tree         $tree  The tree of the media objects
     * @param list<string> $xrefs The xrefs of the media objects
     *
     * @return list<Media> The media objects that were loaded
     */
    private function loadMedia(Tree $tree, array $xrefs): array
    {
        $pendingXrefs = PendingRecords::xrefs($tree, $xrefs, self::CHUNK_SIZE);
        $media        = [];

        foreach (array_chunk($xrefs, self::CHUNK_SIZE) as $chunk) {
            $rows = DB::query()
                ->select()
                ->from('media')
                ->whereEqual('m_file', $tree->id())
                ->whereIn('m_id', $chunk)
                ->get();

            foreach ($rows as $row) {
                // These checks narrow the untyped query row to text for the static analysis and cost
                // nothing. A row that does not hold text is left to the record factory.
                $xref   = $row->m_id;
                $gedcom = $row->m_gedcom;

                if (
                    !is_string($xref)
                    || !is_string($gedcom)
                    || in_array($xref, $pendingXrefs, true)
                ) {
                    continue;
                }

                $media[] = Registry::cache()->array()->remember(
                    MediaFactory::class . $xref . '@' . $tree->id(),
                    static fn (): Media => Registry::mediaFactory()->new($xref, $gedcom, null, $tree),
                );
            }
        }

        return $media;
    }

    /**
     * Decides in bulk which of the media objects a visitor may see and stores the result under the key
     * of the visibility cache of the core. The core hides a media object that any record it is linked to
     * is hidden from the viewer. A viewer for whom the core does not run that check is left alone.
     *
     * @param Tree        $tree  The tree of the media objects
     * @param list<Media> $media The media objects that were loaded
     */
    private function decideVisibility(Tree $tree, array $media): void
    {
        $accessLevel = Auth::accessLevel($tree);

        // An editor includes a manager, who is the only role with the access level none, so the editor
        // operand covers that level as well.
        if (
            in_array($tree->getPreference('HIDE_LIVE_PEOPLE'), ['', '0'], true)
            || Auth::isEditor($tree)
        ) {
            return;
        }

        $accountXref       = $tree->getUserPreference(Auth::user(), UserInterface::PREF_TREE_ACCOUNT_XREF);

        // The core decides a media object with a restriction notice of its own, one with a rule of its
        // own and the record of the viewer before it looks at the links.
        $decidable = [];

        foreach ($media as $object) {
            if (
                (preg_match('/\n1 RESN (.+)/', $object->gedcom()) !== 1)
                && ($tree->canShowRecord($object->xref(), $accessLevel) === null)
                && ($object->xref() !== $accountXref)
            ) {
                $decidable[] = $object;
            }
        }

        $links = $this->loadLinks($tree, $decidable);

        $this->loadLinkedRecords($tree, $links['linked']);

        foreach ($decidable as $object) {
            $visible = $tree->canShowTag(Media::RECORD_TYPE, $accessLevel);

            foreach ($links['byMedia'][$this->linkKey($object->xref())] ?? [] as $linkedXref) {
                $record = Registry::gedcomRecordFactory()->make($linkedXref, $tree);

                if (
                    ($record instanceof GedcomRecord)
                    && !$record->canShow($accessLevel)
                ) {
                    $visible = false;

                    break;
                }
            }

            Registry::cache()->array()->remember(
                'show-' . $object->xref() . '-' . $tree->id() . '-' . $accessLevel->value,
                static fn (): bool => $visible,
            );
        }
    }

    /**
     * Returns the key under which the links of a media object are grouped, and under which a family is
     * matched to a person with the same xref. Some databases compare the columns of the link table, of the
     * media table and of the family table case-insensitively (MySQL and MariaDB with a case-insensitive
     * collation), so the spelling of a link can differ from the spelling of the xref of its media object,
     * and a family can differ from a person in case only. On a database that compares case-sensitively two
     * xrefs that differ only in case share one group, which hides a media object more often and never less
     * often.
     *
     * @param string $xref The xref of a media object, of a family, or the target of a link
     *
     * @return string The key of the group of links
     */
    private function linkKey(string $xref): string
    {
        return mb_strtolower($xref, 'UTF-8');
    }

    /**
     * Reads which records every media object is linked to.
     *
     * @param Tree        $tree  The tree of the media objects
     * @param list<Media> $media The media objects
     *
     * @return array{byMedia: array<array-key, list<string>>, linked: list<string>} The linked xrefs by the
     *                                                                              xref of the media object,
     *                                                                              and all of them once
     */
    private function loadLinks(Tree $tree, array $media): array
    {
        $xrefs = [];

        foreach ($media as $object) {
            $xrefs[] = $object->xref();
        }

        $byMedia = [];
        $linked  = [];

        foreach (array_chunk($xrefs, self::CHUNK_SIZE) as $chunk) {
            $rows = DB::query()
                ->select('l_from', 'l_to')
                ->from('link')
                ->whereEqual('l_file', $tree->id())
                ->whereIn('l_to', $chunk)
                ->get();

            foreach ($rows as $row) {
                if (
                    !is_string($row->l_from)
                    || !is_string($row->l_to)
                ) {
                    continue;
                }

                $byMedia[$this->linkKey($row->l_to)][] = $row->l_from;
                $linked[]                              = $row->l_from;
            }
        }

        return [
            'byMedia' => $byMedia,
            'linked'  => array_values(array_unique($linked)),
        ];
    }

    /**
     * Loads the people and families that media objects are linked to into the record cache, so that the
     * generic record factory finds them there. Without that it asks for a family first and sends a
     * statement for every person. An xref that is a person and no family is stored as no family. The
     * families are matched to the people by the key of the xref, because the database finds a family for
     * a person whose xref differs from that of the family only in case.
     *
     * @param Tree         $tree  The tree of the records
     * @param list<string> $xrefs The xrefs of the linked records
     */
    private function loadLinkedRecords(Tree $tree, array $xrefs): void
    {
        $families = [];
        $people   = [];

        foreach (array_chunk($xrefs, self::CHUNK_SIZE) as $chunk) {
            $rows = DB::query()
                ->select()
                ->from('families')
                ->whereEqual('f_file', $tree->id())
                ->whereIn('f_id', $chunk)
                ->get();

            foreach ($rows as $row) {
                $xref   = $row->f_id;
                $gedcom = $row->f_gedcom;

                if (
                    !is_string($xref)
                    || !is_string($gedcom)
                ) {
                    continue;
                }

                $families[$this->linkKey($xref)] = $xref;

                Registry::cache()->array()->remember(
                    FamilyFactory::class . $xref . '@' . $tree->id(),
                    static fn (): Family => Registry::familyFactory()->new($xref, $gedcom, null, $tree),
                );
            }

            $individuals = array_map(
                Registry::individualFactory()->mapper($tree),
                DB::query()
                    ->select()
                    ->from('individuals')
                    ->whereEqual('i_file', $tree->id())
                    ->whereIn('i_id', $chunk)
                    ->get(),
            );

            foreach ($individuals as $individual) {
                $people[] = $individual->xref();
            }
        }

        foreach ($people as $xref) {
            if (isset($families[$this->linkKey($xref)])) {
                continue;
            }

            Registry::cache()->array()->remember(
                FamilyFactory::class . $xref . '@' . $tree->id(),
                static fn (): ?Family => null,
            );
        }
    }
}
