# Context: WordPress Block Responsive Data Migration

## Project Overview

The 2.0.0 database update migrates legacy BBE block settings to native responsive styles (`style.@tablet`, `style.@mobile`, etc.) and replacement BBE attributes. The older `Migration/src/WpBlockResponsiveMigrator.php` is a separate draft converter used by `migrate-post.php`; it is not the database updater.

---

## Environment & File Location

-   **Language**: PHP 7.4
-   **Runtime**: Runs inside an active WordPress environment (uses WP core functions like `parse_blocks()`, `serialize_blocks()`).
-   **Production entry point**: `Modules/DatabaseUpdates/Module.php` registers the 2.0.0 migrations in `PostContentMigration`.
-   **Input**: HTML content with Gutenberg block comments and markup.
-   **Output**: Updated post content with migrated block attributes. Unchanged content is not reserialized; changed content is serialized by WordPress and may be reformatted.
-   **Markup scope**: Migrations change block attributes, not saved HTML tags/classes.
-   **Attribute Lifecycle**:
    -   `wpbbeResponsive`: After the feature migrations, `ResponsiveEmptyCleanup` removes groups with an explicitly empty breakpoint or a custom breakpoint without a resolvable width, even if they contain settings, and groups without a `settings` section, including groups with obsolete top-level values and on unsupported blocks. It preserves Columns groups without a `wpbbeStackOnBreakpoint` replacement and Post Template grid breakpoints that could not be migrated because of a custom width conflict, unless the breakpoint is explicitly empty or the custom width is unresolved. Otherwise, groups with a `settings` section retain the existing empty-settings cleanup rules; unmigrated settings and unrecognized keys are preserved.
        For a resolvable breakpoint, `settings.disablePositionSticky: true` remains in `wpbbeResponsive` alongside any other unmigrated settings.
    -   `wpbbeVisibility`: Replaced by `wpbbeResponsiveVisibility` (BBE per-device visibility, not native `metadata.blockVisibility`) and removed once migrated; see feature 7.
    -   `wpbbeOverlayMenu`: Replaced by `wpbbeOverlayMenuOnBreakpoint` on `core/navigation` and removed once migrated; see feature 8.
    -   `wpbbeLayout`: Populated at responsive viewports (`@tablet`, `@mobile`) when reverse orientation (`column-reverse`, `row-reverse`) is configured on flex containers (`core/group`, `core/buttons`).

---

## Migration Features (Current Scope)

1. **Text Alignment**:

    - Allowed Blocks: `core/paragraph`, `core/heading`, `core/post-title`, `core/post-excerpt`.
    - Source: `wpbbeResponsive.settings.alignment`
    - Target: `style.@<device>.typography.textAlign`

2. **Grid Layout**:

    - Allowed Block: `core/group` where `attrs.layout.type === 'grid'`.
    - Source: `wpbbeResponsive.settings.maxColumns` → Target: `style.@<device>.layout.columnCount` (cast numeric strings like `"2"` to int `2`, an explicitly empty or null value to `null`; a missing key is not written)
    - Source: `wpbbeResponsive.settings.minColumnWidth` → Target: `style.@<device>.layout.minimumColumnWidth`
    - `stack` sets `columnCount` to `1` when enabled and neither column setting is supplied.

3. **Flex Layout (Row & Stack)**:

    - Allowed Block: `core/group` where `attrs.layout.type === 'flex'`.
    - Source: `wpbbeResponsive.settings.orientation` → Target: `style.@<device>.layout.orientation`
        - Mapping: `'column'`, `'column-reverse'` → `'vertical'`
        - Mapping: `'row'`, `'row-reverse'` → `'horizontal'`
    - Reverse Orientation: When `wpbbeResponsive.settings.orientation` is `'column-reverse'` or `'row-reverse'`, additionally sets `wpbbeLayout.@<device>.orientation` to the corresponding reverse value (`'column-reverse'` or `'row-reverse'`).
    - Source: `wpbbeResponsive.settings.justification` → Target: `style.@<device>.layout.justifyContent`
        - Direct mapping: `'left'`, `'right'`, `'center'`, `'space-between'`, `'stretch'`
    - Source: `wpbbeResponsive.settings.verticalAlignment` → Target: `style.@<device>.layout.verticalAlignment`
        - Direct mapping: `'top'`, `'center'`, `'bottom'`, `'stretch'`, `'space-between'`
    - Group layout (`attrs.layout.type` `'default'` / `'constrained'`), database update `ResponsiveGroupJustification`, only when `wpbbeResponsive.settings.justification` is saved:
        - `constrained`: `wpbbeResponsive.settings.justification` → `style.@<device>.layout.justifyContent` (`'left'`, `'right'`; anything else → `'center'`). Without a saved justification nothing is set; `wpbbeResponsive` is just cleaned up.
        - `default`: no native equivalent; `justification` is dropped.

