# Changelog

## 0.3.0 - 2026-12-18

Fixes from the Moodle Marketplace review (MMRT-376).

### Security
- Images in online text submissions and in grader feedback no longer make the server fetch an address. Images stored in Moodle are read through the File API and embedded in the PDF; every other image, stylesheet or external source is removed before the PDF is created.

### Fixed
- Exporting a PDF no longer stops with "$PAGE->context was not set" when developer debugging is on.
- Team submission assignments are now exported: the evidence comes from the student's team submission.
- The user search loads every name field, so no debugging notice is logged for each result.

### Changed
- The activity timeline is read through the log manager, so it works with any enabled log store and no longer queries the standard log table directly. At most 500 entries are shown per activity.
- All interface and PDF text now comes from the language pack, so it can be translated.
- The export screens are built from Mustache templates instead of HTML in JavaScript.
- Standard Moodle file headers on every file; the README states Moodle 4.2 to 5.3, matching version.php.

Nothing to do after upgrading.

## 0.2.3 - 2026-12-09

### Changed
- File headers name LMS Labs instead of a placeholder. No change to how it works.

## 0.2.2 - 2026-12-07

### Changed
- Supports Moodle 5.3. The declared supported range now runs to Moodle 5.3 (tested on 5.3.2), so the plugins overview no longer warns that this plugin does not support the site's Moodle version. Also tidies the code so it passes Moodle's own plugin checks (code style, documentation and build files only; no change to how it works). Nothing to do after upgrading.
