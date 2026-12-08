# Fix Flex Responsive Layout (Native WP Workaround) & Reverse Orientation

# IMPORATANT: before removing this module ensure that core handles properly issues with `flex-basis: auto !important` changing across breakpoints when the axis changes

## 1. Overview & Architecture Purpose

This directory (`Modules/FixFlexResponsiveLayout/`) contains the **core (non-disableable) compatibility module** designed as a temporary workaround for WordPress core bugs in Row / Stack / Buttons (`core/group` and `core/buttons` with `layout.type === 'flex'`) responsive CSS generation.

### Why this module exists:

1. **WordPress Core Defect**: When configuring responsive states (`@tablet`, `@mobile`) on Row / Stack (`core/group`) or Buttons (`core/buttons`) blocks, WordPress controls store settings properly in `style[@breakpoint].layout`, but Gutenberg fails to generate accurate responsive CSS for breakpoints (especially direction switching, wrap resets, and axis-aligned justification/vertical alignment). Specifically:
    - If a Buttons or Group block is displayed as a vertical stack on desktop (`orientation: vertical`), WordPress core emits `flex-direction: column` and `flex-wrap: nowrap`.
    - When switched back to horizontal row at a responsive breakpoint (`@tablet` or `@mobile`), WordPress core assumes `row` and `wrap` are default values and omits `flex-direction: row` or `flex-wrap: wrap` inside the media query, leaving the desktop vertical column rules active.
    - Physical alignment controls flip meaning between horizontal and vertical orientations without core adjusting the CSS properties (`justify-content` vs `align-items`).
2. **Planned Deprecation**: Once WordPress fixes this behavior in core, `Modules/FixFlexResponsiveLayout/` and `src/editor/blocks/__all__/fix-flex-responsive-layout/` can be removed completely without breaking user content or the reverse orientation feature.
3. **Separation of Concerns**:
    - **`FixFlexResponsiveLayout` (Core Module, cannot be disabled)**: Fixes native responsive Row/Stack/Buttons behavior (CSS generation for native `style['@tablet'/'@mobile'].layout` properties + child `flex-basis` reset on container axis change).
    - **`GroupReverseOrientation` (Optional Module)**: Provides the reverse orientation UI (`row-reverse`, `column-reverse`, etc.) for Row/Stack blocks and stores plugin-level orientations in `wpbbeLayout`.
    - **`Core/FlexLayoutUtils.php` & `src/utils/flex-layout.js`**: Shared, standalone calculation and mapping logic for all flex containers (`core/group`, `core/buttons`). Kept outside the temporary module so that when `FixFlexResponsiveLayout` is deprecated, `GroupReverseOrientation` continues to work cleanly.

---

## 2. Key Files & Components

### PHP Side:

1. **`Modules/FixFlexResponsiveLayout/Module.php`**:
    - Registered as `const IS_CORE_MODULE = true` (not manageable/toggleable in admin).
    - `MODULE_IDENTIFIER`: `'core-group-responsive-layout'`.
    - `ASSETS_BUILD_PATH`: `'editor/blocks/__all__/fix-flex-responsive-layout/'`.
    - Hooks:
        - `render_block_data` (priority 20, 3 args): Captures immediate flex parent layout into transient block metadata `__wpbbeParentFlexLayout` (never persisted in post content) to handle child-axis resets for supported flex containers (`core/group`, `core/buttons`).
        - `render_block` (priority 30, 2 args): Generates container layout CSS and applies child `flex-basis: auto !important` when the parent changes axis across breakpoints.
2. **`Modules/GroupReverseOrientation/Module.php`**:
    - Manageable module (can be toggled in plugin settings).
    - Delegates frontend rendering to `FlexLayoutUtils::render( $content, $block, true )`.
3. **`Core/FlexLayoutUtils.php`**:
    - Shared layout resolution engine supporting `core/group` and `core/buttons`.
    - Restores stripped custom breakpoint styles from `__wpbbeStyleBackup`.
    - Resolves responsive layouts with inheritance (mobile never inherits tablet; each inherits desktop).
    - Emits CSS declarations with `!important` to reliably override WordPress core styles.

### JS / Editor Side:

