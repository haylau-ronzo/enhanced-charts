# Supported Chart Options

Legend:

- `Yes`: supported in the current module version
- `No`: not applied by the selected renderer in the current module version
- `Partial`: supported with a documented limitation

| Chart type | Root individual | Ancestor generations | Descendant generations | Include spouses | Include siblings | Person-box mode | Name display | Date display | Photo display | Person actions | Show XREF | Text/card styling |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Enhanced Hourglass | Yes | Yes | Yes | Yes | Yes | Internal/historical | Yes | Yes | Yes | Yes | Internal/historical | Yes |

Public `0.2.0` release scope:

- `Enhanced Hourglass` is the only public chart mode in this release.
- Earlier Pedigree, Descendants, and built-in Hourglass wrapper paths are retained only as historical/internal reference points in these notes.

## Historical built-in wrapper mapping

| Chart type | Route pattern | Parameters used by the wrapper |
| --- | --- | --- |
| Pedigree | `/tree/{tree}/pedigree-{style}-{generations}/{xref}` | `root_xref -> xref`, `ancestor_generations -> generations`, fixed `style=right`, embedded block adds `ajax=1` |
| Descendants | `/tree/{tree}/descendants-{style}-{generations}/{xref}` | `root_xref -> xref`, `descendant_generations -> generations`, fixed `style=tree`, embedded block adds `ajax=1` |
| Hourglass | `/tree/{tree}/hourglass-{generations}-{spouses}/{xref}` | `root_xref -> xref`, `ancestor_generations -> generations`, `include_spouses -> spouses`, embedded block adds `ajax=1` |

## Enhanced Hourglass mapping

`Enhanced Hourglass` is rendered inside the module using a forked subset of the webtrees `2.2.6` Hourglass templates.

Applied public settings:

- `root_xref -> module-side root individual`
- `ancestor_generations -> module-side ancestor depth above the root`
- `descendant_generations -> module-side descendant depth below the root`
- `include_spouses -> spouse stacks beside the relevant individual`
- `include_siblings -> root siblings from root parent-family relationships`
- `name_display -> module-side name formatter`
- `date_display -> module-side date formatter`
- `photo_display -> module-side thumbnail display when highlighted media exists`
- `show_person_actions -> none / chart_menu / open_individual_only`
- `text_alignment -> validated card text alignment variable`
- `card_vertical_alignment -> validated card content alignment variable`
- `card_size -> validated card width variables`
- `font_size -> validated font-size variable`
- `male_card_background -> validated male-card background override variable`
- `female_card_background -> validated female-card background override variable`
- `unknown_card_background -> validated unknown/other-card background override variable`
- `root_card_background -> validated root-card background override variable`
- `border_colour -> validated card/root border variables`
- `border_thickness -> validated border-width variable`
- `connector_colour -> validated connector colour variable`
- `connector_thickness -> validated connector width variable`

Internal/historical notes:

- `person_box_mode` exists in technical implementation notes but is not a public `0.2.0` release UI feature.
- `show_xref` exists for technical/admin use and is not presented as a normal public card setting.

## Notes

- `Enhanced Hourglass` has higher update risk than the dormant built-in wrappers because it forks a small webtrees `2.2.6` Hourglass template subset.
- In `Enhanced Hourglass`, `descendant_generations=1` renders direct children, `2` renders grandchildren, and higher values extend further below the root.
- In `Enhanced Hourglass`, `include_siblings` means siblings of the selected root person gathered from the root person's parent-family relationships. Sibling spouses are deferred for future work.
- `photo_display=thumbnail` suppresses thumbnail markup when no highlighted image exists, so the configurable mode does not emit broken empty-image markup.
- The configurable style options never output raw user CSS. The module validates enum settings and hex colours, then emits only known CSS custom properties.
- Category-specific card background settings apply on real Enhanced Hourglass card classes: `wt-chart-box`, `ec-configurable-chart-box`, `ec-card-sex-male`, `ec-card-sex-female`, `ec-card-sex-unknown`, and `ec-configurable-root`.
- The configurable actions menu reuses `ModuleChartInterface::chartBoxMenu()` for enabled chart modules, instead of hard-coding most chart routes.
- Module-side ancestor expansion is part of the current `Enhanced Hourglass` path; automatic scroll-after-expansion follow-up work is parked.
