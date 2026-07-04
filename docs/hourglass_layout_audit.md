# Hourglass Layout Audit

This audit records how the built-in webtrees `2.2.6` Hourglass chart works and what the public `Enhanced Charts 0.2.0` release reuses versus forks into module-side code.

## Files inspected

- `app/Module/HourglassChartModule.php`
- `resources/views/modules/hourglass-chart/page.phtml`
- `resources/views/modules/hourglass-chart/chart.phtml`
- `resources/views/modules/hourglass-chart/children.phtml`
- `resources/views/modules/hourglass-chart/parents.phtml`
- `resources/views/chart-box.phtml`
- `public/css/administration.min.css`

## Built-in route and rendering flow

Built-in Hourglass is handled by `Fisharebest\Webtrees\Module\HourglassChartModule`.

Route:

- `/tree/{tree}/hourglass-{generations}-{spouses}/{xref}`

Main flow:

1. `handle()` validates `tree`, `xref`, `generations`, `spouses`, and `ajax`.
2. Non-AJAX requests render `resources/views/modules/hourglass-chart/page.phtml`.
3. That page emits a spinner container with `data-wt-ajax-url`.
4. AJAX requests render `resources/views/modules/hourglass-chart/chart.phtml`.
5. `chart.phtml` composes `children.phtml`, the root/spouse center column, and `parents.phtml`.

Built-in expansion endpoints also exist:

- `getAncestorsAction()`
- `getDescendantsAction()`

The public module-side `Enhanced Hourglass` path does not reuse those built-in expansion endpoints.

## Built-in structure and traversal

The built-in Hourglass layout is template-driven rather than SVG-driven.

Important structural rules:

- descendants are built from `spouseFamilies()->children()`
- ancestors follow `childFamilies()->first()`
- the center column shows the root once
- spouse cards stack with the relevant individual rather than being laid out as descendants
- connectors come from the built-in `wt-chart-hourglass` and `wt-chart-horizontal-*` classes

Important limitation:

- the built-in Hourglass chart uses one shared `generations` count for both ancestors and descendants

## Does Enhanced Charts still delegate Enhanced Hourglass directly to the built-in route?

No.

The unreleased direct-wrapper experiment was removed. The public `Enhanced Hourglass` chart is now the module-side renderer keyed as `enhanced_hourglass`.

The older built-in `Hourglass chart` wrapper remains historical/internal and is not part of the public `0.2.0` release scope.

## Can we pass extra options into the built-in renderer?

Not meaningfully.

Supported built-in parameters remain:

- `xref`
- `tree`
- `generations`
- `spouses`
- `ajax`

There is no built-in parameter for:

- separate descendant generations
- person-box mode
- name display
- date display
- photo display

## Can we override only the person-box rendering?

Not by adapter alone.

The built-in Hourglass templates call `view('chart-box', ...)` directly. There is no module hook that swaps only the person-box partial.

## What was copied/forked for Enhanced Hourglass?

The module now includes a small forked subset for `enhanced_hourglass`.

Fork baseline from webtrees `2.2.6`:

- `resources/views/modules/hourglass-chart/chart.phtml`
- `resources/views/modules/hourglass-chart/children.phtml`
- `resources/views/modules/hourglass-chart/parents.phtml`

Module-side replacements:

- `resources/views/enhanced-hourglass-configurable.phtml`
- `resources/views/enhanced-hourglass-configurable-children.phtml`
- `resources/views/enhanced-hourglass-configurable-parents.phtml`
- `resources/views/enhanced-hourglass-configurable-person-box.phtml`
- `src/Renderer/WebtreesHourglassLayoutRenderer.php`

What stayed reused instead of copied:

- webtrees `Individual` and `Family` APIs
- webtrees core connector classes
- webtrees core `wt-chart-hourglass` structural CSS

## Why this subset was enough

This fork preserves:

- root/ancestor/descendant structure
- spouse placement semantics
- parent-child placement semantics
- connector markup and core class names
- horizontal browser scrolling

The module only replaces person-box output and adds light box styling hooks.

## Current Enhanced Hourglass limitations

`enhanced_hourglass` still has these current limits:

- no built-in AJAX branch expansion reuse in this pass
- module-side ancestor expansion is used instead of the built-in AJAX expansion path
- sibling spouses are deferred for future work
- ancestors still follow `childFamilies()->first()` to stay close to the built-in structural baseline

Privacy note:

- public/private behaviour still depends on normal webtrees record APIs
- private individuals can therefore appear as webtrees-private labels such as `Private`

## Update risks

`enhanced_hourglass` has higher update risk than the built-in wrappers because the module now tracks a forked subset of webtrees `2.2.6` Hourglass templates.

After any future webtrees update, re-test at least:

- root/spouse/child placement
- ancestor connector layout
- built-in CSS class compatibility
- person-box rendering
- privacy-safe private person output

For future webtrees versions, deliberate re-testing is required before relying on the configurable mode.