1. **`src/editor/blocks/__all__/fix-flex-responsive-layout/editor.js`**:
    - Registered on `editor.BlockListBlock` (`wpbbe/group/native-responsive-layout`).
    - Renders `LayoutCss` (for flex group and buttons containers) and `ChildCss` (for children of flex containers).
    - Restores `__wpbbeStyleBackup` locally so the CSS generator sees the true responsive settings even if earlier filters stripped them.
2. **`src/editor/blocks/group/reverse-orientation/editor.js`**:
    - Replaces the 2-direction native orientation control with a 4-direction control (`row`, `column`, `row-reverse`, `column-reverse`).
    - Sets `supports.layout.allowOrientation = false` to disable core's orientation ToolsPanelItem, avoiding reset collisions.
    - Synchronizes `wpbbeLayout` changes to native `layout.orientation` (or `style[@breakpoint].layout.orientation`) for core fallback.
3. **`src/hooks/use-flex-layout-css.js`**:
    - Hook to generate CSS for the editor canvas via `useAddCssToEditor`. Block-agnostic.
4. **`src/utils/flex-layout.js`**:
    - Pure JS counterpart of `FlexLayoutUtils.php`. Block-agnostic.

---

## 3. Important Implementation Details & Edge Cases

### A. Custom Breakpoints & Attribute Stripping (`__wpbbeStyleBackup`)

#### The Problem Being Solved

When responsive styles (`style['@tablet']`, `style['@mobile']`) are applied to blocks in WordPress Gutenberg (such as flex orientation, alignment, or spacing), WordPress natively attaches CSS rules using the theme's global, hardcoded viewport breakpoints (typically 782px for tablet and 480px for mobile).

When the `CustomBreakpoint` module (`wpbbeCustomBreakpoint`) is used on a block (e.g. configuring a custom tablet width of `1024px`), a direct collision occurs:

1. If WordPress core sees `style['@tablet']`, its internal style engine outputs default media queries (`@media (max-width: 782px)`).
2. Those default queries clash with, duplicate, or override the block's custom media queries (`@media (480px < width <= 1024px)`).

To prevent this collision, the `CustomBreakpoint` module temporarily **strips** responsive styles from the block's `style` attribute before WordPress core processes them, storing them under `__wpbbeStyleBackup`. Later, custom style engines re-apply those styles targeting the block's actual custom breakpoint media queries.

However, this temporary relocation creates a challenge for the flex layout modules (`FixFlexResponsiveLayout` and `GroupReverseOrientation`), which also need to inspect responsive layout settings to generate accurate flex CSS (such as orientation switching, wrap isolation, and parent-child axis resets). Both the frontend and backend architectures must coordinate precisely around this lifecycle.

---

#### 1. Frontend / Block Editor Workflow (`editor.BlockListBlock` Higher-Order Component Pipeline)

In the block editor, Higher-Order Components (HOCs) wrapping `editor.BlockListBlock` run in reverse order of their filter registration priority (outermost component runs first during React rendering):

-   **Priority 20 (`stripNativeViewportStyle`)**: Outermost component wrapper.
-   **Priority 10 (`fix-flex-responsive-layout` & `reverse-orientation`)**: Intermediary layout CSS generators.
-   **Priority 5 (`restoreRealAttributes`)**: Innermost wrapper right before `BlockEdit`.

```mermaid
flowchart TD
    subgraph Outermost["1. Outermost Wrapper (Priority 20: stripNativeViewportStyle)"]
        A1["Inspects props.attributes.style & wpbbeCustomBreakpoint"]
        A2["Strips style['@tablet'] & style['@mobile'] from props.attributes.style"]
        A3["Attaches stripped styles to props.__wpbbeStyleBackup"]
        A4["Passes stripped attributes down so Gutenberg core won't emit default-width media queries"]
        A1 --> A2 --> A3 --> A4
    end

    subgraph Intermediary["2. Intermediary Layout Modules (Priority 10: Layout & Reverse HOCs)"]
        B1["LayoutCss & ChildCss (fix-flex-responsive-layout)<br/>EditorInlineCss (reverse-orientation)"]
        B2["Inspect props.__wpbbeStyleBackup via restoreFlexStyleAttributes()"]
        B3["Recover true @tablet / @mobile responsive layout values"]
        B4["Generate scoped editor CSS (useFlexLayoutCss / useAddCssToEditor)<br/>using custom breakpoint media queries & !important specificity"]
        B5["CRITICAL: Does NOT mutate props.attributes (preserves stripped state for core)"]
        B1 --> B2 --> B3 --> B4 --> B5
    end

    subgraph Innermost["3. Innermost Wrapper & Block Controls (Priority 5: restoreRealAttributes)"]
        C1["Reads props.__wpbbeStyleBackup"]
        C2["Merges restored responsive styles back into props.attributes.style"]
        C3["Removes __wpbbeStyleBackup from props"]
        C4["BlockEdit & Inspector Controls (ToolsPanel, CustomBreakpointPanel)<br/>Receive full, real attributes so users can edit values"]
        C1 --> C2 --> C3 --> C4
    end

    A4 --> B1
    B5 --> C1
```

