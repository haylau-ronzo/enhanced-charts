# Enhanced Charts

Enhanced Charts is a third-party webtrees `2.2.6` module that adds a configurable tree home-page block named `Enhanced Charts`.

Version `0.2.0` provides the public `Enhanced Hourglass` release for the `Enhanced Charts` module.

It does not modify webtrees core files.

## Compatibility

- tested with webtrees `2.2.6`
- intended for webtrees `2.2.x`
- future webtrees versions must be re-tested before use

The module includes a lightweight runtime compatibility check. If the current webtrees version is outside the supported `2.2.x` range, the module will not crash. Instead, it will show an admin-visible compatibility warning and keep public output safe.

## Included in `0.2.0`

This public release provides one module-side chart mode: `Enhanced Hourglass`.

- tree home-page block: `Enhanced Charts`
- public chart mode:
  - `Enhanced Hourglass`
- configurable root individual
- configurable ancestor and descendant generation counts
- configurable spouse inclusion
- configurable root-sibling inclusion for `Enhanced Hourglass`
- configurable per-person chart/action menus for `Enhanced Hourglass`
- configurable sex/root-specific card background colours for `Enhanced Hourglass`
- optional developer diagnostics showing saved settings, renderer path, final parameter mapping, and validated style variables

## Current mode summary

`Enhanced Hourglass`:

- renders module-side
- preserves the built-in Hourglass structural baseline and connector classes
- applies:
  - `ancestor_generations`
  - `descendant_generations`
  - `include_siblings`
  - `name_display`
  - `date_display`
  - `photo_display`
  - `show_person_actions`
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
- has higher update risk because it forks a small webtrees `2.2.6` Hourglass template subset

## Current limitations

- Historical/internal built-in Hourglass wrapper code still uses one shared generation count for ancestors and descendants, but it is not part of the public 0.2.0 release scope.
- `Enhanced Hourglass` currently gathers siblings only for the selected root person from parent-family relationships; sibling spouses remain future work
- Earlier built-in wrapper experiments remain historical/internal and are not part of the public `0.2.0` release scope
- `Enhanced Hourglass` uses module-side ancestor expansion rather than the built-in AJAX branch-expansion path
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

## Documentation

These files are retained as technical reference notes for the source distribution.

- `docs/webtrees_module_findings.md`
- `docs/supported_chart_options.md`
- `docs/hourglass_layout_audit.md`
- `docs/UPGRADE_TESTING.md`

## Packaging

Create the public release archive so it contains a top-level `enhanced-charts/` folder, not loose module files.
