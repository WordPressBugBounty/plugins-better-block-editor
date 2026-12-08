=== Better Block Editor (BBE) ===
Contributors:      dreamtheme
Tags:              responsive, block-editor, templates, animation, page-builder, gutenberg
Requires at least: 7.2
Tested up to:      7.2
Requires PHP:      7.4
Stable tag:        2.0.0
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html
Better Block Editor (BBE) — responsive layout controls, on-scroll animations, and pre-made site templates for Block Editor.
== Description ==

https://www.youtube.com/watch?v=YwZZb_XIkJs

Better Block Editor (BBE) adds responsive layout controls, hover effects, on-scroll animations, and ready-to-use site templates to Block Editor. It’s not another page builder. It doesn’t replace core blocks or add bloat — BBE just adds the missing settings where needed. It works with your current block theme and plugins, so your existing content stays intact.
=== Highlights ===
* Responsive Settings for Row, Stack, Grid, Columns, Button, Navigation, and text (Heading, Paragraph) blocks — choose a breakpoint, then adjust orientation, spacing, and alignment at that breakpoint.
* Responsive Visibility for any block — set the default visibility state and change it at a chosen breakpoint.
* Prevent Shrinking for elements set to Fixed or Fit-content sizes — keeps complex layouts intact on small screens.
* Animation on Scroll — configurable animation effect, easing, duration, and delay.
* Hover colors for Button and Navigation.
* Pre-made Sites and Partial Import — bring over a full site or a single page/section; assets import automatically.
* One-click customization for imported content — set primary, secondary, and neutral colors; BBE creates a balanced palette in one click.
* Native Block Editor integration — no lock-in, lightweight, GPL, and free.

https://www.youtube.com/watch?v=1Zp8oJk7UE8