##### Why We Interact With `__wpbbeStyleBackup` on the Frontend:

1. **At Priority 20 (`stripNativeViewportStyle`)**:
    - **When**: Executes first as the outer HOC during editor render.
    - **Why**: Hides `@tablet` and `@mobile` from Gutenberg's native styling hooks inside `BlockListBlock`. If not stripped, core generates CSS for 782px/480px that conflicts with the user's custom breakpoint widths.
2. **At Priority 10 (`LayoutCss`, `ChildCss`, `EditorInlineCss`)**:
    - **When**: Executes in the middle of the HOC chain during editor render.
    - **Why**: Because priority 20 already stripped `style['@tablet']` and `style['@mobile']`, inspecting `props.attributes.style` alone would yield empty responsive settings. The layout modules inspect `props.__wpbbeStyleBackup` via `restoreFlexStyleAttributes()` to reconstruct the full attributes for local CSS generation (`useFlexLayoutCss`).
    - **Safety Rule**: They must never mutate `props.attributes` in-place, ensuring the stripped state remains intact for core components further down the chain.
3. **At Priority 5 (`restoreRealAttributes`)**:
    - **When**: Executes as the innermost HOC right before `BlockEdit`.
    - **Why**: Restores the stashed responsive styles into `props.attributes.style` so that inspector controls (ToolsPanels, orientation controls, breakpoint switchers) receive the real values and can display and mutate them accurately.

---

#### 2. Backend / Server-Side Rendering Workflow (PHP WordPress Filters Pipeline)

On the server, block rendering proceeds through two distinct WordPress filter stages: `render_block_data` (pre-render attribute preparation) and `render_block` (post-render HTML and CSS output).

```mermaid
flowchart TD
    subgraph Phase1["1. Attribute Preparation Phase (render_block_data Filter)"]
        P1["WordPress parses block into $parsed_block"]

        P2["CustomBreakpoint::strip_native_viewport_style (priority 10)"]
        P2_1["Checks if block has custom breakpoints in attrs['wpbbeCustomBreakpoint']"]
        P2_2["Unsets style['@tablet'] & style['@mobile'] from $parsed_block['attrs']['style']"]
        P2_3["Stores stripped styles in $parsed_block['attrs']['__wpbbeStyleBackup']"]
        P2_4["Prevents core wp_render_block_states_support() from outputting default media queries"]

        P3["FixFlexResponsiveLayout::capture_parent_layout (priority 20)"]
        P3_1["Receives $parent_block (\WP_Block) via 3-argument render_block_data hook"]
        P3_2["Calls FlexLayoutUtils::restore_attributes($parent_block->attrs)"]
        P3_3["Merges parent's __wpbbeStyleBackup into style to read full parent layout"]
        P3_4["Attaches parent layout to child: $block['__wpbbeParentFlexLayout'] (transient, not in DB)"]

        P1 --> P2 --> P2_1 --> P2_2 --> P2_3 --> P2_4 --> P3 --> P3_1 --> P3_2 --> P3_3 --> P3_4
    end

    subgraph Phase2["2. Core Block Render"]
        CR["WP_Block::render() executes"]
        CR1["Core outputs HTML without seeing stripped responsive styles"]
        P3_4 --> CR --> CR1
    end

    subgraph Phase3["3. Output & CSS Generation Phase (render_block Filter)"]
        R1["CustomBreakpoint::render_replaced_viewport_styles (priority 20)"]
        R1_1["Reads $block['attrs']['__wpbbeStyleBackup']"]
        R1_2["Outputs CSS targeting block's custom media queries"]

        R2["GroupReverseOrientation::render (priority 20)"]
        R2_1["Calls FlexLayoutUtils::render($content, $block, true)"]
        R2_2["Calls FlexLayoutUtils::restore_attributes() to recover __wpbbeStyleBackup"]
        R2_3["Generates reverse flex direction & alignment CSS rules"]

        R3["FixFlexResponsiveLayout::render (priority 30)"]
        R3_1["Calls FlexLayoutUtils::render($content, $block, false) for container CSS (core/group, core/buttons)"]
        R3_2["Inspects $block['__wpbbeParentFlexLayout'] from Phase 1"]
        R3_3["Calls FlexLayoutUtils::restore_attributes($block['attrs']) for child custom queries"]
        R3_4["Emits child flex-basis: auto !important if parent switches axis across viewports,<br/>using child_reset_query() to exclude child's explicit custom sizing"]

        CR1 --> R1 --> R1_1 --> R1_2 --> R2 --> R2_1 --> R2_2 --> R2_3 --> R3 --> R3_1 --> R3_2 --> R3_3 --> R3_4
    end
```

