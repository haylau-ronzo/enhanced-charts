# Upgrade Testing

Use this process before updating a deployed site.

## Scope

- Enhanced Charts was tested with webtrees `2.2.6`.
- It is intended for webtrees `2.2.x`.
- Future webtrees versions should be re-tested before use.

## Suggested update process

1. Back up the webtrees database.
2. Back up the `data/` folder.
3. Back up the media files.
4. Back up the `modules_v4/enhanced-charts/` folder.
5. Update a test copy of webtrees first.
6. Install or copy the Enhanced Charts module into the test copy's `modules_v4/` folder.
7. Run local syntax checks.
8. Open the test tree home page.
9. Test the Enhanced Charts block with:
   - `Enhanced Hourglass`
10. Test settings save and persistence:
   - root individual
   - ancestor/descendant generation settings
   - spouse toggle
   - sibling toggle
   - developer diagnostics on/off
11. Confirm `Enhanced Hourglass` rendering and ancestor expansion still work as expected.
12. Only after local checks pass, update the deployed site.

## Minimum local checks

- `php -l` on all module PHP/PHTML files
- confirm `modules_v4/enhanced-charts/` exists
- confirm the tree home page still loads
- confirm one Enhanced Charts block works
- if building a release archive, confirm it contains a top-level `enhanced-charts/` folder

## Manual browser checks

These checks are still manual and should be done in the browser:

- open the tree home page
- edit the Enhanced Charts block preferences
- save settings and reopen preferences
- confirm saved values persist
- confirm `Enhanced Hourglass` updates with ancestor/descendant generation changes
- confirm ancestor expansion still works
- confirm disabling the block or module leaves webtrees working
