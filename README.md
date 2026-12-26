
# ***PHP-Documentation-Check***

This project compares PHP function and method signatures from different sources and can automatically update XML synopsis types in `php/doc-en`.

The main goal is to create small, reviewable pull requests for the `php/doc-en` repository, using `php-src` stubs as the source of truth for manual pages.

### install
```bash
mkdir php-doc-workspace
cd php-doc-workspace/

git clone https://github.com/php/doc-en.git # required for the doc-en sync workflow
git clone https://github.com/php/php-src.git # required for the doc-en sync workflow; this is the source of truth for synopsis updates
git clone https://github.com/jetbrains/phpstorm-stubs.git # optional: useful for static analysis comparisons or alternative stub sources
git clone https://github.com/vimeo/psalm.git # optional: only if you want to check it
git clone https://github.com/phpstan/phpstan-src.git # optional: only if you want to check it
git clone https://github.com/voku/php-doc-fixer.git

cd php-doc-fixer/
composer install --prefer-dist
```

Recommended directory layout:

```text
php-doc-workspace/
├── doc-en/
├── php-src/
├── php-doc-fixer/
├── phpstorm-stubs/   # optional
├── phpstan-src/      # optional
└── psalm/            # optional
```

### fix the whole manual in one go

```bash
composer scan-all    # shows what is wrong, and changes nothing
composer fix-all     # fixes everything that is certain
```

Both use `../doc-en` and `../php-src`. Pass options and another path after `--`:

```bash
composer scan-all -- --report=report.md                      # also lists everything that a person has to review
composer fix-all -- --only=parameter-names                   # one topic, so that the pull request stays small
composer fix-all -- ../doc-en/reference/phar                 # one directory or one page
composer fix-all -- --php-src=../php-src-8.5 --php-src=../php-src-8.6
php bin/phpdocfixer manual --help                            # all topics and options
```

The manual describes all supported versions, so a difference is only fixed if the manual is wrong for **every** version. If it is still right for one of them, then the change needs an entry in the changelog of the page. For a git clone, the four newest `PHP-x.y` branches are read in addition to the checked-out files; the clone itself is not touched, but the branches have to be there (`git fetch origin PHP-8.5:refs/remotes/origin/PHP-8.5` for a shallow clone).

There are two kinds of fixes, and the output counts them separately:

- **by rules**: the change follows from `php-src`, so new mistakes are found too.
- **by patches**: a person wrote and checked the change, e.g. the description of an exception. These are in `resources/patches/`.

| Topic | Compared with | Fixes |
| --- | --- | --- |
| `synopsis-types`, `synopsis-parameters`, `synopsis-modifiers` | the stubs | if it is unambiguous |
| `parameter-names` | the stubs | if only one parameter can be meant |
| `return-values` | the return type in the stubs | `&return.success;`, `&return.void;` and `&return.true.always;` |
| `deprecations` | the attribute `#[\Deprecated]` in the stubs of the newest released version | adds the warning and the entry in the changelog |
| `changelog` | the stubs of each released version with the one before | adds the entry if the return type changed from `bool` to `true` |
| `ini-settings` | the `PHP_INI_ENTRY()` macros in the C files | if the handler has no check of its own |
| `examples` | the PHP syntax and the signatures of the called functions | only reported |
| `example-outputs` | the messages of PHP 8 | "Undefined index/offset/variable" |
| `exceptions` | the C code of the function (only the newest version) | only reported |
| `placeholders` | the text of the template for new pages | only reported |
| `missing-pages` | the stubs of the oldest version with the newest one, also if it is still in development | only reported, and only if the whole manual is checked |
| all others | | only patches |

Examples are parsed, but never executed. So an output that is wrong for another reason is not found.

#### patches

A patch is a normal diff of `doc-en` with a description in the first line, and the name of the file is the topic:

```bash
(echo 'exceptions of the Phar extension'; echo; git -C ../doc-en diff) > resources/patches/phar-exceptions.diff
```

A patch can also create a file in an existing directory (`git add -N` shows it in the diff), and it can add a text that many pages share to `language-snippets.ent` or `reference/<extension>/entities.ent`. The rules use such a text instead of writing the same one again, and it is only added if a page needs it. Patches are applied before the rules. With a single page as the path, only this page and its shared texts are changed, so pass the directory to create the new pages too.

