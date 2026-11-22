# Name encoding investigation

Investigated from version `0.3.1`; fix prepared for `0.3.2`. Inspected and tested against the local webtrees
`2.2.6` source. Supported series remains `2.2.x`; no core or stored data changes.

## Cause and data flow

`Individual::addName()` in webtrees escapes the display name with `e()`, adds
`span.NAME`/`span.SURN` markup, and converts nickname quotes to `q.wt-nickname`
elements. `getAllNames()[getPrimaryName()]['full']` and `fullName()` therefore
contain HTML. The `givn`, `surname` and `surn` fields are plain text. `surname`
preserves prefixes; `surn` is for indexing and may differ.

`PersonBoxFormatter` previously used `strip_tags()` on full names. This removed
the spans but retained `&#039;` and `&amp;`. Both module-side card templates then
called `e()` on that value, producing `&amp;#039;` and visible `&#039;`.
The original formatter fails the regression with `d'ABLON` for this reason.
Structured given/surname modes do not have this double-escaping issue.

The same incomplete HTML-to-text conversion appeared in photo alt attributes,
root-name headings, root spouse family labels, and resolved-name diagnostics.
Quoted-full-name formatting and nickname extraction also consumed formatted HTML.
Stripping `q` elements additionally lost their visible quotation marks.

## Fix and output boundaries

`NameText::fromHtml()` converts only known webtrees formatted-name HTML to text:
preserve webtrees nickname quotes, strip markup, then undo one layer of
`htmlspecialchars()` encoding with `htmlspecialchars_decode(..., ENT_QUOTES)`.
Stripping before decoding keeps encoded user tags as literal text. The result
is not safe HTML and must be escaped at output.

- Both custom card templates retain `e($card['name'])`.
- Photo attributes are escaped by webtrees' image/HTML attribute renderer.
- Family-label and diagnostic templates retain `e()`; diagnostic JSON remains
  encoded with `json_encode()` and escaped when inserted into HTML.
- Root-name headings are escaped after translation because webtrees'
  `modules/block-template` inserts its title as HTML.
- Structured name parts and raw nickname facts are never entity-decoded.
  Raw nickname text is escaped by the card template rather than stripped as HTML.
- Literal stored text such as `&#039;`, `&amp;`, `&lt;script&gt;` and `&copy;`
  survives unchanged. There is no recursive or general entity decoding.

The public chart is Enhanced Hourglass (coordinate layout). Its ancestor,
descendant, root and spouse cards share the formatter, including branches revealed
by expansion. The historical custom renderer shares it too. Historical built-in
pedigree/descendant/hourglass wrappers delegate card rendering to webtrees; their
cards are outside this faulty module formatter, while module headings use the
corrected heading boundary.

Action-menu spouse/child names already use webtrees' safe `fullName()` HTML
directly; they require no decoding. The menu JavaScript clones existing DOM and
does not interpolate personal names into script or JSON. There are no personal-name
tooltips in the custom chart; button titles contain translated action text. The
core fact popup is not implemented by this module.

## Verification

Run with a webtrees installation (PHP and its required extensions available):

```sh
php tests/name-encoding.php /path/to/webtrees
```

The database-free fixtures use the real webtrees name parser, escaping helper,
block-title template and HTML attribute helper. Tests cover all five name modes,
both module card templates, root headings, photo alt text, spouse and ancestor
labels, descendant expansion/collapse and ancestor expansion. Cases include
`d'ABLON`, `O'Brien`, `Smith & Jones`, `Anne "Annie" Taylor`, `José García`,
`Müller`, literal entities, script tags, an image event-handler payload, quoted
nicknames and missing-primary-name fallback. DOM assertions check visible text
and absence of injected script/event-handler nodes.

Result: 316 checks pass on webtrees `2.2.6` with PHP `8.3.30`. The original
formatter fails the apostrophe assertion. Blank given names retain webtrees'
standard unknown-name placeholder. Since slash characters delimit GEDCOM
surnames, a complete closing-script-tag payload is also tested directly at the
formatted-HTML conversion boundary and as a raw nickname.

The automated checks are parser, renderer and DOM tests. The site owner also
reported successful live browser testing on Ken's Kin in Safari and Chrome using
the temporary `0.3.1` test build with this fix. Individual menus and branch
expansion/collapse worked correctly, and the temporary test individual's original
name was restored. This browser validation was reported by the owner, not rerun
by the release preparation process.
Other webtrees `2.2.x` releases have not been executed in this investigation.