##### Why We Interact With `__wpbbeStyleBackup` on the Backend:

1. **`render_block_data` at Priority 10 (`CustomBreakpoint::strip_native_viewport_style`)**:
    - **When**: Executes during initial block attribute parsing before markup generation.
    - **Why**: WordPress 7.1+ core states engine (`wp_render_block_states_support()`) automatically evaluates `$block['attrs']['style']`. Stripping `@tablet` and `@mobile` into `__wpbbeStyleBackup` stops WordPress from emitting conflicting CSS targeting global theme viewport widths.
2. **`render_block_data` at Priority 20 (`FixFlexResponsiveLayout::capture_parent_layout`)**:
    - **When**: Executes immediately after priority 10 on inner child blocks.
    - **Why**: To reset child `flex-basis` on axis transitions, child blocks must know their parent's responsive flex direction. However, because priority 10 already stripped the parent's responsive styles, `capture_parent_layout` must call `FlexLayoutUtils::restore_attributes()` to restore the parent's `__wpbbeStyleBackup` before caching the parent's layout in `$block['__wpbbeParentFlexLayout']`.
3. **`render_block` at Priority 20 (`CustomBreakpoint` & `GroupReverseOrientation`)**:
    - **When**: Executes after the block's HTML markup is generated.
    - **Why**: `CustomBreakpoint` renders the relocated styles at custom media queries. `GroupReverseOrientation` calls `FlexLayoutUtils::restore_attributes()` so the reverse layout resolver sees the complete responsive configuration when emitting reverse flex CSS rules.
4. **`render_block` at Priority 30 (`FixFlexResponsiveLayout::render`)**:
    - **When**: Executes last in the rendering chain.
    - **Why**: Container layout correction calls `FlexLayoutUtils::render()`, which restores attributes to generate container flexbox rules for both `core/group` and `core/buttons`. For child blocks, it restores the child block's own `__wpbbeStyleBackup` to compute the child's exact custom breakpoint ranges, ensuring `child_reset_query()` does not override intentional child sizing.

### B. Specificity & CSS Cascade Order

-   WordPress StyleEngine stores rules by selector key and maintains insertion order. Media queries can sometimes end up ahead of desktop rules in the compiled stylesheet.
-   To prevent desktop rules from overriding responsive overrides, selector specificity is stratified:
    -   **Native responsive rules**: 3 classes (`.class.class.class`) / 1 ID in editor.
    -   **Plugin desktop reverse/override**: 4 classes (`.class.class.class.class`) / 2 IDs in editor.
    -   **Plugin responsive reverse/override**: 5 classes (`.class.class.class.class.class`) / 3 IDs in editor (`#block-id#block-id#block-id`).
-   This guarantees responsive overrides always win over desktop fallbacks regardless of rule ordering.

### C. Physical vs. Logical Direction Mapping