4. **Buttons Layout**:

    - Allowed Block: `core/buttons`.
    - Source: `wpbbeResponsive.settings.orientation` → Target: `style.@<device>.layout.orientation`
        - Mapping: `'column'`, `'column-reverse'` → `'vertical'`
        - Mapping: `'row'`, `'row-reverse'` → `'horizontal'`
    - Reverse Orientation: When `wpbbeResponsive.settings.orientation` is `'column-reverse'` or `'row-reverse'`, additionally sets `wpbbeLayout.@<device>.orientation` to the corresponding reverse value (`'column-reverse'` or `'row-reverse'`).
    - Source: `wpbbeResponsive.settings.justification` → Target: `style.@<device>.layout.justifyContent`
        - Direct mapping: `'left'`, `'right'`, `'center'`, `'space-between'`, `'stretch'`

5. **Post Template (Grid view)**:

    - Allowed Block: `core/post-template` where `attrs.layout.type === 'grid'`.
    - Source: `wpbbeResponsive` with active breakpoint → Target: `style.@<device>.layout.columnCount: 1`
    - Source: `wpbbeResponsive.settings.gap` → Target: `style.@<device>.spacing.blockGap`

6. **Dimensions & Spacing**:

    - Allowed Blocks: `core/group` (all layout types: default, constrained, flex, grid), `core/cover`.
    - Source: `wpbbeResponsive.settings.spacing.margin` → Target: `style.@<device>.spacing.margin`
    - Source: `wpbbeResponsive.settings.spacing.padding` → Target: `style.@<device>.spacing.padding`
    - Source: `wpbbeResponsive.settings.spacing.blockGap` → Target: `style.@<device>.spacing.blockGap`
    - Source: `wpbbeResponsive.settings.dimensions.minHeight` → Target: `style.@<device>.dimensions.minHeight`
    - Source: `wpbbeResponsive.settings.dimensions.aspectRatio` (`core/cover` only) → Target: `style.@<device>.dimensions.aspectRatio`

7. **Block Visibility**:

    - Implemented only by the database update `Modules/DatabaseUpdates/Migrations/V2_0_0/ResponsiveVisibility.php`; the visibility code of this draft converter (native target) is obsolete and stays disabled.
    - Allowed Blocks: All blocks (including `core/template-part`, which the legacy front-end rendering also covered).
    - Source: `wpbbeVisibility` (`visibility`, `breakpoint`, `breakpointCustomValue`)
    - Target: `wpbbeResponsiveVisibility`, holding only hidden devices: Desktop as `visibility: 'hidden'`, Tablet/Mobile as `@tablet.visibility: 'hidden'` / `@mobile.visibility: 'hidden'`. A device that is not set is visible (nothing is inherited from Desktop).
    - Mapping rules (hidden devices):
        - `visibility: 'hidden'` with NO breakpoint (or empty): desktop, tablet, mobile (`{ visibility: 'hidden', '@tablet': { visibility: 'hidden' }, '@mobile': { visibility: 'hidden' } }`).
        - `visibility: 'visible', breakpoint: 'tablet'` (or legacy without visibility): tablet, mobile (`{ '@tablet': { visibility: 'hidden' }, '@mobile': { visibility: 'hidden' } }`).
        - `visibility: 'visible', breakpoint: 'mobile'`: mobile (`{ '@mobile': { visibility: 'hidden' } }`).
        - `visibility: 'hidden', breakpoint: 'tablet'`: desktop (`{ visibility: 'hidden' }`).
        - `visibility: 'hidden', breakpoint: 'mobile'`: desktop, tablet (`{ visibility: 'hidden', '@tablet': { visibility: 'hidden' } }`).
        - `breakpoint === 'custom'` or a user-defined breakpoint: resolve the width to a device via closer lower breakpoint logic, apply the device rule, and record the width in `wpbbeCustomBreakpoint[resolvedDevice]`.
        - Legacy normalization: missing or empty `visibility` normalizes to `'visible'`.
        - Default `visibility: 'visible'` without breakpoint: nothing to move, `wpbbeVisibility` is just removed.
    - Attribute lifecycle: `wpbbeVisibility` is removed once migrated. Sibling attributes (such as `metadata.name`) are preserved.
    - Left untouched (nothing removed): unknown breakpoint or `visibility` value, a different width already in `wpbbeCustomBreakpoint` for the resolved device, or a block that already has `wpbbeResponsiveVisibility` (saved by the new editor control).

