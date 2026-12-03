[![Latest version](https://img.shields.io/github/v/release/magicsunday/webtrees-module-base?sort=semver)](https://github.com/magicsunday/webtrees-module-base/releases/latest)
[![License](https://img.shields.io/github/license/magicsunday/webtrees-module-base)](https://github.com/magicsunday/webtrees-module-base/blob/main/LICENSE)
[![CI](https://github.com/magicsunday/webtrees-module-base/actions/workflows/ci.yml/badge.svg)](https://github.com/magicsunday/webtrees-module-base/actions/workflows/ci.yml)

# webtrees-module-base

Shared PHP base classes for the [magicsunday](https://github.com/magicsunday) family of [webtrees](https://www.webtrees.net) chart modules. Centralises the name, image and date processing logic, common models, and module helpers (GitHub release-version checking with file cache) so the chart modules do not have to reimplement the shared pieces.

This package ships no UI of its own — it is consumed as a Composer dependency by:

- [webtrees-fan-chart](https://github.com/magicsunday/webtrees-fan-chart) — SVG ancestor fan chart
- [webtrees-pedigree-chart](https://github.com/magicsunday/webtrees-pedigree-chart) — SVG pedigree chart
- [webtrees-descendants-chart](https://github.com/magicsunday/webtrees-descendants-chart) — SVG descendants chart
- [webtrees-statistics](https://github.com/magicsunday/webtrees-statistics) — genealogy statistics dashboard (consumes only the shared core plus `IsoCountryMap`)

> **Scope note:** not every base component is consumed by every module. The statistics module uses only the shared core plus `IsoCountryMap`, and the chart modules adopt the place, compact date and fact components as they need them. A component can live in the base before its second consumer exists, so that the consumer can adopt it without a namespace move. To see which module uses a class, search the sibling checkouts, for example `grep -rl 'ModuleBase.Processor.PlaceProcessor' ../webtrees-*/src | grep -v '^../webtrees-module-base/'`.

## Requirements

- PHP 8.3 or a later PHP 8 release with extensions `dom`, `intl` and `mbstring`
- [webtrees](https://www.webtrees.net/) `~2.2.0`

## Installation

This package is pulled in automatically when you install any of the chart modules above. To depend on it directly from your own webtrees module:

```shell
composer require magicsunday/webtrees-module-base
```

If your module uses `ImageProcessor` (silhouette URL handling), declare the marker interface so the constructor's intersection type is satisfied:

```php
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use MagicSunday\Webtrees\ModuleBase\Contract\ModuleAssetUrlInterface;

class Module extends AbstractModule implements ModuleCustomInterface, ModuleAssetUrlInterface
{
    use ModuleCustomTrait;
    // ...
}
```

`ModuleCustomTrait` already provides the required `assetUrl()` method — only the interface declaration is new.

## What's inside

### `src/Processor/`
- **`DateProcessor`** — generation-aware date formatting (compact `getFormatted*` / `get*Full` API for tight chart labels; locale-aware legacy `getBirth*` / `getDeath*` / `getLifetimeDescription` API for everything else, where `getLifetimeDescription()` takes the texts for a person without a complete range as a `LifetimeLabels` object, because the library translates nothing; marriage dates only via the compact API: `getFormattedMarriageDate()`, `getFormattedMarriageDateOfParents()`, `getMarriageDateFull()`). The static `formatFactDate()` gives the text of the date of any fact: compact for a complete date, the webtrees wording for a partial, qualified or ranged one and nothing for a date without a year, which webtrees cannot place on a calendar
- **`NameProcessor`** — name extraction from webtrees name HTML (DOM/XPath based — splits first/last/preferred, handles starredname, alternative and married names). The given names and surnames come from the first `span` whose `class` attribute is exactly `NAME`, and text outside that element is not read. A foreign `span` of that kind in front of the name is read instead of it, broken markup can leave the lists empty, and name markup that webtrees builds mis-nested can cut a name short (issue 182). `getNameSegments()` returns the name as ordered, drawable `NameSegment` objects
- **`ImageProcessor`** — highlight image + silhouette URL resolution
- **`PlaceProcessor`** — place name shortening (configurable parts) for chart labels
- **`FactResolver`**: resolves the facts a chart box shows, one slot per row except for a family tag. Slot 0 is the first existing birth equivalent and slot 1 the first existing death equivalent, then, when the caller asks for the optional facts, the marriage and the divorce of the families of the person unless the preference names them itself, and the optional tags of the tree preference "Other facts to show in charts". Returns `FactView` objects, `null` for a missing fact. A marriage or divorce tag (`MARR`, `_NMR`, `DIV`, `ANUL`, `_SEPR`) is read from the families of the person as spouse and gives one entry per family with the fact, naming the other spouse in `partner`. The class docblock of `FactResolver` holds the rules for a preference that names the marriage or the divorce itself, for the null entries and for the order. The value of a tag with free text, such as `NOTE`, is not shortened, so a chart that lists such a tag has to shorten the row itself

### `src/Model/`
- **`Symbols`** — backed enum for genealogical symbols (Birth ★, Death †, en-dash separator, MarriageDateUnknown sentinel)
- **`NameAbbreviation`** — backed enum + `resolve()` helper for the name-abbreviation strategy used in chart labels (auto / given-first / surname-first)
- **`PlaceStyle`** — enum for the way a place name is shortened (`Full`, `Levels`, `CityCountry`, `CityIso2`, `CityIso3`)
- **`PlaceFormatSpec`** — `final readonly` value object holding a fully resolved place-formatting instruction (style, level count, from-which-end)
- **`PlaceFormatChoice`** — backed enum for the place-detail options a module offers in its configuration; label-free, so the consuming module supplies its own translations
- **`LifetimeLabels`** — `final readonly` value object with the texts of the lifetime label for a person without a complete range (born format, died format, deceased text). The consuming module builds it from its own translations
- **`NodeData`** — the person DTO of the linked tree charts (pedigree and descendants), serialised to JSON for the front end. The `id` is part of the payload only when a consumer sets one. An optional `facts` list of `FactView` or `null` entries, as the `FactResolver` returns it, is appended to the payload only when it is not empty
- **`FactView`**: `final readonly` value object for one fact of a chart box (tag, label, date, place, full place, value, partner, sort day). The sort day is the Julian day number of the first day of the date as written, without regard to a qualifier such as "after" or "before", zero without a usable date, so a consumer can order facts by time. Label, date and partner are plain text, and so is the name of a linked record that stands in for a pointer value, the other fields are not reduced
- **`NameSegment`** / **`NameSegmentKind`** — `final readonly` value object and backed enum for one drawable part of a name (given, surname, nickname, married)

### `src/Support/`
- **`CompactDateFormat`** — derives a locale-aware, compact (numeric) date format string from a locale's CLDR/ICU short-date pattern, for `DateProcessor`'s compact API. `fromIcuPattern()` is its pure pattern translation step
- **`TextDirection`** — resolves script direction (LTR/RTL) for arbitrary strings
- **`PlainText`**: reduces webtrees markup to plain text (strips the tags, decodes the entities)
- **`PlainName`**: returns the plain name of an individual without reading the formatted name markup, so text that another module added to the formatted name, such as a name badge, does not become part of the name (`PlainName::fromIndividual($individual)`). A name the viewer may not see is the text webtrees shows instead. A nickname keeps its quotation marks.
- **`MediaPreloader`**: loads the media objects of one generation of people in chunked statements before a chart walk reads the highlight image of each person, and decides the visibility of the media objects for a visitor in bulk by the rule of the core, so the statements of a request grow with the number of generations and not with the number of people. Create one instance per request and call `preload(Tree $tree, array $people)` for each generation. What a viewer sees does not change. A media object with a restriction notice of its own, a rule for an individual, the record of the account, a pending change, and the decision for an editor or a manager stay with the core
- **`PendingRecords`**: `xrefs(Tree $tree, array $xrefs, int $chunkSize)` returns the xrefs of the records with a pending change, and nothing for a viewer who is no editor. The preload of a chart leaves such a record to the record factory
- **`Locale/IsoCountryMap`** — maps free-text country names from GEDCOM PLAC lines to ISO-3166-1 codes, built on `ext-intl`; used by `PlaceProcessor`'s country-resolving styles

### `src/Module/`
- **`VersionInformation`** — checks GitHub releases for newer module versions, with file cache. No chart module references it directly; it is instantiated by this library's own `Traits\ModuleCustomTrait::customModuleLatestVersion()` (which overrides webtrees' core method), and the webtrees control panel invokes that trait method

### `src/Traits/`
- **`ModuleCustomTrait`** — overrides webtrees' `customModuleLatestVersion()` to route through `VersionInformation`, and provides the `assetUrl()` helper the marker interface declares
- **`ModuleChartTrait`** — shared chart-module helpers for the consuming modules

### `src/Facade/`
- **`ModuleAwareDataFacadeTrait`** / **`RouteAwareDataFacadeTrait`** — traits a chart module's DataFacade uses to receive the module instance and route access

### `src/Contract/`
- **`ModuleAssetUrlInterface`** — marker interface that declares webtrees' `assetUrl()` helper so `ImageProcessor` can be type-narrowed without `method_exists` runtime checks

### `src/Catalogue/`
- **`PunctuationResolver`**, **`CatalogueToolchain`** and **`FuzzyResolverCommand`** clear the fuzzy entries of a module's translation catalogues whose source text only changed in punctuation or spacing. `msgmerge` pairs the old translation with a slightly changed source text and marks it fuzzy, and `msgfmt` leaves fuzzy entries out of the compiled catalogue unless it is told to use them (see the gettext manual on [fuzzy entries](https://www.gnu.org/software/gettext/manual/html_node/Fuzzy-Entries.html) and on [`msgfmt`](https://www.gnu.org/software/gettext/manual/html_node/msgfmt-Invocation.html)). Every other fuzzy entry stays fuzzy and is counted and, up to a limit per catalogue, listed for a person to judge. An entry with a context is listed with the context and a bar in front of its source text. A translation whose separator was swapped is listed as well, behind a tilde, because the swap reads the order of the separators and cannot prove that a separator of the translation stands for the same place as one of the source text. The gettext tools write the catalogue, so its layout stays the one `msgmerge` produces. Run it from the language pipeline of a module between the merge and the compilation, with the binary Composer installs for this package, shown here under the default bin directory:

```
vendor/bin/resolve-fuzzy resources/lang/messages.pot resources/lang/*/messages.po
```

  It needs `msgcat`, `msgattrib` and `msgmerge` on the path. `Resolution` is the value object the resolver returns, `ParsedEntry` and `ResolvedEntry` carry the entries inside it, `PrintableText` filters control characters out of the report and `CatalogueToolException` is what a failing tool raises. The command reads every catalogue through `msgcat --no-wrap` first, so the resolver sees one canonical layout whatever layout the file had. A catalogue that gettext cannot read is named with a line of its own and left as it is, and so is one whose layout the resolver does not expect afterwards (`CatalogueLayoutException`), so run `msgmerge` over it first. A catalogue that cannot be rewritten, because its directory is not writable or a tool fails on it, is named the same way while the others go on. A catalogue that is missing, not readable or a link is named with a line of its own and left as it is, because the new file would replace a link, so name the file it points to. A rewritten catalogue keeps its permissions, and its owner and group where the process may set them. A comment block after the last entry belongs to no entry and is not kept when a catalogue is rewritten. Before a catalogue is read, it is merged once more from the template in a scratch copy, and a catalogue that this merge would change in any byte is refused the same way. To bring it into that layout, write it once with `msgmerge --previous --output-file=<new file> <catalogue> <template>` and replace the catalogue with the new file, because `msgmerge --update` leaves a file alone that it reads to the same entries. A catalogue that an older gettext wrapped differently, in long lines with a web address for example, is refused the same way until it is written once again. That covers a catalogue written by another tool or by hand, one laid out with other merge options, one merged from another template, and one with text the tools would cut or join when they read it, a NUL byte or a carriage return for example. The command exits with 1 as soon as one catalogue is refused or declined, and with 0 when every catalogue was processed, whatever stays fuzzy. When a separator of the source text was swapped and the translation holds a mark of the separator family with a space other than the plain one next to it (a no-break space for example), the entry stays fuzzy. Catalogues that are not UTF-8 and catalogues of tens of megabytes are outside what the command is built for, and nothing guards against them beyond the refusals above. The template has to be the one the catalogue was merged from. When it holds other entries, because a source text changed again or an entry is missing, or when the last merge would change or lose the translation of an entry or mark one fuzzy, the run names that catalogue, leaves it as it is and fails.

- **`WriteTranslationsCommand`** writes the translations a module keeps in one JSON file into its catalogues, with the right number of plural forms for each locale. The file maps a source text to its translation per locale, a plural text lists one string per form of the plural rule of the locale (a key with a context is written as `context` and `msgid` joined by U+0004):

  ```json
  {
      "Hello": {"de": "Hallo", "ru": "Привет"},
      "%s item": {"de": ["%s Ding", "%s Dinge"], "ru": ["%s вещь", "%s вещи", "%s вещей"]}
  }
  ```

  ```bash
  vendor/bin/write-translations --core-owned=dev/core-owned.pot dev/translations.json resources/lang/messages.pot resources/lang/*/messages.po
  ```

  Only an entry that has no translation yet is written. An entry that is fuzzy, that is already translated, that webtrees core translates itself (the optional `--core-owned` template) or that the file holds nothing for is left alone. A plural entry whose strings do not match the form count of the locale is refused and named, and the run exits with 1. The locale is the name of the directory of the catalogue and the number of forms comes from the plural rule of that locale. A catalogue whose header declares another number of plural forms than the locale has is refused and named before anything is written. So is a catalogue whose header declares none, when a plural entry would be written to it. The run exits with 1 when anything was refused or a file it needs is unusable, with 2 when the arguments are too few, and otherwise with 0. The catalogues have to be what a merge with the template writes, as for `resolve-fuzzy`, and a second run changes nothing.

### `src/View/` and `resources/views/`
- **`SharedViews`**: registers the view namespace `webtrees-module-base` for the views under `resources/views/`. A chart module calls `SharedViews::register()` from its `boot()` and renders a view with `view(SharedViews::NAMESPACE . '::<name>', [...])`. The views are part of the installed package and of the release archive of a module that requires it.
- **`center-button`**, **`png-export-button`** and **`svg-export-button`**: the toolbar buttons that center the chart and export it as PNG or SVG. Parameter: `title` (string, the translated title of the button, escaped by the view). The module renders the translation in its own view and passes it in, so the source text stays in the catalogue extraction of the module.
- **`checkbox`**: the checkbox of the webtrees core with a hidden field in front of it, so a form that is submitted with the box unchecked still carries the setting. Parameters: `label`, `name` and `unchecked` (strings), and the optional `checked`, `disabled`, `id` and `value` (default `1`).
- **`detail-panel`**: the `aside` detail panel of the tree charts. Parameters, all strings: `id` (element id, the title id is `<id>-title`), `moduleClass` (the class of the module for its own styling, next to the shared class `webtrees-detail-panel`), and the translated texts `closeLabel`, `hint`, `emptyText`, `individualLabel` and `centerLabel`. The parts the panel script of the chart library looks up carry its `data-panel` attributes. The view writes the shared rules of the panel (image, facts, place, title focus and the shadow of the offcanvas) in one `style` element scoped to the class `webtrees-detail-panel`, and a module keeps only the rules that are specific to its chart. The module keeps the `I18N::translate` calls, so its catalogue holds the texts.
- **`toolbar-style`**: the rules of the chart toolbar buttons (`.btn-chart`: the button, the hover of the primary button, the hover, the keyboard focus ring, the icon position and the icon size), written as one `style` element so they are in the document from the first paint. Parameter: `container` (string, the class of the element that holds the toolbar, without the dot). Every rule is scoped by that class. Only letters, digits, underscore and hyphen of the value reach the selector, and nothing is written when no such character remains. The view writes no markup besides the `style` element, so a module renders it once next to its toolbar.
- **`help-popover`**: the help button of the toolbar with its popover. Parameters: `id` (string, element id of the popover), `label` (string, the translated text for the button title and the region label), `rows` (list of `array{key: string, text: string, mode?: string}`, translated) and `activeMode` (`?string`, the mode whose rows start visible). A row without `mode` is always visible, a row of another mode starts with `d-none` and carries `data-help-mode`. The button is a `type="button"`, so the view can sit inside a form. The element carries no inline style. The view writes the rules for its size, bound by the viewport, and for its stacking order in one `style` element for the class `help-popover`, so they are in the document from the first paint. Every value is escaped with `e()`. The module keeps the `I18N::translate` calls, so its catalogue holds the texts.

### `src/Testing/`
- **`AbstractCatalogueStructureTestCase`**, a PHPUnit test case that checks the translation catalogues a module ships. Extend it in the module's `tests/` and return the catalogue directory from `languageDirectory()`:

```php
use MagicSunday\Webtrees\ModuleBase\Testing\AbstractCatalogueStructureTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
final class CatalogueStructureTest extends AbstractCatalogueStructureTestCase
{
    protected static function languageDirectory(): string
    {
        return __DIR__ . '/../resources/lang';
    }
}
```

  webtrees merges a module's catalogue over the catalogue of webtrees itself, so a plural entry with the wrong number of forms or an empty form damages the translation of the same text everywhere in the installation. The checks guard against that. They also compare the `%s` and `%d` placeholders of every plural form and of every singular entry with those of its source text, because a translation that drops, doubles or invents one loses an argument or breaks the sentence. Numbered placeholders may change their position, unnumbered ones may not, and an entry without a translation is skipped. PHPUnit is a dev dependency of the consuming module. The subclass carries `#[CoversNothing]` because it covers no class. A `phpunit.xml` with `requireCoverageMetadata="true"` demands the attribute. A module whose catalogues carry no plural string overrides `shipsPluralEntries()` and returns `false`. The case then checks that no plural entry exists, so one added later fails until the override is removed.

- **`EnglishLocaleFixture`**, **`RoutingFixture`**, **`ModuleSettingsFixture`** and **`MarkupFixture`**, the test helpers of the chart modules. All four are `final` classes with static methods, for the tests of the consuming module's own suite:
  - `EnglishLocaleFixture::install(array $messages = [], string $localeCode = 'en')` installs the English locale and a translator that knows the given messages, so translated texts are deterministic. A test that needs another locale, for example a right-to-left language, passes its code as the second argument.
  - `RoutingFixture::register(array $services = [])` registers a route factory that renders a route as its name and query, and a container that serves the route factory and the given services by their id. Asking for another id fails. It returns the route map that the route factory hands out, so a test can read back the routes that the code registers.
  - `ModuleSettingsFixture::seed(string $moduleName, array $preferences)` seeds the preferences of one module into an in-memory database, because the method that reads a preference is final. The consuming module builds its module object itself.
  - `MarkupFixture::xpathOf()`, `elements()` and `first()` parse rendered markup and find elements in it.
- **`PayloadToken`**, a `final` class with a static method for the privacy tests of the chart modules. `PayloadToken::occursIn(string $payload, string $token)` looks for a value in the JSON text of a chart payload. A numeric token such as a year counts as found only when no ASCII letter or digit touches it, so the digits of an asset hash or of a hexadecimal signature never count as a year, and a JSON escape counts as a separator. Any other token is a plain substring search.
- **`RealTreeFixture`**, a `final` class with static methods for tests that need the real schema, the real record factories and the real privacy engine. `RealTreeFixture::boot()` builds the webtrees schema in memory and logs in an administrator, `RealTreeFixture::importGedcom(string $gedcom, string $name, array $preferences = [])` imports a GEDCOM into a new tree record by record as the production import does and sets the given preferences on the new tree, and `RealTreeFixture::restoreMinimalDatabase()` gives the process the minimal database of `ModuleSettingsFixture` back and logs out the viewer that `boot()` logged in, and it drops the session, the site preferences and the record cache. The databases of both fixtures are SQLite in memory, so the PHP that runs the tests needs `pdo_sqlite`. A test that boots the real schema calls the restore in `tearDown()`, because `ModuleSettingsFixture` reuses the global connection.
- **`MediaDirectory`**, a `final` class for the tests that need image files. `create(string $prefix)` makes a temporary index directory with an empty media folder and sets it as the index directory of the site, `writeFile(string $name)` writes an image file into the media folder and `remove()` deletes the files and the folders. Create it in `setUp()`, after `RealTreeFixture::boot()`, and remove it in `tearDown()`.
- **`StatementLog`**, a `final` class with the static method `capture(Closure $action)`. It returns the SQL statements that the action sends, in the order sent, each as `array{query: string, bindings: list<string>}`, for the tests that count the lookups of a chart.

## Development

See [AGENTS.md](AGENTS.md) for the full development workflow, including the
`make link-base` sibling-clone pattern and the tooling-parity policy with
consumer modules.

Quick reference — this library has no module-local container; PHP runs
through the webtrees-docker buildbox:

```shell
cd /path/to/webtrees-docker && docker compose run --rm buildbox bash -c \
    'cd /var/webtrees/app/vendor/magicsunday/webtrees-module-base && composer ci:test'
```

Substitute `composer install`, `composer update`, `composer ci:cgl` or
`composer ci:rector` for the last command as needed.

## License

GPL-3.0-or-later — see [LICENSE](LICENSE).
