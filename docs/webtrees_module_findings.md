# webtrees Module Findings

This note started as the inspection record for version `0.1.0` and was extended for public version `0.2.0`, which adds a first custom renderer while keeping older built-in wrapper work as historical/internal context.

## Scope inspected

The following webtrees `2.2.6` files were inspected before building the original wrapper work and the later `Enhanced Hourglass` renderer:

- `modules_v4/README.md`
- `app/Module/ChartsBlockModule.php`
- `app/Module/PedigreeChartModule.php`
- `app/Module/DescendancyChartModule.php`
- `app/Module/HourglassChartModule.php`
- `app/Module/InteractiveTreeModule.php`
- `app/Module/FanChartModule.php`
- `app/Module/TimelineChartModule.php`
- `app/Module/ModuleBlockInterface.php`
- `app/Module/ModuleBlockTrait.php`
- `app/Module/ModuleChartTrait.php`
- `app/Module/ModuleCustomInterface.php`
- `app/Module/ModuleCustomTrait.php`
- `app/Services/ModuleService.php`
- `resources/views/modules/charts/config.phtml`
- `resources/views/modules/charts/chart.phtml`

## Historical built-in block and wrapper findings

The built-in tree home-page charts block is implemented by `app/Module/ChartsBlockModule.php`.

It stores only two block settings:

- `type`
- `pid`

It maps the selected type to one of the built-in chart modules and renders a spinner block with `data-wt-ajax-url`, allowing the selected chart to load asynchronously.

The built-in block supports these chart types:

- `pedigree`
- `descendants`
- `hourglass`
- `treenav` (interactive tree)

These sections are historical context only. They describe earlier wrapper experiments and dormant code paths, not the public `0.2.0` release scope.

### Pedigree chart

File inspected:

- `app/Module/PedigreeChartModule.php`

Observed supported URL parameters:

- `xref`
- `tree`
- `generations`
- `style`
- `ajax`

Historical `0.1.0` wrapper mapping:

- `root_xref -> xref`
- `ancestor_generations -> generations`
- fixed `style=right`
- embedded block rendering adds `ajax=1`

Observed limitations:

- no chart option for sibling inclusion
- no chart option for name formatting
- no chart option for date formatting
- no public chart option for photo display

### Descendants chart

File inspected:

- `app/Module/DescendancyChartModule.php`

Observed supported URL parameters:

- `xref`
- `tree`
- `generations`
- `style`
- `ajax`

Historical `0.1.0` wrapper mapping:

- `root_xref -> xref`
- `descendant_generations -> generations`
- fixed `style=tree`
- embedded block rendering adds `ajax=1`

Observed limitations:

- no configurable spouse inclusion toggle for the tree renderer
- no configurable sibling inclusion toggle
- no configurable name formatting
- no configurable date formatting
- no public chart option for photo display

### Hourglass chart

File inspected:

- `app/Module/HourglassChartModule.php`

Observed supported URL parameters:

- `xref`
- `tree`
- `generations`
- `spouses`
- `ajax`

Historical `0.1.0` wrapper mapping:

- `root_xref -> xref`
- `ancestor_generations -> generations`
- `include_spouses -> spouses`
- embedded block rendering adds `ajax=1`

Observed limitations:

- one shared generation count is used for both ancestors and descendants
- no configurable sibling inclusion toggle
- no configurable name formatting
- no configurable date formatting
- no public chart option for photo display

## Historical wrapper risk summary

The earlier wrapper work depends on:

- built-in module class names
- built-in chart route parameter names
- the current `chartUrl()` behaviour of the inspected modules
- the current block interfaces and block storage schema
- the current `block_setting` cache behaviour in `AbstractModule`

If a future webtrees release changes chart routes, parameters, async rendering, or module discovery/loading rules, those dormant wrapper paths may need a targeted update before reuse.

## Privacy and access control considerations

The module relies on normal webtrees chart modules and individual record URLs instead of custom chart SQL or direct record rendering.

This preserves existing webtrees behaviour for:

- public/private individual visibility
- living/private filtering
- chart access control
- theme compatibility

The module code does not query the database directly for chart data. It delegates chart rendering to existing webtrees modules and uses normal webtrees APIs for record lookup.

The one direct database read in the wrapper/module code is for this module's own `block_setting` rows. It does not read genealogy records and therefore does not bypass privacy controls.

## Additional findings for Enhanced Hourglass

Version `0.2.0` adds a first custom renderer and therefore needed extra API checks.

Additional webtrees files inspected:

- `app/Individual.php`
- `app/Family.php`
- `app/GedcomRecord.php`
- `app/Date.php`
- `app/Module/InteractiveTree/TreeView.php`
- `resources/views/chart-box.phtml`
- `app/Helpers/functions.php`

Useful APIs confirmed during implementation:

- `Individual::spouseFamilies()`
- `Individual::childFamilies()`
- `Individual::findHighlightedMediaFile()`
- `Individual::displayImage()`
- `Individual::getBirthDate()`
- `Individual::getDeathDate()`
- `Individual::getAllNames()`
- `Family::spouse()`
- `Family::spouses()`
- `Family::children()`
- `GedcomRecord::fullName()`
- `Date::display()`