=== Free pre-made site templates ===
* Business — [https://templates.wpbbe.io/business/](https://templates.wpbbe.io/business/)
* Brewery — [https://templates.wpbbe.io/brewery/](https://templates.wpbbe.io/brewery/)
* Life Coach — [https://templates.wpbbe.io/life-coach/](https://templates.wpbbe.io/life-coach/)
* Bakery — [https://templates.wpbbe.io/bakery/](https://templates.wpbbe.io/bakery/)
* More templates coming soon.
= How it works =
Import a template and make it yours in minutes with the one-click customization tool. Mix pages and sections from different templates with Partial Import. Create a professional website in hours — not weeks!
== Features ==
* Responsive Settings for Row and Stack — change orientation (convert Row ↔ Stack), justification, vertical alignment, and spacing at a chosen breakpoint. This panel is key to controllable responsive behavior in Block Editor sites.
* Prevent Shrinking — available when a block’s width/height is set to Fit content or Fixed; prevents fixed-size elements from collapsing on small screens.
* Responsive Visibility for any block — set the default visibility state (visible/hidden) and change it at a chosen breakpoint.
* Responsive Settings for Grid — replaces the core Stack on mobile with a dedicated panel to choose the stacking breakpoint and adjust spacing at that breakpoint.
* Improved Stack on mobile for Columns — choose the breakpoint and optionally reverse the column order at that breakpoint.
* Navigation overlay menu — replaces the fixed Mobile option with Responsive; pick the exact breakpoint when navigation collapses to a menu icon (useful for headers).
* Hover color for Navigation — add hover color controls for menu and submenu items.
* Responsive Settings for Button — control the orientation of inner buttons (stack or reverse), plus justification and vertical alignment at a chosen breakpoint.
* Hover colors for Button — set text, background, and border colors on hover.
* Responsive Settings for Post Template (Grid view) — stack posts and adjust spacing at a chosen breakpoint.
* Animation on Scroll for any block — subtle reveal on scroll with configurable effect, easing, duration, and delay.
* Responsive text alignment — add alignment controls at a chosen breakpoint for Heading, Paragraph, and select text-based blocks.
* SVG Icon block + sanitized SVG upload — place SVG icons anywhere; control size, color, hover color, and linking.
* Breakpoints — edit built-in breakpoints and add or remove custom breakpoints.
== Requirements & Compatibility ==
* WordPress 6.8 or later
* Uses the native Block Editor (Gutenberg)
* Works with block themes; does not target third-party page builders
== Screenshots ==
1. **Responsive Layout Controls** — choose a breakpoint; adjust orientation, alignment, justification, and spacing.
2. **On-scroll Animation** — configure effect, easing, duration, and delay.
3. **Pre-made Site Templates** — browse and import a full site template.
4. **Partial Import** — copy a single page or section; assets import automatically.
5. **One-click Customization** — set primary, secondary, and neutral colors; BBE builds a balanced palette.
6. **Responsive Visibility** — set default visibility and switch it at a chosen breakpoint.
7. **Prevent Shrinking** — keep fixed/fit-content elements from collapsing on small screens.
== Privacy ==
This plugin does not collect personal data from site visitors. It uses standard Block Editor controls and optional template imports. Site owners should review their own analytics/embeds for compliance.
== License ==
Better Block Editor is distributed under the GPLv2 or later. You are free to use it on personal and commercial sites.
== Resources ==
* Official website — [https://wpbbe.io/](https://wpbbe.io/)
* User Guide — [https://docs.wpbbe.io/](https://docs.wpbbe.io/)
== Changelog ==
= 2.0.0 (08-12-2026) =
1. Removed the Responsive Settings panel from all blocks and moved the relevant settings to the corresponding panels in each block.
2. Introduced automatic migration of BBE responsive settings to their equivalents in WordPress core.
3. Added the ability to change the mobile and tablet breakpoints on the Breakpoints tab under Settings > Better Block Editor.
4. Added the ability to override the mobile and tablet breakpoints independently for each block.
5. Fixed bugs related to responsive settings.
6. BBE Responsive Visibility remains available for all blocks so you can customise their visibility breakpoints.
= 1.8.2 (11-11-2026) =
1. Security update.
= 1.8.1 (20-08-2026) =
1. Responsive indication fixed.
= 1.8.0 (20-08-2026) =
1. WordPress 7.1 compatibility update
= 1.7.0 (21-07-2026) =
1. Animation on Scroll now works in AJAX loops.
= 1.6.0 (06-07-2026) =
1. Added responsive column count controls to the Grid block.
2. Added default Animation settings to the BBE Settings screen.
3. Improved Animation on Scroll triggering by adjusting the root margin.
4. Improved block ID generation based on hash.
5. Unified BBE block names and added a visual distinguishing mark to their icons.
6. Fixed Animation on Scroll preview.
7. Fixed a responsiveness issue in the Cover block.
8. Fixed the “Palette Generator” button appearing in interfaces where it should not.
= 1.5.1 (04-06-2026) =
1. Fixed incorrect alignment of the Spacing control.
2. Resolved responsiveness issues in the Post Template block.
= 1.5.0 (21-05-2026) =
1. Added compatibility with WordPress 7.0.
2. Reworked the Responsive Settings panel for Group / Row / Stack / Grid blocks to include full Dimensions panel capabilities.
3. Added Responsive Settings with Dimensions to the Cover block.
= 1.4.2 (08-05-2026) =
1. Minor page loading performance improvements.
2. Fixed an issue where the toolbar was hidden for animated elements.
= 1.4.1 (27-03-2026) =
1. Fixed a fatal error caused by a rare combination of plugins.
= 1.4.0 (27-03-2026) =
1. Improved Better Block Editor settings interface.
2. Added option to remove Site Templates link from admin menu.
= 1.3.0 (03-03-2026) =
1. Added accessibility enhancements for SVG Icon block.
2. Added shadow support for SVG Icon block.
3. Fixed an issue where margin and padding in the SVG Icon block were applied incorrectly.
4. Prevented fatal errors caused by broken settings.
= 1.2.2 (11-02-2026) =
1. Fixed an issue with responsive visibility for the Group block (props to @frdmsun)
= 1.2.1 (10-02-2026) =
1. Removed hidden reference elements (div.wpbbe-ref-anchor) from the editor.
2. Added an option to stretch all form fields in Better Contact Form 7 block.
3. Fixed an issue where Better Contact Form 7 block lost font size control data in specific use cases.
4. Resolved a problem where buttons in Better Contact Form 7 block did not inherit font family from their parent container.
5. Corrected placeholder text color rendering in Better Contact Form 7 block fields under certain conditions.
= 1.2.0 (29-01-2026) =
1. Added integration with Contact Form 7 via the "Better Contact Form 7" block.
= 1.1.0 (20-01-2026) =
1. Added Text Style settings for Heading, Paragraph, Post Title, and Post Excerpt blocks.
2. Forced the editor into API v3 (iframe) mode for enhanced stability and compatibility.
3. Fixed minor layout issues caused by the Welcome Guide.
4. Resolved a compatibility issue with Contact Form 7 block.
5. Removed duplicate Display Settings panel in the Navigation block.
= 1.0.1.2 (04-11-2025) =
1. Fix Site Templates page.
= 1.0.1.1 (04-11-2025) =
1. Fix progress indicator for Partial Import.
= 1.0.1 =
1. Improved Palette Generator (one-click customization tool).
2. Added progress indicator for Partial Import.
3. Cleaned up unnecessary files.
4. Minor under-the-hood tweaks.
= 1.0.0 =
Initial public release.
