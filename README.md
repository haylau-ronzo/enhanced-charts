# Enhanced Charts

Enhanced Charts is a third-party webtrees `2.2.6` module that adds a configurable tree home-page block named `Enhanced Charts`.

Public/stable release is currently `0.3.2`.

It does not modify webtrees core files.

## Compatibility

- tested with webtrees `2.2.6`
- intended for webtrees `2.2.x`
- future webtrees versions must be re-tested before use

The module includes a lightweight runtime compatibility check. If the current webtrees version is outside the supported `2.2.x` range, the module will not crash. Instead, it will show an admin-visible compatibility warning and keep public output safe.

## Included in `0.3.2`

Version `0.3.2` fixes double-escaping of formatted individual names, including apostrophes and HTML entities in chart labels, root headings, photo alt text and related display contexts. Safe HTML escaping is preserved.

This release provides one module-side chart mode: `Enhanced Hourglass`.

- tree home-page block: `Enhanced Charts`
- public chart mode:
  - `Enhanced Hourglass`
- configurable root individual
- configurable ancestor and descendant generation counts
- configurable spouse inclusion
- configurable per-person chart/action menus for `Enhanced Hourglass`
- configurable branch-specific expand/collapse for `Enhanced Hourglass`
- configurable chart surface background and grid-line settings for `Enhanced Hourglass`
- configurable sex/root-specific card background colours for `Enhanced Hourglass`
- optional developer diagnostics showing saved settings, renderer path, final parameter mapping, and validated style variables

## Current mode summary

`Enhanced Hourglass`:

- renders module-side
- uses a coordinate-grid layout while preserving the built-in Hourglass structural baseline and connector classes
- keeps the selected root person fixed in the middle
- places descendants to the left and ancestors to the right
- shows root spouses/partners as root-family context
- does not show spouse ancestors unless that spouse is selected as the root
- does not show siblings in the current coordinate-grid path
- does not show descendant family labels
- supports branch-specific expand/collapse
- applies:
  - `ancestor_generations`
  - `descendant_generations`
  - `name_display`
  - `date_display`
  - `photo_display`
  - `show_person_actions`
  - `chart_background_mode`
  - `chart_background_custom`
  - `chart_grid_lines`
  - `text_alignment`
  - `card_vertical_alignment`
  - `card_size`
  - `font_size`
  - `male_card_background`
  - `female_card_background`
  - `unknown_card_background`
  - `root_card_background`
  - `border_colour`
  - `border_thickness`
  - `connector_colour`
  - `connector_thickness`
- caps:
  - ancestors `1` to `4`
  - descendants `1` to `3`
- defaults:
  - ancestors `2`
  - descendants `2`
- has higher update risk because it forks a small webtrees `2.2.6` Hourglass template subset

## Current limitations

- Historical/internal built-in Hourglass wrapper code still uses one shared generation count for ancestors and descendants, but it is not part of the public 0.2.1 release scope.
- sibling display remains deferred in the current coordinate-grid `Enhanced Hourglass` path
- Earlier built-in wrapper experiments remain historical/internal and are not part of the public `0.2.1` release scope
- `Enhanced Hourglass` uses module-side branch expansion rather than the built-in AJAX branch-expansion path
- `Enhanced Hourglass` restores the chart/actions menu but not the built-in magnifying-glass fact popup yet
- privacy-safe webtrees labels such as `Private` remain in effect for hidden records

## Theme and safety notes

- default configurable styling inherits from the active webtrees theme through Bootstrap/theme variables where possible
- custom colours are accepted only as validated `#RGB` or `#RRGGBB` values
- configurable card backgrounds are controlled only through separate male, female, unknown/other, and root settings
- the configuration form now pairs each custom-colour hex field with a visual colour picker; the stored value remains a validated hex string
- the module never outputs raw user CSS; it emits only a fixed set of CSS custom properties with validated values

## Installation

1. Copy the `enhanced-charts` folder into your webtrees `modules_v4/` directory.
2. Open the webtrees control panel.
3. Confirm the module appears in the module list as `Enhanced Charts`.
4. Add the `Enhanced Charts` block to a tree home page.

## Translation

The module uses webtrees `I18N::translate(...)` wrappers for module-owned UI text.

Add gettext translation files under `resources/lang/` using the normal webtrees custom-module pattern, for example `resources/lang/de.po`.

The included `resources/lang/en.po` file is a minimal starter catalog header for this module.

## Documentation

These files are retained as technical reference notes for the source distribution.

- `docs/webtrees_module_findings.md`
- `docs/supported_chart_options.md`
- `docs/hourglass_layout_audit.md`
- `docs/UPGRADE_TESTING.md`

## Packaging

Create the public release archive from the staged `build/enhanced-charts/` folder so it contains a top-level `enhanced-charts/` folder, not loose module files.

On Windows, use:

```powershell
powershell -ExecutionPolicy Bypass -File .\build\package-release.ps1
```

This script refreshes `build/enhanced-charts/` from the current repo contents, then creates `enhanced-charts-<version>.zip` with ZIP entry names forced to forward slashes `/` for Linux/webtrees compatibility.