Implementation findings:

- the module folder under `modules_v4/` is outside the local server `public/` docroot, so a direct stylesheet URL such as `/public/modules_v4/...` is not reliable in this local setup
- for the custom renderer, loading module CSS inline from the module view is the safest local-compatible option that avoids changing webtrees core or server layout
- the custom renderer can stay privacy-safe by traversing only `Individual` and `Family` objects returned by webtrees APIs, instead of querying genealogy records directly
- `Individual::getAllNames()` exposes the structured name parts needed to make `name_display` visibly functional without rewriting the core name parser
- `Individual::findHighlightedMediaFile()` allows the module to suppress thumbnail markup entirely when no highlighted image exists, avoiding broken `<img>` output

Current renderer limitations:

- ancestor layout is intentionally simple HTML/CSS rather than a full graph engine
- no drag-to-pan or zoom in this pass
- sibling spouses are still deferred
- ancestor spouse display is limited to the direct parent family structure rather than all spouse families for every ancestor

## Built-in Hourglass layout audit summary

After testing the first custom renderer, the preferred direction changed back toward the built-in webtrees Hourglass structure.

Built-in Hourglass files inspected in detail:

- `app/Module/HourglassChartModule.php`
- `resources/views/modules/hourglass-chart/page.phtml`
- `resources/views/modules/hourglass-chart/chart.phtml`
- `resources/views/modules/hourglass-chart/children.phtml`
- `resources/views/modules/hourglass-chart/parents.phtml`
- `resources/views/chart-box.phtml`
- `public/css/administration.min.css`

Key findings:

- the built-in Hourglass relationship layout provides the desired spouse/child/ancestor structure baseline
- the built-in Hourglass person-box markup is hardcoded through `view('chart-box', ...)`
- genuine person-box rendering changes required copying/forking a subset of the Hourglass templates

See:

- `docs/hourglass_layout_audit.md`

## Enhanced Hourglass follow-up

The public release now exposes one module-side Hourglass path:

- `enhanced_hourglass`

Current implementation:

- renders module-side
- keeps the built-in Hourglass relationship structure and connector classes
- swaps person-box output for module formatting

Exact webtrees `2.2.6` baseline referenced for `enhanced_hourglass`:

- `app/Module/HourglassChartModule.php`
- `resources/views/modules/hourglass-chart/chart.phtml`
- `resources/views/modules/hourglass-chart/children.phtml`
- `resources/views/modules/hourglass-chart/parents.phtml`
- `resources/views/chart-box.phtml`

Exact module files added for `enhanced_hourglass`:

- `src/Renderer/WebtreesHourglassLayoutRenderer.php`
- `resources/views/enhanced-hourglass-configurable.phtml`
- `resources/views/enhanced-hourglass-configurable-children.phtml`
- `resources/views/enhanced-hourglass-configurable-parents.phtml`
- `resources/views/enhanced-hourglass-configurable-person-box.phtml`
- `resources/views/enhanced-hourglass-configurable-root-families.phtml`

Practical outcome:

- built-in relationship semantics are preserved much more closely than the earlier from-scratch custom layout
- `ancestor_generations`, `descendant_generations`, `include_siblings`, `name_display`, `date_display`, `photo_display`, `show_person_actions`, and the validated text/card/border/connector style settings genuinely affect output in the module-side path
- `person_box_mode` and `show_xref` remain technical/internal settings rather than advertised public `0.2.0` release features
- configurable card background styling can be applied per category on the real module-side card classes:
  - male -> `ec-card-sex-male`
  - female -> `ec-card-sex-female`
  - unknown/other -> `ec-card-sex-unknown`
  - root override -> `ec-configurable-root`
- descendant depth is separate from ancestor depth on this path, with `descendant_generations=1` meaning direct children below the root
- `include_siblings` means root siblings gathered safely from the root person's parent-family relationships without duplicating the root card
- root descendants are grouped by root spouse family so children stay attached to the correct root family/couple when multiple spouse families exist
- module-side ancestor expansion is available on this path; automatic scroll-after-expansion follow-up work remains parked

Observed privacy behaviour during local testing:

- private or unavailable spouse records remain privacy-safe and can appear as webtrees-private labels such as `Private`

Implementation safety notes for `enhanced_hourglass`:

- custom style settings are normalized field-by-field and stored as plain strings
- custom colours are accepted only when they match a `#RGB` or `#RRGGBB` pattern
- the configuration UI can offer visual `input type="color"` helpers, but the saved value remains the validated hex string field
- the renderer does not output raw user CSS; it only emits a fixed set of CSS custom properties with validated values
- the default configurable layout inherits card/background/border/detail colours from the active webtrees theme where possible
- configurable person-card chart links are rebuilt module-side by reusing enabled `ModuleChartInterface::chartBoxMenu()` entries where available, instead of duplicating route knowledge for each chart
- the built-in magnifying-glass fact popup from `resources/views/chart-box.phtml` remains deferred in this pass
