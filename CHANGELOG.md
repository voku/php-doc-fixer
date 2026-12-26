# Changelog

### Unreleased

- add the command `manual` (`composer scan-all`, `composer fix-all`): checks the whole manual against all supported versions of php-src and fixes synopses, parameter names, return values, ini settings and outputs of examples
- `manual`: add missing warnings and changelog entries for deprecated functions, and missing changelog entries if the return type changed from `bool` to `true` (other changed signatures are only reported)
- add reviewed patches for changes that do not follow from php-src
- patches can create new pages and add shared texts (`language-snippets.ent`, `reference/<extension>/entities.ent`), and the rules use these texts
- fix `run --auto-fix=true`: it deleted parameters if a type of a later parameter had changed, and it changed unrelated lines

### 0.1.0 (2020-11-16)

- init