-   When reversing direction (`row-reverse` or `column-reverse`), the UI alignment controls still represent physical positions (left, right, top, bottom):
    -   In `row`: left = `flex-start`, right = `flex-end`.
    -   In `row-reverse`: left = `flex-end`, right = `flex-start`.
    -   In `column`: top = `flex-start`, bottom = `flex-end`.
    -   In `column-reverse`: top = `flex-end`, bottom = `flex-start`.
-   Cross-axis alignment (`align-items`) stays unchanged in reverse directions.

### D. ToolsPanel Conflict & Reset Collision

-   Gutenberg's `ToolsPanel` identifies items by their label (`label: __( 'Orientation' )`).
-   If the native orientation control is merely hidden with CSS (`display: none`), Gutenberg's native `ToolsPanelItem` is still registered in the background. When switching between orientations, the native item evaluates its own `hasValue()` and triggers `onDeselect` / reset callbacks, resetting reverse values back to default `row` or `column`.
-   **Solution**: We explicitly set `supports.layout.allowOrientation = false` on `core/group` in `modifyBlockData()`. This prevents Gutenberg from registering the native orientation item at all.

### E. Child Sizing & Axis Changes (and why `render_block_data` is used)

-   **Why `render_block_data` (priority 20) is required**:

    -   In WordPress rendering (`WP_Block::render()`), `render_block` only receives the current block (`$block`) and rendered HTML (`$block_content`). It does **not** receive a reference to the parent block instance.
    -   In contrast, the filter `render_block_data` receives 3 arguments:
        ```php
        apply_filters( 'render_block_data', $parsed_block, $source_block, $parent_block );
        ```
    -   This is the only point during block rendering where WordPress provides the `$parent_block` object (`WP_Block`) to inner blocks.
    -   `capture_parent_layout()` checks if `$parent_block` is a supported flex container (`core/group`, `core/buttons`) with `layout.type === 'flex'`, resolves any backed-up styles (`FlexLayoutUtils::restore_attributes`), and attaches the parent's layout to the child array under `__wpbbeParentFlexLayout`.
    -   Because `__wpbbeParentFlexLayout` is set on the root array outside `$block['attrs']`, it is purely transient in-memory metadata: it is never serialized into post content or database storage.
    -   Later, when the child block reaches `render_block` (priority 30), `render()` retrieves `$block[ self::PARENT_LAYOUT_KEY ]` and can check whether the parent container switches axes.

-   **The Child Basis Reset Logic**:
    -   When a parent flex group converts from horizontal (row) to vertical (column) at a breakpoint (or vice-versa), an inherited child `flex-basis` (e.g. from a custom width in desktop row) would erroneously become the height in a column.
    -   The module automatically emits `flex-basis: auto !important` on child blocks during axis changes (`needs_child_basis_reset()`).
    -   **Exception & `child_reset_query()`**: If the child block has an explicit `selfStretch` or `flexSize` defined on that breakpoint (including differing custom child breakpoint widths), a plain `auto !important` would overwrite the child's own intentional size. To prevent this, `child_reset_query()` dynamically excludes the child's explicit sizing range:
        ```css
        @media ( parent-breakpoint-query ) and ( not (child-breakpoint-query) ) {
        	.wpbbe-xxx {
        		flex-basis: auto !important;
        	}
        }
        ```
        This ensures that in the child's configured range, the child's explicit size applies, while outside it, the unwanted inherited basis is safely reset.

---

## 4. Testing & Verification

-   **Tests location**: `tests/flex-layout.test.cjs`, `tests/flex-layout.php`, `tests/flex-layout-render.php`.
-   **Run JS & parity tests**:
    ```bash
    node --test tests/flex-layout.test.cjs
    ```
-   **Run PHP render test**:
    ```bash
    php tests/flex-layout-render.php
    ```
-   **Lint commands**:
    ```bash
    node_modules/.bin/wp-scripts lint-js src/utils/flex-layout.js src/hooks/use-flex-layout-css.js src/editor/blocks/__all__/fix-flex-responsive-layout/editor.js src/editor/blocks/group/reverse-orientation/editor.js
    vendor/bin/phpcs Core/FlexLayoutUtils.php Modules/FixFlexResponsiveLayout/Module.php Modules/GroupReverseOrientation/Module.php
    ```
-   **Build assets**:
    ```bash
    npm run build
    ```
