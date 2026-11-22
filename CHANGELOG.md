# Changelog

## 0.3.2 - 2026-11-22

- Fixed incorrect rendering of apostrophes and HTML entities in individual names caused by double-escaping webtrees formatted names.
- Fixed related name rendering in chart labels, root headings, photo alt text, family labels and diagnostics while preserving safe HTML escaping and nickname quotation marks.

## 0.3.1 - 2026-07-09

- Added a nickname display option to show nicknames in quotation marks while keeping the existing default behaviour.
- Added a short numeric date separator option for configurable chart cards: slash (`/`) or hyphen (`-`).
- Added module translation support for `resources/lang/*.po` files using the normal webtrees custom-module translation hook.
- Changed nickname-based chart-card formatting to prefer public-safe webtrees name data so signed-out visitors can see the same visible nickname form without exposing hidden/private nickname facts.
- Added a Windows release packaging script that refreshes the staged module folder and writes Linux-compatible ZIP entry names using forward slashes.

## 0.3.0 - 2026-07-08

- Reworked module-side `Enhanced Hourglass` into a coordinate-grid layout with the root fixed in the middle, descendants rendered to the left, and ancestors rendered to the right.
- Kept root spouses/partners as root-family context and did not add spouse ancestors unless that spouse is selected as the root.
- Deferred sibling display in the coordinate-grid path and stopped showing descendant family labels.
- Added branch-specific expand/collapse on the module-side `Enhanced Hourglass` path.
- Split chart surface controls into:
  - `chart_background_mode` (`Default` / `Custom`)
  - `chart_background_custom`
  - `chart_grid_lines` (`Off` / `Subtle` / `Visible`)
- Set `Enhanced Hourglass` generation limits to:
  - ancestors `1` to `4`
  - descendants `1` to `3`
- Kept default generation settings at:
  - ancestors `2`
  - descendants `2`
- Removed the temporary `layout_debug=1` descendant allocation diagnostic output before release preparation.

## 0.2.1

- Added Name display option: `Nickname + surname`.
- Uses the webtrees Nickname field when available, otherwise falls back to first given name + surname.
- Internal saved setting value remains compatible.

## 0.2.0

- Public release note: this version provides the module-side `Enhanced Hourglass` implementation as the public release scope.
- Public compatibility target: tested with webtrees `2.2.6`, intended for webtrees `2.2.x`, and future webtrees versions should be re-tested before use.
- Earlier built-in wrapper paths remain in the codebase as historical/internal work and are not advertised as public `0.2.0` release modes.
- Simplified the module-side Hourglass chart selector to a single `Enhanced Hourglass` entry with internal key `enhanced_hourglass`.
- Added `src/Renderer/WebtreesHourglassLayoutRenderer.php`.
- Added a forked webtrees Hourglass template subset for the module-side Enhanced Hourglass mode:
  - `resources/views/enhanced-hourglass-configurable.phtml`
  - `resources/views/enhanced-hourglass-configurable-children.phtml`
  - `resources/views/enhanced-hourglass-configurable-parents.phtml`
  - `resources/views/enhanced-hourglass-configurable-person-box.phtml`
  - `resources/views/enhanced-hourglass-configurable-root-families.phtml`
- Preserved the built-in Hourglass relationship structure and connector classes while replacing person-box output module-side.
- Made these public-facing settings genuinely affect `Enhanced Hourglass`:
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
- Changed `descendant_generations` on `Enhanced Hourglass` to mean generations below the root:
  - `1` = direct children
  - `2` = grandchildren
- Added root-sibling rendering for `include_siblings`, sourced from the root person's parent families without duplicating the root card.
- Grouped root descendants by spouse family so children remain attached to the correct root family/couple when the root has multiple spouse families.
- Added sex/root-specific configurable card background settings:
  - male cards
  - female cards
  - unknown/other cards
  - root card
- Removed the earlier unreleased generic `card_background` / `card_background_custom` setting path.
- Switched custom colour configuration inputs to paired visual colour pickers plus validated hex fields.
- Stopped showing ancestor/descendant/spouse context labels in configurable person cards.
- Restored a module-side chart/actions menu on configurable person cards using enabled webtrees chart modules where available.
- Hid internal XREF values from normal visitors by default, with optional `never` / `admins` / `always` visibility control.
- Switched configurable card defaults to theme-friendly colours and validated CSS-variable output.
- Added diagnostics describing whether rendering is delegated to a built-in route or handled module-side, plus the webtrees baseline files used by the configurable path.
- Added Enhanced Hourglass diagnostics for sibling xrefs/count, descendant count/depth, root family count, and duplicate visual xrefs.
- Added module-side ancestor expansion for `Enhanced Hourglass`; automatic scroll-after-expansion follow-up work remains parked.
- Updated the Hourglass audit and support documentation to explain the forked-template subset, separate generation handling, and root-sibling scope.

## 0.1.0

- Added the initial third-party `Enhanced Charts` module.
- Added a configurable tree home-page block named `Enhanced Charts`.
- Wrapped the built-in Pedigree, Descendants, and Hourglass chart modules.
- Stabilised the initial built-in wrapper release as version `0.1.0`.
- Confirmed supported built-in chart modes:
  - Pedigree: root individual + ancestor generations
  - Descendants: root individual + descendant generations
  - Hourglass: root individual + shared generations + spouse toggle
- Fixed `root_xref` persistence and block rendering when no root was saved.
- Fixed the disabled-form-control save bug so posted values are no longer dropped by the browser.
- Fixed the mutable `Validator` save-normalisation bug that caused posted settings to fall back to old saved values.
- Added compatibility guidance for webtrees `2.2.6` / `2.2.x` and a lightweight runtime compatibility warning for future webtrees versions.
- Added upgrade-testing and local smoke-test scaffolding for safer updates.