It is only applied if the text around it is still the same and unique. A page that already has the change is skipped, and a page that was changed in another way is reported. If the same lines are on the page more than once, use more context, e.g. `git diff -U5`. Delete a patch as soon as it is merged in `php/doc-en`.

#### weekly check

The workflow "PHP manual" compares `php/doc-en` with `php-src` every Monday, also for new PHP versions. You can start it at any time: "Actions" > "PHP manual" > "Run workflow". Its summary shows what is new since the last check, and the artifact has the report and one patch for each topic. It never opens a pull request, because a person has to review every change for `php/doc-en`.

The same check on your computer, it does not change the two repositories:

```bash
.github/scripts/check-manual.sh ../doc-en ../php-src /tmp/manual
git -C ../doc-en apply /tmp/manual/patches/ini-settings.diff
```

### supported checks and sources

Besides `manual`, this repository supports two comparison modes for the types:

1. **Documentation sync (`run`)**
   - compares XML synopsis types from `php/doc-en/reference/`
   - against PHP stub files from a selected stub source
   - can optionally auto-fix directly safe XML updates

2. **Static analysis comparison (`static_analysis`)**
   - compares static-analysis call maps such as PHPStan or Psalm
   - against a selected stub source
   - reports mismatches, but does not edit files

Recommended source choices:

| Use case | Compare | Recommended source of truth |
| --- | --- | --- |
| Update `php/doc-en` manual pages | `doc-en/reference/` vs stubs | `php-src/*.stub.php` |
| Compare PHPStan call maps | `phpstan-src/resources/functionMap.php` vs stubs | `php-src/*.stub.php` or PhpStorm stubs |
| Compare Psalm call maps | `psalm/dictionaries/CallMap_84.php` vs stubs | PhpStorm stubs or `php-src/*.stub.php` |
| Explore alternative stub differences | static-analysis maps vs stubs | `phpstorm-stubs/*.php` |

For `php/doc-en` pull requests, use `php-src` as the source of truth.

### project shortcuts
```bash
composer test
composer scan-all
composer fix-all
composer scan-docs -- ../doc-en/reference/
composer fix-docs -- ../doc-en/reference/
```

`scan-docs` and `fix-docs` only compare types, and only with the checked-out version of `php-src`. Prefer `scan-all` and `fix-all` for pull requests.

`scan-docs` and `fix-docs` use `../php-src` with `.stub.php` files so `php-src` is the source of truth for `php/doc-en` pull requests.

The `run` command normalizes refined and pseudo-types back to manual-safe synopsis types by default, including collapsing array value info such as `int[]` to `array`. Pass `--remove-array-value-info="false"` if you need to keep that information for a custom comparison.

`fix-docs` re-checks the XML after updating files, so it exits successfully when all detected mismatches were applied automatically and reports the remaining count if manual follow-up is still needed. It can update both single types and union types in either direction when the XML synopsis and stub signature disagree.

If the full `reference/` diff is too large for one review, run the same commands against extension or module subdirectories and open smaller pull requests, for example `../doc-en/reference/bc/` or `../doc-en/reference/mysqli/`.

### recommended workflow for reviewable `php/doc-en` pull requests

Use this workflow when the goal is to fix the PHP manual step by step:

1. work in a shared parent directory with `doc-en`, `php-src`, and `php-doc-fixer` as sibling directories
2. run `composer install --prefer-dist`
3. run `composer test`
4. pick one manageable target:
   - all of `../doc-en/reference/` for a broad audit
   - or one module such as `../doc-en/reference/bc/`, `../doc-en/reference/mysqli/`, `../doc-en/reference/array/`
5. run `composer scan-docs -- <target>`
6. run `composer fix-docs -- <target>`
7. run `composer scan-docs -- <target>` again
8. review the XML diff in `../doc-en`
9. keep only a reviewable scope in the `php/doc-en` branch
10. open the pull request in `php/doc-en`, not in `voku/php-doc-fixer`

Practical guidance:

- prefer one extension or one focused topic per PR
- let `fix-docs` apply the straightforward synopsis changes first
- use the second scan output as the list of remaining manual follow-up items
- if a directory still produces too many changes, narrow the target again
- keep this repository unchanged unless you are improving the fixer or its documentation