8. **Navigation Overlay Menu On Breakpoint**:

    - Implemented only by the database update `Modules/DatabaseUpdates/Migrations/V2_0_0/NavigationOverlayMenuOnBreakpoint.php` (module `NavigationResponsive` → `NavigationOverlayMenuOnBreakpoint`).
    - Allowed Block: `core/navigation`.
    - Source: `wpbbeOverlayMenu` (`breakpoint`, `breakpointCustomValue`)
    - Target: `wpbbeOverlayMenuOnBreakpoint.breakpoint` (`'mobile'` or `'tablet'`)
    - Mapping rules:
        - `breakpoint: 'mobile'` / `'tablet'`: same value.
        - No `breakpoint` (key missing or `null`): nothing to move, `wpbbeOverlayMenuOnBreakpoint` is not set; `wpbbeOverlayMenu` is dropped afterwards by the cleanup `NavigationOverlayMenuCleanup` (both modules fall back to Mobile).
        - `breakpoint === 'custom'` or a user-defined breakpoint: resolve the width to a device via closer lower breakpoint logic and record the width in `wpbbeCustomBreakpoint[resolvedDevice]`.
        - Unparsable breakpoint (empty `''`, unknown user-defined breakpoint, `'custom'` with an empty width): `'mobile'` (the new module's default).
        - `overlayMenu` is not changed; the setting is moved whatever its value (it only takes effect when `overlayMenu` is responsive).
    - Attribute lifecycle: `wpbbeOverlayMenu` is always removed: by this migration, or by the cleanup when it holds no breakpoint.
    - Existing data is never overwritten: if the block already has `wpbbeOverlayMenuOnBreakpoint`, it is kept and nothing is moved; if `wpbbeCustomBreakpoint` already has a width for the resolved device, that width is kept (only `wpbbeOverlayMenuOnBreakpoint.breakpoint` is set).

9. **Flex Item Prevent Shrinking**:

    - The [2.0.0 database update](../Modules/DatabaseUpdates/Migrations/V2_0_0/FlexItemPreventShrinking.php) converts the legacy `wpbbeFlexItemPreventShrinking` boolean. Existing responsive objects are left untouched.
    - Desktop, Tablet, and Mobile are evaluated independently; a missing viewport mode inherits Desktop. Fit keeps PS in the responsive setting, and Grow ignores it. Old Fixed without PS is now Max and keeps the stored `fixed` value; old Fixed with PS becomes native Fixed (`fixedNoShrink`).
    - Existing size values, custom breakpoints, and unrelated styles are preserved. The saved flag is honored even on sites where the module is disabled. Native Fixed does not inherit the old PS `max-width: 100%` cap.

10. **Columns Stack On Breakpoint**:
    - [ColumnsStackOnBreakpoint](../Modules/DatabaseUpdates/Migrations/V2_0_0/ColumnsStackOnBreakpoint.php) moves the legacy `core/columns` breakpoint and `settings.reverseOrder` to `wpbbeStackOnBreakpoint`.
    - Custom widths are recorded in `wpbbeCustomBreakpoint`; unknown breakpoints or conflicting widths are left untouched. If the replacement attribute already exists, the feature migration leaves the legacy group untouched, though `ResponsiveEmptyCleanup` can subsequently remove it when it has no `settings` section.
    - Remaining nonempty settings stay in `wpbbeResponsive`. An empty or missing breakpoint (or an empty custom width) maps to an empty target breakpoint, meaning never stack.

## Module Enablement Migration

The database update [ModuleSettings](../Modules/DatabaseUpdates/Migrations/V2_0_0/ModuleSettings.php) runs after the 2.0.0 post-content migration and transfers enabled/disabled states:

| Legacy module                 | Replacement                             |
| ----------------------------- | --------------------------------------- |
| `columns-responsive`          | `columns-stack-on-breakpoint`           |
| `navigation-responsive`       | `navigation-overlay-menu-on-breakpoint` |
| `block-responsive-visibility` | `block-visibility`                      |
| `row-responsive`              | `group-reverse-orientation`             |
| `buttons-responsive`          | `buttons-reverse-orientation`           |

-   A missing legacy option means enabled, matching the legacy modules' defaults. The migrated state replaces any existing replacement-module setting.
-   Once all replacement settings have been written, the legacy enablement options are removed. A saved snapshot makes interrupted updates retryable; on completion only a marker remains, so subsequent runs do not overwrite later settings changes.
-   `fix-flex-responsive-layout` is independent and is not changed by this migration; its default is enabled.
-   **Remove the legacy modules before running the migration.** Their removed options would otherwise make them enabled by default again.
-   Sites already marked as database version 2.0.0 will not automatically run this newly added 2.0.0 migration.

---

## Overwrite Policy

-   **Granular Override**: If a target property already exists (e.g. `style.@tablet.typography.textAlign`), overwrite that specific property, but leave all sibling and parent properties completely untouched (e.g. `style.@tablet.typography.color`, `style.@tablet.color`, etc. must stay untouched).

---

## Database Update Validation Rules

The responsive feature migrations require an array-valued `wpbbeResponsive`, a resolvable nonempty breakpoint (`mobile`, `tablet`, `custom`, or a configured user-defined key), and an array-valued `settings` section when present. A custom breakpoint also needs a nonempty width. When the resolved custom width conflicts with the block's existing width for that device, the feature migration leaves the data untouched.

Cleanup and other feature migrations have different rules: for example, empty responsive groups can be removed, and Columns, Visibility, Navigation, and Prevent Shrinking have their own eligibility and fallback behavior described above.

---

## Custom Breakpoint Mapping & Attribute (`wpbbeCustomBreakpoint`)

-   When `breakpoint === 'custom'` or a configured user-defined breakpoint is used:
    -   Create/populate the attribute `wpbbeCustomBreakpoint` with properties `mobile` and/or `tablet`.
    -   Store the custom breakpoint value in the chosen target property.
-   **Breakpoint resolution logic**:
    -   Compare against active configured viewport widths, falling back to `mobile = 480px` and `tablet = 782px` where a width is not configured. BBE's default active settings are `480px` and `960px`.
    -   Unit normalization: Convert `rem` and `em` to `px` (`1rem = 16px`, `1em = 16px`).
    -   Target selection:
        -   Use the closest configured viewport width at or below the custom value, if one exists.
        -   Otherwise, use the closest configured viewport width.
        -   _Examples with BBE's default active settings_:
            -   `750px` → `mobile` (closest lower)
            -   `850px` → `mobile` (closest lower)
            -   `300px` → `mobile` (no lower exists; closest is mobile)

---

## Cascading Downward Rule

-   In the original custom plugin implementation, responsive rules applied to **all screen widths `< breakpoint`**.
-   Therefore, when migrating for `tablet` (or a custom breakpoint resolved to `tablet`), the migrated settings must be added to **both `@tablet` and `@mobile`**.
-   If migrating for `mobile`, settings apply only to `@mobile`.

---

## Architecture Pattern

-   `PostContentMigration` scans all post types except attachments and revisions in ID-ordered batches. Each registered `BlockMigration` traverses the parsed block tree in order and returns updated blocks.
-   Changed content is serialized with `serialize_blocks()` and written only if it still matches the content read; concurrent edits are reread and retried. Unchanged content is left untouched.
-   `ModuleSettings` runs after content migration. The updater can run in the background or via `wp bbe db-update status` and `wp bbe db-update run [--retry]`; `WPBBE_DB_UPDATES_MANUAL` disables background runs, notices, and network scans.

---

## Draft Converter Class

-   **Target File**: `Migration/src/WpBlockResponsiveMigrator.php`
-   **Class Name**: `WpBlockResponsiveMigrator`

## Granular Override & Native Value Formatting

-   **Granular Override**: If an existing property exists (e.g., `style.@tablet.typography.textAlign`), overwrite that specific property while keeping all other sibling properties intact (e.g., `style.@tablet.typography.color`, `style.@tablet.color`).
-   **Native WP Grid Syntax**:
    -   `maxColumns`: numeric strings (e.g. `"2"`) cast to integer `2`; empty string `""` converted to `null` (`layout.columnCount: null`).
    -   `minColumnWidth`: mapped to `layout.minimumColumnWidth`.

## CLI Post Migration (`migrate-post.php`)

-   **File**: `Migration/migrate-post.php`
-   **Purpose**: Duplicate a WordPress post by ID, migrate its content to native block settings, copy taxonomies/post meta (excluding `_edit_lock` and `_edit_last`), and save the new post with `<original title>:::migrated`.
-   This uses the draft converter, not the production 2.0.0 database migration.
-   **Execution via `wp-env`**:
    -   `npm run migrate-post -- <post_id>`
    -   `npx wp-env run cli wp eval-file /var/www/html/wp-content/plugins/better-block-editor/Migration/migrate-post.php <post_id>`

## Finding Leftovers

-   Run `wp eval-file Migration/find-leftovers.php --user=<admin>` after the database update. Pass `post,page` to restrict post types or `--url=<site url>` to select one multisite site.
-   The read-only scan reports remaining `wpbbeResponsive`, `wpbbeVisibility`, and `wpbbeOverlayMenu` attributes, plus legacy boolean `wpbbeFlexItemPreventShrinking` values. It includes edit links and block comments, but does not explain why a migration was skipped.
-   The scanner skips attributes on `wpbbe/simple-scroller`, `wpbbe/simple-scroller-content`, and `wpbbe/ticker`; it still scans their inner blocks. With no `--url` it scans all non-deleted sites in the network.