### full doc-en sync workflow (for a local coding agent)

Use this when you want the agent to download the related repositories and apply all directly fixable synopsis updates from `php-src` into `php/doc-en`.

```bash
cd php-doc-workspace/php-doc-fixer/

composer install --prefer-dist
composer test

# inspect all current mismatches
composer scan-docs -- ../doc-en/reference/

# apply all automatic fixes
composer fix-docs -- ../doc-en/reference/

# confirm what is still left afterwards
composer scan-docs -- ../doc-en/reference/
```

Expected behavior:

- `composer test` validates the fixer itself.
- `composer scan-docs` reports mismatches between `php-src` stubs and the XML synopsis files in `doc-en/reference/`.
- `composer fix-docs` updates directly fixable XML synopsis types in place and re-checks the result before exiting.
- A final `composer scan-docs` shows the remaining manual follow-up items, if any.

Suggested handoff for a local coding agent:

- clone or update `doc-en`, `php-src`, and `php-doc-fixer` as sibling directories
- run `composer install --prefer-dist` in `php-doc-fixer`
- run `composer test`
- run `composer scan-docs -- ../doc-en/reference/`
- run `composer fix-docs -- ../doc-en/reference/`
- run `composer scan-docs -- ../doc-en/reference/` again
- review the diff in `../doc-en/reference/`
- if the diff is too large, repeat the same workflow for smaller subdirectories such as `../doc-en/reference/bc/`
- open the pull request in `php/doc-en`, not in `voku/php-doc-fixer`

### command for analysing static code analysis stubs (PHPStan, Psalm, ...)
```
php bin/phpdocfixer static_analysis [--remove-array-value-info="true"] [--stubs-path="vendor/jetbrains/phpstorm-stubs/"] [--stubs-file-extension=".php"] ../phpstan-src/resources/functionMap.php
```

#### example: check types from php-src against static code analysis stubs from PHPStan
```
php bin/phpdocfixer static_analysis --remove-array-value-info="true" --stubs-path="../php-src/" --stubs-file-extension=".stub.php" ../phpstan-src/resources/functionMap.php
```

The static-analysis flow also normalizes PHPStan-only pseudo-types such as `class-string<T>`, `list<T>`, array shapes, callable signatures, and `int-mask<...>` back to comparable native types before reporting mismatches.

#### example: check types from phpstorm-stubs (mysqli) against static code analysis stubs from PHPStan
```
php bin/phpdocfixer static_analysis --stubs-path="../phpstorm-stubs/mysqli/" ../phpstan-src/resources/functionMap.php
```

#### example: check types from PhpStorm stubs against static code analysis stubs from Psalm
```
php bin/phpdocfixer static_analysis ../psalm/dictionaries/CallMap_84.php
```

Notes:

- `static_analysis` defaults to `vendor/jetbrains/phpstorm-stubs/` when `--stubs-path` is omitted
- `static_analysis` defaults to `--stubs-file-extension=".php"`
- parameter names are ignored in static-analysis mode; parameter type order is compared


### command for analysing and fixing the php documentation
```
php bin/phpdocfixer run [--auto-fix="true"] [--remove-array-value-info="true"] [--stubs-path="../php-src/"] [--stubs-file-extension=".stub.php"] ../doc-en/reference/
```

#### example: sync types from php-src stubs into the php-documentation
```
php bin/phpdocfixer run --auto-fix="true" --stubs-path="../php-src/" --stubs-file-extension=".stub.php" ../doc-en/reference/
```

#### example: run the full scan and then apply all directly fixable updates
```
composer scan-docs -- ../doc-en/reference/
composer fix-docs -- ../doc-en/reference/
```

#### example: sync types from php-src into the php-documentation, but only for BCMath (bc)
```
php bin/phpdocfixer run --auto-fix="true" --stubs-path="../php-src/" --stubs-file-extension=".stub.php" ../doc-en/reference/bc/
```

Notes:

- `run` defaults to `vendor/jetbrains/phpstorm-stubs/` when `--stubs-path` is omitted
- for `php/doc-en` work, pass `--stubs-path="../php-src/" --stubs-file-extension=".stub.php"` or use the composer shortcuts
- `run` compares both return types and parameter names/types
- when `--auto-fix="true"` is enabled, the command re-scans after writing files and reports the remaining mismatch count
